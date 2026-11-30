<?php
declare(strict_types=1);

/**
 * Destructive test-database reset.
 *
 * Keeps exactly the active administrator identified by username + email.
 * Deletes rows from every other application table and every other user.
 * Migration bookkeeping tables are preserved so applied migrations are not
 * accidentally replayed.
 *
 * CLI only. Requires an explicit confirmation phrase.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const KEEP_USERNAME = 'merdan2103';
const KEEP_EMAIL = 'merdan2103@gmail.com';
const CONFIRMATION = 'RESET TMDEALER TEST DATABASE';

try {
    $pdo = require __DIR__ . '/../config/database.php';
    if (!$pdo instanceof PDO) {
        throw new RuntimeException('Database connection unavailable.');
    }

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    $adminQuery = $pdo->prepare(
        "SELECT id, username, email, role, status
         FROM users
         WHERE username = :username AND email = :email
         LIMIT 2"
    );
    $adminQuery->execute([
        'username' => KEEP_USERNAME,
        'email' => KEEP_EMAIL,
    ]);
    $admins = $adminQuery->fetchAll();

    if (count($admins) !== 1) {
        throw new RuntimeException(
            'Expected exactly one matching administrator. No data was changed.'
        );
    }

    $admin = $admins[0];
    if ($admin['role'] !== 'admin' || $admin['status'] !== 'active') {
        throw new RuntimeException(
            'The matching account is not an active admin. No data was changed.'
        );
    }

    $database = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($database === '') {
        throw new RuntimeException('No database is selected.');
    }

    // Keep migration history intact; clearing it could cause old migrations
    // to be executed again after the reset.
    $preservedTables = ['migrations', 'schema_migrations'];

    $tableQuery = $pdo->prepare(
        "SELECT TABLE_NAME, ENGINE
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = :database
           AND TABLE_TYPE = 'BASE TABLE'
         ORDER BY TABLE_NAME"
    );
    $tableQuery->execute(['database' => $database]);
    $tables = $tableQuery->fetchAll(PDO::FETCH_COLUMN);

    $targets = [];
    foreach ($tables as $tableInfo) {
        $table = (string)$tableInfo['TABLE_NAME'];
        if ($table === 'users' || in_array($table, $preservedTables, true)) {
            continue;
        }
        if (strtoupper((string)$tableInfo['ENGINE']) !== 'INNODB') {
            throw new RuntimeException(
                "Table {$table} is not InnoDB; refusing a reset that cannot be rolled back safely."
            );
        }
        $targets[] = $table;
    }

    $quote = static fn(string $identifier): string =>
        '`' . str_replace('`', '``', $identifier) . '`';

    $usersEngine = $pdo->query(
        "SELECT ENGINE FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'"
    )->fetchColumn();
    if (strtoupper((string)$usersEngine) !== 'INNODB') {
        throw new RuntimeException('The users table is not InnoDB. No data was changed.');
    }

    fwrite(STDOUT, "Database: {$database}\n");
    fwrite(STDOUT, "Administrator to keep: " . KEEP_USERNAME . " / " . KEEP_EMAIL . "\n");
    fwrite(STDOUT, "Administrator ID: " . (int)$admin['id'] . "\n\n");
    fwrite(STDOUT, "Rows scheduled for deletion:\n");

    $totalRows = 0;
    foreach ($targets as $table) {
        $count = (int)$pdo->query(
            'SELECT COUNT(*) FROM ' . $quote($table)
        )->fetchColumn();
        $totalRows += $count;
        fwrite(STDOUT, sprintf("  %-32s %d\n", $table, $count));
    }

    $otherUsers = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id <> :id');
    $otherUsers->execute(['id' => $admin['id']]);
    $otherUserCount = (int)$otherUsers->fetchColumn();
    fwrite(STDOUT, sprintf("  %-32s %d (all users except administrator)\n", 'users', $otherUserCount));
    fwrite(STDOUT, "\nTotal rows scheduled: " . ($totalRows + $otherUserCount) . "\n");
    fwrite(STDOUT, "Migration history tables, if present, will be preserved.\n");
    fwrite(STDOUT, "This operation is irreversible. Take a database backup first.\n\n");

    fwrite(STDOUT, 'Type exactly "' . CONFIRMATION . '" to continue: ');
    $confirmation = fgets(STDIN);
    $confirmation = $confirmation === false ? '' : trim($confirmation);
    if ($confirmation !== CONFIRMATION) {
        fwrite(STDOUT, "Confirmation did not match. Nothing was changed.\n");
        exit(0);
    }

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        $pdo->beginTransaction();

        foreach ($targets as $table) {
            $pdo->exec('DELETE FROM ' . $quote($table));
        }

        $deleteUsers = $pdo->prepare('DELETE FROM users WHERE id <> :id');
        $deleteUsers->execute(['id' => $admin['id']]);

        // The admin remains a clean system account, not linked to a deleted
        // manufacturer/business profile.
        if (in_array('manufacturer_id', array_column(
            $pdo->query("SHOW COLUMNS FROM users")->fetchAll(),
            'Field'
        ), true)) {
            $clearManufacturer = $pdo->prepare(
                'UPDATE users SET manufacturer_id = NULL WHERE id = :id'
            );
            $clearManufacturer->execute(['id' => $admin['id']]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    fwrite(STDOUT, "\nTest database reset completed. Administrator account was preserved.\n");
    fwrite(STDOUT, "No schema objects were dropped. Migration history was preserved.\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Reset failed: " . $e->getMessage() . "\n");
    exit(1);
}
