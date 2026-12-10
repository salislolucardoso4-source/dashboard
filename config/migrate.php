<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/database.php';

try {
    $pdo = Database::getConnection();
    $driver = Database::getDriver();
    $users = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $monitors = (int) $pdo->query('SELECT COUNT(*) FROM monitors')->fetchColumn();
    $emails = (int) $pdo->query('SELECT COUNT(*) FROM email_monitors')->fetchColumn();
    $tickets = (int) $pdo->query('SELECT COUNT(*) FROM tickets')->fetchColumn();
    $scans = (int) $pdo->query('SELECT COUNT(*) FROM security_scans')->fetchColumn();

    echo "[OK] Migration & seed completed using driver: {$driver}\n";
    echo "     users={$users}, monitors={$monitors}, emails={$emails}, tickets={$tickets}, security_scans={$scans}\n";
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR] Migration failed: " . $e->getMessage() . "\n");
    exit(1);
}
