# ApplyTrack

## Description

- A web application for managing and tracking job applications
- Users can create an account, add job applications, update their status and search through their list of applications

## Languages and Technologies used

- PHP
- MySQL

## Project requirements

- PHP 8.2 or newer
- PHP `pdo_mysql` and `mbstring` extensions
- MySQL 8.0 or newer

## Project folder structure

```text
job-application-tracker/
├── config.php
├── public/
│   ├── index.php
│   ├── router.php
│   └── assets/
│       └── style.css
├── sql/
│   └── schema.sql
├── src/
│   ├── bootstrap.php
│   └── layout.php
└── README.md
```

## Installation & setup guide

1. Create the database and tables:

   ```powershell
   mysql -u root -p
   ```
   
   Then run the SQL commands found in `sql/schema.sql`

2. Create a MySQL user with access to the `job_tracker` database
3. Edit `config.php` with the database host, username and password
4. Start the PHP server from this folder:

   ```powershell
   php -S localhost:8000 -t public public/router.php
   ```

5. Open `http://localhost:8000` in a new browser
