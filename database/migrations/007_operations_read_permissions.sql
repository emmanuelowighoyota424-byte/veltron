-- Migration 007: read-only operational visibility for authorised administrators.
-- Apply after migrations 002-006. This migration grants no financial mutation rights.
INSERT INTO permissions (permission_key, description) VALUES
 ('operations.read', 'View order, ledger, webhook and provider API operational records')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name IN ('admin','super_admin') AND p.permission_key='operations.read';
