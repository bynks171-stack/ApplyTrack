<?php

function page_start(string $title, ?array $user = null): void
{
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title><?= h($title) ?> | ApplyTrack</title>
        <link rel="stylesheet" href="/assets/style.css">
    </head>
    <body>
    <header class="site-header">
        <div class="wrap header-inner">
            <a class="brand" href="/">Apply<span>Track</span></a>

            <?php if ($user): ?>
                <nav>
                    <a href="/">Dashboard</a>
                    <a href="/applications">Applications</a>
                    <a href="/applications/new">Add application</a>
                </nav>
                <div class="account">
                    <span><?= h($user['name']) ?></span>
                    <form action="/logout" method="post">
                        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                        <button class="link-button">Sign out</button>
                    </form>
                </div>
            <?php else: ?>
                <nav>
                    <a href="/login">Sign in</a>
                    <a href="/register">Register</a>
                </nav>
            <?php endif; ?>
        </div>
    </header>

    <main class="wrap content">
        <?php if ($message = take_flash()): ?>
            <div class="flash" role="status"><?= h($message) ?></div>
        <?php endif; ?>
    <?php
}

function page_end(): void
{
    ?>
    </main>
    <footer class="wrap footer">ApplyTrack · Your applications, organised.</footer>
    </body>
    </html>
    <?php
}

function input_field(
    string $label,
    string $name,
    string $value = '',
    string $type = 'text',
    bool $required = false
): void {
    ?>
    <label>
        <?= h($label) ?>
        <input
            name="<?= h($name) ?>"
            type="<?= h($type) ?>"
            value="<?= h($value) ?>"
            <?= $required ? 'required' : '' ?>
        >
    </label>
    <?php
}
