-- Migration 010: read-only payment and ledger reconciliation review access.
-- Apply after migrations 002-009. This grants no financial mutation permissions.
INSERT INTO permissions (permission_key, description) VALUES
 ('payments.reconciliation.read', 'Review payment, order, webhook and ledger reconciliation exceptions')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name IN ('admin','super_admin') AND p.permission_key='payments.reconciliation.read';
