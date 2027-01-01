-- Phase admin : espace Super Administrateur. Annulation : 003_super_admin_down.sql
-- Compatible MySQL 8 et MariaDB 10.4+. À importer une seule fois, après schema.sql et 002_phase2_3.sql.
SET NAMES utf8mb4;

-- Libellés et module de rattachement des permissions (le module permet de couper une fonctionnalité)
ALTER TABLE permissions ADD COLUMN label VARCHAR(120) NULL, ADD COLUMN module VARCHAR(30) NOT NULL DEFAULT 'core';

-- Départements et activités (nouvelles notions, aucune table existante ne les porte)
CREATE TABLE departments(id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(20) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, active TINYINT NOT NULL DEFAULT 1);
CREATE TABLE activities(id INT AUTO_INCREMENT PRIMARY KEY, department_id INT NOT NULL, code VARCHAR(20) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, active TINYINT NOT NULL DEFAULT 1, CONSTRAINT fk_activities_department FOREIGN KEY(department_id) REFERENCES departments(id));
ALTER TABLE users ADD COLUMN department_id INT NULL, ADD CONSTRAINT fk_users_department FOREIGN KEY(department_id) REFERENCES departments(id);

-- Paramètres clé/valeur (généraux, modules, sécurité). Le nom et la devise restent dans companies.
CREATE TABLE settings(k VARCHAR(60) PRIMARY KEY, v VARCHAR(255) NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, updated_by INT NULL);

-- Sessions ouvertes : permet l'expiration par inactivité et la révocation à distance
CREATE TABLE user_sessions(id INT AUTO_INCREMENT PRIMARY KEY, sid CHAR(64) NOT NULL UNIQUE, user_id INT NOT NULL, ip VARCHAR(45), user_agent VARCHAR(255), created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, ended_at DATETIME NULL, end_reason VARCHAR(30) NULL, INDEX idx_sessions_user(user_id,ended_at), CONSTRAINT fk_sessions_user FOREIGN KEY(user_id) REFERENCES users(id));

-- Terminaux de pointage IoT (configuration ; le jeton n'est stocké que sous forme d'empreinte SHA-256)
CREATE TABLE attendance_devices(id INT AUTO_INCREMENT PRIMARY KEY, agency_id INT NOT NULL, name VARCHAR(120) NOT NULL, serial VARCHAR(60) NOT NULL UNIQUE, location VARCHAR(120), ip VARCHAR(45), token_hash CHAR(64) NULL, active TINYINT NOT NULL DEFAULT 1, last_seen_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_devices_agency FOREIGN KEY(agency_id) REFERENCES agencies(id));

-- Filtres du journal par utilisateur
CREATE INDEX idx_audit_user ON audit_log(user_id,created_at);

UPDATE permissions SET label='Gérer les utilisateurs' WHERE code='users.manage';
UPDATE permissions SET label='Gérer les agences' WHERE code='agencies.manage';
UPDATE permissions SET label='Consulter le journal d’audit' WHERE code='audit.view';
UPDATE permissions SET label='Gérer les services et prix', module='services' WHERE code='services.manage';
UPDATE permissions SET label='Utiliser la caisse', module='pos' WHERE code='pos.use';
UPDATE permissions SET label='Gérer les devis', module='quotes' WHERE code='quotes.manage';
INSERT INTO permissions(code,label,module) VALUES
 ('admin.dashboard','Tableau de bord d’administration','core'),
 ('roles.manage','Gérer les rôles et permissions','core'),
 ('departments.manage','Gérer les départements et activités','core'),
 ('modules.manage','Activer ou désactiver les modules','core'),
 ('settings.manage','Modifier les paramètres généraux','core'),
 ('security.manage','Gérer les sessions et la sécurité','core'),
 ('devices.manage','Configurer les terminaux de pointage','core'),
 ('system.view','Consulter les informations système','core');
-- Moindre privilège : seules les nouvelles permissions vont au super administrateur
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='super_admin' AND p.code IN('admin.dashboard','roles.manage','departments.manage','modules.manage','settings.manage','security.manage','devices.manage','system.view');

INSERT INTO settings(k,v) VALUES
 ('company.address','Bobiel 1ère pompe'),
 ('company.phone','+227 91 12 38 12 / +227 99 48 53 48'),
 ('module.pos','1'),('module.quotes','1'),('module.services','1'),
 ('security.session_idle','30'),('security.max_fails','5'),('security.lock_minutes','15'),('security.pw_min','10');
