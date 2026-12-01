-- Migration 006: least-privilege administration and staff permissions.
-- Apply after migrations 002-005. Role names are provisioned by database/schema.sql.
CREATE TABLE IF NOT EXISTS permissions (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  permission_key VARCHAR(80) NOT NULL UNIQUE,
  description VARCHAR(190) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS role_permissions (
  role_id SMALLINT UNSIGNED NOT NULL,
  permission_id SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
  FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO permissions (permission_key, description) VALUES
 ('admin.access', 'Access the administration console'),
 ('users.read', 'View account directory and account details'),
 ('users.status.manage', 'Suspend and reactivate customer accounts'),
 ('support.read', 'View and manage support tickets'),
 ('support.reply', 'Reply to customer support tickets'),
 ('support.internal_note', 'Add internal-only support notes'),
 ('support.status.manage', 'Change support ticket status and priority'),
 ('audit.read', 'View administrative audit history')
ON DUPLICATE KEY UPDATE description=VALUES(description);

-- Support staff receive only support workflow permissions.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='support' AND p.permission_key IN
 ('admin.access','support.read','support.reply','support.internal_note','support.status.manage');

-- Admins receive operational permissions, but not super-admin account governance.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='admin' AND p.permission_key IN
 ('admin.access','users.read','users.status.manage','support.read','support.reply','support.internal_note','support.status.manage','audit.read');

-- Super admins receive the full permission set.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.name='super_admin';
