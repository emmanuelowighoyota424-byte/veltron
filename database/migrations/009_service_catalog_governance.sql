-- Migration 009: role-gated local provider service availability governance.
-- Apply after migrations 002-008. Does not modify provider entitlement or provider data.
INSERT INTO permissions (permission_key, description) VALUES
 ('services.catalog.manage', 'Review provider services and manage local service availability')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.permission_key='services.catalog.manage'
WHERE r.name IN ('admin','super_admin');
