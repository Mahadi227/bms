-- Annule 003_super_admin.sql. Les données saisies dans les nouvelles tables sont perdues : faites une sauvegarde avant.
SET NAMES utf8mb4;
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code IN('admin.dashboard','roles.manage','departments.manage','modules.manage','settings.manage','security.manage','devices.manage','system.view');
DELETE FROM permissions WHERE code IN('admin.dashboard','roles.manage','departments.manage','modules.manage','settings.manage','security.manage','devices.manage','system.view');
DROP INDEX idx_audit_user ON audit_log;
DROP TABLE attendance_devices;
DROP TABLE user_sessions;
DROP TABLE settings;
ALTER TABLE users DROP FOREIGN KEY fk_users_department;
ALTER TABLE users DROP COLUMN department_id;
DROP TABLE activities;
DROP TABLE departments;
ALTER TABLE permissions DROP COLUMN label, DROP COLUMN module;
