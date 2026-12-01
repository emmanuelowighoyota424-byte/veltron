-- Migration 008: super-admin-only staff role governance.
-- The web console can assign/revoke support and admin roles only.
-- Super-admin elevation remains a trusted, out-of-band bootstrap operation.
INSERT INTO permissions (permission_key, description) VALUES
 ('staff.roles.manage', 'Assign and revoke support or administrator staff roles')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='super_admin' AND p.permission_key='staff.roles.manage';
