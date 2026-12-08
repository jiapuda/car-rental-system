<?php

/* ========================================
   SECURE SESSION CONFIGURATION
======================================== */

ini_set('session.use_strict_mode', '1');

ini_set('session.use_only_cookies', '1');

ini_set('session.use_trans_sid', '0');

/* ENABLE SECURE COOKIES WHEN USING HTTPS */

$isHttps = !empty($_SERVER['HTTPS']) &&
    strtolower((string) $_SERVER['HTTPS']) !== 'off';

session_set_cookie_params([

    'lifetime' => 0,

    'path' => '/',

    'secure' => $isHttps,

    'httponly' => true,

    'samesite' => 'Lax'

]);

session_start();

date_default_timezone_set('Asia/Manila');


/* ========================================
   DATABASE CONFIGURATION
======================================== */

const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'car_rental_system';
const DB_USER = 'root';
const DB_PASS = '';


/* ========================================
   DATABASE CONNECTION
======================================== */

try {

    $db = new PDO(

        'mysql:host=' . DB_HOST .
        ';port=' . DB_PORT .
        ';dbname=' . DB_NAME .
        ';charset=utf8mb4',

        DB_USER,

        DB_PASS,

        [

            PDO::ATTR_ERRMODE =>
                PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE =>
                PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES =>
                false

        ]

    );

} catch (PDOException $e) {

    error_log(
        'Database connection failed: ' .
        $e->getMessage()
    );

    exit('Database connection failed.');

}


/* ========================================
   CSRF TOKEN GENERATION
======================================== */

if (empty($_SESSION['csrf'])) {

    $_SESSION['csrf'] = bin2hex(
        random_bytes(32)
    );

}


/* ========================================
   DATABASE QUERY HELPER
======================================== */

function q(string $sql, array $params = []): PDOStatement {

    global $db;

    $stmt = $db->prepare($sql);

    $stmt->execute($params);

    return $stmt;

}


/* ========================================
   HTML OUTPUT PROTECTION
======================================== */

function h(mixed $value): string {

    return htmlspecialchars(

        (string) $value,

        ENT_QUOTES | ENT_SUBSTITUTE,

        'UTF-8'

    );

}


/* ========================================
   CURRENCY FORMATTER
======================================== */

function money(mixed $value): string {

    return '₱' . number_format(
        (float) $value,
        2
    );

}


/* ========================================
   CSRF FORM FIELD
======================================== */

function csrf() {

    return '<input type="hidden" name="csrf" value="' .

        h($_SESSION['csrf']) . '">';

}


/* ========================================
   PAGE REDIRECTION
======================================== */

function go(string $url): never {
    header('Location: ' . $url);

    exit;

}


/* ========================================
   ERROR HANDLING
======================================== */

function fail(string $message): never {

    throw new RuntimeException($message);

}