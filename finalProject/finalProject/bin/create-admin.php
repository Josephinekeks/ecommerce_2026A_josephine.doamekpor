<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - Table design and SQL scripts.
 *
 * Independently developed:
 * - Built on the weekly lab outline code and refactored into this MVC structure.
 * - Approving the database design, setting up the database locally and on the school server.
 */
declare(strict_types=1);

/*
 * CLI-only helper to create the first owner (or staff) admin account safely.
 * Usage:
 *   C:\xampp\php\php.exe bin/create-admin.php "Praise Afefa Tutu" owner@example.com "Strong-Pass-2026!" owner
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/helpers.php';
require BASE_PATH . '/app/core/Database.php';
require BASE_PATH . '/app/core/Security.php';
require BASE_PATH . '/app/models/Admin.php';

if ($argc < 4) {
    fwrite(STDERR, "Usage: php bin/create-admin.php \"Full Name\" email@example.com \"StrongPass1!\" [owner|staff]\n");
    exit(1);
}

$name = Validator::cleanName((string) $argv[1]);
$email = Validator::cleanEmail((string) $argv[2]);
$password = (string) $argv[3];
$role = in_array($argv[4] ?? 'owner', ['owner', 'staff'], true) ? (string) ($argv[4] ?? 'owner') : 'owner';

$err = Validator::name($name)
    ?? Validator::email($email)
    ?? Validator::password($password, $password, $email, $name);

if ($err !== null) {
    fwrite(STDERR, "Validation error: $err\n");
    exit(1);
}

$id = AdminUser::create($name, $email, password_hash($password, PASSWORD_DEFAULT), $role);
if ($id === 0) {
    fwrite(STDERR, "An admin account with email $email already exists.\n");
    exit(1);
}

fwrite(STDOUT, "Created $role account #$id for $name <$email>.\n");
