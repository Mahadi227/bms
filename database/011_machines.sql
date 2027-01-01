-- 011 – Machines et équipements (cahier des charges v2.0, §12 ; affectation aux étapes de production §11.2/§11.4 ; fiche de maintenance §14.2)
-- Réversible : 011_machines_down.sql. Module rattaché au module « production » (même interrupteur dans Paramètres).
SET NAMES utf8mb4;
CREATE TABLE machines(id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(30) NOT NULL, name VARCHAR(120) NOT NULL, category VARCHAR(60) NULL,
 brand VARCHAR(60) NULL, model VARCHAR(60) NULL, serial_no VARCHAR(80) NULL, acquired_on DATE NULL, agency_id INT NOT NULL, department_id INT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'Disponible', counter INT UNSIGNED NOT NULL DEFAULT 0, counter_unit VARCHAR(20) NULL,
 maintenance_days SMALLINT UNSIGNED NULL, next_maintenance DATE NULL, notes VARCHAR(500) NULL, active TINYINT NOT NULL DEFAULT 1,
 created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_machine_code(code), INDEX idx_machine_status(status),
 CONSTRAINT fk_machine_agency FOREIGN KEY(agency_id) REFERENCES agencies(id), CONSTRAINT fk_machine_dept FOREIGN KEY(department_id) REFERENCES departments(id),
 CONSTRAINT fk_machine_creator FOREIGN KEY(created_by) REFERENCES users(id));
-- Historique unique : maintenances (préventive / corrective, numérotées FM), pannes, relevés de compteur, changements d'état, affectations forcées
CREATE TABLE machine_events(id INT AUTO_INCREMENT PRIMARY KEY, machine_id INT NOT NULL, kind VARCHAR(20) NOT NULL, number VARCHAR(20) NULL,
 description VARCHAR(1000) NOT NULL, cost INT UNSIGNED NOT NULL DEFAULT 0, counter_value INT UNSIGNED NULL, provider VARCHAR(120) NULL,
 status VARCHAR(12) NOT NULL DEFAULT 'Clôturée', production_id INT NULL, user_id INT NOT NULL, closed_by INT NULL, closed_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_mevent_number(number), INDEX idx_mevent_machine(machine_id,kind),
 CONSTRAINT fk_mevent_machine FOREIGN KEY(machine_id) REFERENCES machines(id), CONSTRAINT fk_mevent_prod FOREIGN KEY(production_id) REFERENCES productions(id),
 CONSTRAINT fk_mevent_user FOREIGN KEY(user_id) REFERENCES users(id), CONSTRAINT fk_mevent_closer FOREIGN KEY(closed_by) REFERENCES users(id));
ALTER TABLE production_steps ADD COLUMN machine_id INT NULL AFTER operator_id, ADD CONSTRAINT fk_step_machine FOREIGN KEY(machine_id) REFERENCES machines(id);

INSERT INTO permissions(code,label,module) VALUES
 ('machines.view','Consulter le parc machines','production'),('machines.manage','Enregistrer et modifier les machines','production'),
 ('machines.maintain','Enregistrer maintenances, pannes et compteurs','production'),('machines.report','Signaler une panne sur une machine','production'),
 ('machines.override','Affecter une machine indisponible (avec motif)','production');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='super_admin' AND p.code IN('machines.view','machines.manage','machines.maintain','machines.report','machines.override');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='production' AND p.code IN('machines.view','machines.manage','machines.maintain','machines.report');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code IN('operateur','graphiste') AND p.code='machines.report';
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='directeur' AND p.code='machines.view';
INSERT INTO settings(k,v) VALUES('machines.categories','Impression,Découpe CNC,Découpe laser,Plasma,Gravure,Finition,Informatique,Autre');
