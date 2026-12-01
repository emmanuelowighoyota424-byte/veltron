<?php
declare(strict_types=1);

/**
 * One-time first-super-admin bootstrap.
 * Run from the project root after migrations 002-006:
 * php bin/bootstrap-super-admin.php admin@example.com
 */
require_once dirname(__DIR__) . '/app/Support/Env.php';
\\Veltron\\Support\\Env::load(dirname(__DIR__) . '/.env');
require_once dirname(__DIR__) . '/app/Database/Connection.php';

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
$email = strtolower(trim((string) ($argv[1] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
    fwrite(STDERR, "Usage: php bin/bootstrap-super-admin.php verified-admin@example.com\n");
    exit(2);
}

try {
    $db = \\Veltron\\Database\\Connection::fromEnvironment();
    $db->beginTransaction();
    $lock = $db->query("SELECT id FROM roles WHERE name='super_admin' FOR UPDATE")->fetchColumn();
    if (!$lock) throw new RuntimeException('The super_admin role is missing. Apply database/schema.sql first.');
    $existing = $db->query("SELECT COUNT(*) FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE r.name='super_admin'")->fetchColumn();
    if ((int) $existing > 0) throw new RuntimeException('A super administrator already exists. Bootstrap is permanently closed.');
    $q = $db->prepare("SELECT id FROM users WHERE email=? AND status='active' AND email_verified_at IS NOT NULL FOR UPDATE");
    $q->execute([$email]);
    $userId = $q->fetchColumn();
    if (!$userId) throw new RuntimeException('No active, email-verified account matches that address.');
    $grant = $db->prepare("INSERT INTO user_roles (user_id,role_id) VALUES (?,?)");
    $grant->execute([(int) $userId, (int) $lock]);
    $audit = $db->prepare("INSERT INTO audit_logs (actor_user_id,action,entity_type,entity_id,metadata) VALUES (?, 'admin.bootstrap', 'user', ?, JSON_OBJECT('method','cli_first_admin_bootstrap'))");
    $audit->execute([(int) $userId, (string) $userId]);
    $db->commit();
    fwrite(STDOUT, "First super administrator assigned to {$email}. Remove operational access to this CLI command and review server logs.\n");
} catch (Throwable $e) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) $db->rollBack();
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
