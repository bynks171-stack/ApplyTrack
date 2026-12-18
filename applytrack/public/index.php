<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/layout.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $pdo = db();

    if ($method === 'POST') {
        verify_csrf();
    }

    if ($path === '/register' && $method === 'POST') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');

        if (
            $name === ''
            || mb_strlen($name) > 100
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || mb_strlen($email) > 255
            || strlen($password) < 10
            || strlen($password) > 128
        ) {
            throw new InvalidArgumentException(
                'Enter a name, valid email and password of 10–128 characters.'
            );
        }

        $q = $pdo->prepare('SELECT id FROM users WHERE email=?');
        $q->execute([$email]);

        if ($q->fetch()) {
            throw new InvalidArgumentException('This email is already registered.');
        }

        $q = $pdo->prepare(
            'INSERT INTO users(name,email,password_hash) VALUES(?,?,?)'
        );
        $q->execute([
            $name,
            $email,
            password_hash($password, PASSWORD_DEFAULT),
        ]);

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $pdo->lastInsertId();
        flash('Account created. Welcome!');
        redirect('/');
    }

    if ($path === '/login' && $method === 'POST') {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');

        $q = $pdo->prepare(
            'SELECT id,password_hash FROM users WHERE email=?'
        );
        $q->execute([$email]);
        $row = $q->fetch();

        if (!$row || !password_verify($password, $row['password_hash'])) {
            throw new InvalidArgumentException('Incorrect email or password.');
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $row['id'];
        redirect('/');
    }

    if ($path === '/logout' && $method === 'POST') {
        $_SESSION = [];
        session_regenerate_id(true);
        redirect('/login');
    }

    if (
        ($path === '/register' || $path === '/login')
        && $method === 'GET'
    ) {
        if (user_id()) {
            redirect('/');
        }

        $register = $path === '/register';
        page_start($register ? 'Create account' : 'Sign in');
        ?>
        <section class="auth-card">
            <p class="eyebrow">ApplyTrack</p>
            <h1><?= $register ? 'Create your account' : 'Welcome back' ?></h1>
            <p class="muted">
                Track applications and stay on top of every opportunity.
            </p>
            <form method="post" class="form">
                <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">

                <?php if ($register): ?>
                    <?php input_field('Your name', 'name', '', 'text', true); ?>
                <?php endif; ?>

                <?php input_field('Email address', 'email', '', 'email', true); ?>
                <?php input_field('Password', 'password', '', 'password', true); ?>

                <button class="button primary">
                    <?= $register ? 'Register' : 'Sign in' ?>
                </button>
            </form>
            <p class="muted">
                <?= $register ? 'Already registered?' : 'New here?' ?>
                <a href="<?= $register ? '/login' : '/register' ?>">
                    <?= $register ? 'Sign in' : 'Create an account' ?>
                </a>
            </p>
        </section>
        <?php
        page_end();
        exit;
    }

    $uid = require_user();
    $q = $pdo->prepare('SELECT id,name,email FROM users WHERE id=?');
    $q->execute([$uid]);
    $user = $q->fetch();

    if (!$user) {
        unset($_SESSION['user_id']);
        redirect('/login');
    }

    if ($path === '/applications/save' && $method === 'POST') {
        $data = validate_application($_POST);
        $id = filter_var(
            $_POST['id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($id) {
            if (!app_by_id($id, $uid)) {
                http_response_code(404);
                throw new InvalidArgumentException('Application not found.');
            }

            $q = $pdo->prepare(
                'UPDATE applications SET company=?,role_title=?,status=?,'
                . 'applied_on=?,location=?,job_url=?,notes=? '
                . 'WHERE id=? AND user_id=?'
            );
            $q->execute([...array_values($data), $id, $uid]);
            flash('Application updated.');
        } else {
            $q = $pdo->prepare(
                'INSERT INTO applications('
                . 'company,role_title,status,applied_on,location,job_url,notes,user_id'
                . ') VALUES(?,?,?,?,?,?,?,?)'
            );
            $q->execute([...array_values($data), $uid]);
            flash('Application added.');
        }

        redirect('/applications');
    }

    if ($path === '/applications/delete' && $method === 'POST') {
        $id = filter_var(
            $_POST['id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if (!$id) {
            throw new InvalidArgumentException('Invalid application ID.');
        }

        $q = $pdo->prepare(
            'DELETE FROM applications WHERE id=? AND user_id=?'
        );
        $q->execute([$id, $uid]);
        flash(
            $q->rowCount()
                ? 'Application deleted.'
                : 'Application not found.'
        );
        redirect('/applications');
    }

    if ($path === '/' && $method === 'GET') {
        $q = $pdo->prepare(
            'SELECT status,COUNT(*) AS total FROM applications '
            . 'WHERE user_id=? GROUP BY status'
        );
        $q->execute([$uid]);
        $counts = array_fill_keys(statuses(), 0);

        foreach ($q->fetchAll() as $row) {
            $counts[$row['status']] = (int) $row['total'];
        }

        $total = array_sum($counts);

        $q = $pdo->prepare(
            'SELECT * FROM applications WHERE user_id=? '
            . 'ORDER BY created_at DESC,id DESC LIMIT 5'
        );
        $q->execute([$uid]);
        $recent = $q->fetchAll();

        page_start('Dashboard', $user);
        ?>
        <div class="heading">
            <div>
                <p class="eyebrow">YOUR APPLICATION OVERVIEW</p>
                <h1>Job search dashboard</h1>
                <p class="muted">
                    Keep track of your progress, one application at a time.
                </p>
            </div>
            <a class="button primary" href="/applications/new">
                Add application
            </a>
        </div>

        <section class="stats">
            <div class="stat">
                <strong><?= $total ?></strong>
                <span>Total applications</span>
            </div>
            <div class="stat">
                <strong><?= $counts['Applied'] ?></strong>
                <span>Applied</span>
            </div>
            <div class="stat">
                <strong><?= $counts['Interview'] ?></strong>
                <span>Interviews</span>
            </div>
            <div class="stat">
                <strong><?= $counts['Offer'] ?></strong>
                <span>Offers</span>
            </div>
        </section>

        <section class="panel">
            <h2>Applications by status</h2>
            <?php foreach ($counts as $status => $count): ?>
                <div class="bar-row">
                    <span><?= h($status) ?></span>
                    <div class="bar-track">
                        <div
                            class="bar-fill"
                            style="width:
                                <?= $total ? round($count / $total * 100) : 0 ?>%"
                        ></div>
                    </div>
                    <b><?= $count ?></b>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="panel">
            <div class="panel-title">
                <h2>Recent applications</h2>
                <a href="/applications">View all</a>
            </div>
            <?php render_table($recent); ?>
        </section>
        <?php
        page_end();
        exit;
    }

    if ($path === '/applications' && $method === 'GET') {
        $search = trim((string) ($_GET['q'] ?? ''));
        $status = (string) ($_GET['status'] ?? 'All');

        if (!in_array($status, [...statuses(), 'All'], true)) {
            $status = 'All';
        }

        $sql = 'SELECT * FROM applications WHERE user_id=?';
        $params = [$uid];

        if ($status !== 'All') {
            $sql .= ' AND status=?';
            $params[] = $status;
        }

        if ($search !== '') {
            $sql .= ' AND (company LIKE ? OR role_title LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }

        $sql .= ' ORDER BY created_at DESC,id DESC LIMIT 500';
        $q = $pdo->prepare($sql);
        $q->execute($params);
        $rows = $q->fetchAll();

        page_start('Applications', $user);
        ?>
        <div class="heading">
            <div>
                <p class="eyebrow">YOUR JOB SEARCH</p>
                <h1>Applications</h1>
                <p class="muted">
                    Search, filter and manage your opportunities.
                </p>
            </div>
            <a class="button primary" href="/applications/new">
                Add application
            </a>
        </div>

        <section class="panel">
            <form method="get" class="filters">
                <label>
                    Search
                    <input
                        name="q"
                        value="<?= h($search) ?>"
                        placeholder="Company or role"
                    >
                </label>
                <label>
                    Status
                    <select name="status">
                        <option>All</option>
                        <?php foreach (statuses() as $s): ?>
                            <option <?= $status === $s ? 'selected' : '' ?>>
                                <?= h($s) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button class="button secondary">Filter</button>
            </form>
            <?php render_table($rows); ?>
        </section>
        <?php
        page_end();
        exit;
    }

    if (
        ($path === '/applications/new' || $path === '/applications/edit')
        && $method === 'GET'
    ) {
        $edit = $path === '/applications/edit';
        $row = null;

        if ($edit) {
            $id = filter_var(
                $_GET['id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );
            $row = $id ? app_by_id($id, $uid) : null;

            if (!$row) {
                http_response_code(404);
                throw new InvalidArgumentException('Application not found.');
            }
        }

        page_start($edit ? 'Edit application' : 'Add application', $user);
        ?>
        <div class="heading">
            <div>
                <p class="eyebrow">APPLICATION DETAILS</p>
                <h1><?= $edit ? 'Edit application' : 'New application' ?></h1>
            </div>
            <a href="/applications">Back to applications</a>
        </div>

        <section class="panel form-panel">
            <form action="/applications/save" method="post" class="form">
                <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                <input
                    type="hidden"
                    name="id"
                    value="<?= h((string) ($row['id'] ?? '')) ?>"
                >

                <?php input_field(
                    'Company',
                    'company',
                    $row['company'] ?? '',
                    'text',
                    true
                ); ?>
                <?php input_field(
                    'Job title',
                    'role_title',
                    $row['role_title'] ?? '',
                    'text',
                    true
                ); ?>

                <label>
                    Status
                    <select name="status">
                        <?php foreach (statuses() as $st): ?>
                            <option
                                <?= ($row['status'] ?? 'Saved') === $st
                                    ? 'selected'
                                    : '' ?>
                            >
                                <?= h($st) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <?php input_field(
                    'Application date',
                    'applied_on',
                    $row['applied_on'] ?? '',
                    'date'
                ); ?>
                <?php input_field(
                    'Location',
                    'location',
                    $row['location'] ?? ''
                ); ?>
                <?php input_field(
                    'Job posting URL',
                    'job_url',
                    $row['job_url'] ?? '',
                    'url'
                ); ?>

                <label>
                    Notes
                    <textarea name="notes" rows="5"><?= h($row['notes'] ?? '') ?></textarea>
                </label>
                <button class="button primary">Save application</button>
            </form>
        </section>
        <?php
        page_end();
        exit;
    }

    http_response_code(404);
    page_start('Not found', $user);
    echo '<section class="panel">';
    echo '<h1>Page not found</h1>';
    echo '<a href="/">Return to dashboard</a>';
    echo '</section>';
    page_end();
} catch (Throwable $e) {
    $isInput = $e instanceof InvalidArgumentException;

    if (http_response_code() === 200) {
        http_response_code($isInput ? 400 : 500);
    }

    error_log((string) $e);
    page_start('Error');
    echo '<section class="panel">';
    echo '<h1>Something went wrong</h1>';
    echo '<p>' . h($e->getMessage()) . '</p>';
    echo '</section>';
    page_end();
}

function render_table(array $rows): void
{
    if (!$rows) {
        echo '<p class="empty">'
            . 'No applications yet. Add your first opportunity to get started.'
            . '</p>';
        return;
    }
    ?>
    <div class="table-scroll">
        <table>
            <thead>
                <tr>
                    <th>Company</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Applied</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><strong><?= h($row['company']) ?></strong></td>
                        <td><?= h($row['role_title']) ?></td>
                        <td>
                            <span class="badge"><?= h($row['status']) ?></span>
                        </td>
                        <td><?= h($row['applied_on'] ?? 'Not set') ?></td>
                        <td>
                            <div class="actions">
                                <a href="/applications/edit?id=<?= (int) $row['id'] ?>">
                                    Edit
                                </a>
                                <form
                                    method="post"
                                    action="/applications/delete"
                                    onsubmit="return confirm('Delete this application?')"
                                >
                                    <input
                                        type="hidden"
                                        name="csrf"
                                        value="<?= h(csrf()) ?>"
                                    >
                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= (int) $row['id'] ?>"
                                    >
                                    <button class="link-button danger">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
}
