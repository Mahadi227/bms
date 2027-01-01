-- Production : bons de production liés aux commandes, étapes, opérateurs, contrôle qualité, historique,
-- matières premières (catalogue, mouvements), demandes de matières, bons de sortie, fichiers clients, notifications.
-- Prérequis : 007. Annulation : 008_production_down.sql. Compatible MySQL 8 et MariaDB 10.4+.
-- Les ateliers sont les départements existants (table departments) : aucune table d'ateliers en double.
SET NAMES utf8mb4;

CREATE TABLE productions(id INT AUTO_INCREMENT PRIMARY KEY, number VARCHAR(20) NOT NULL, quote_id INT NOT NULL, agency_id INT NOT NULL,
 department_id INT NULL, priority TINYINT NOT NULL DEFAULT 2, due_date DATE NULL, status VARCHAR(20) NOT NULL DEFAULT 'Brouillon',
 instructions TEXT NULL, qc_status VARCHAR(12) NULL, qc_note VARCHAR(255) NULL, qc_by INT NULL, qc_at DATETIME NULL,
 created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, validated_by INT NULL, validated_at DATETIME NULL,
 started_at DATETIME NULL, finished_by INT NULL, finished_at DATETIME NULL, transmitted_at DATETIME NULL, delivered_at DATETIME NULL,
 cancel_reason VARCHAR(255) NULL, rework_count INT UNSIGNED NOT NULL DEFAULT 0,
 UNIQUE KEY uq_prod_number(number), INDEX idx_prod_status(status,due_date), INDEX idx_prod_quote(quote_id),
 CONSTRAINT fk_prod_quote FOREIGN KEY(quote_id) REFERENCES quotes(id), CONSTRAINT fk_prod_agency FOREIGN KEY(agency_id) REFERENCES agencies(id),
 CONSTRAINT fk_prod_dept FOREIGN KEY(department_id) REFERENCES departments(id), CONSTRAINT fk_prod_creator FOREIGN KEY(created_by) REFERENCES users(id),
 CONSTRAINT fk_prod_validator FOREIGN KEY(validated_by) REFERENCES users(id), CONSTRAINT fk_prod_qc FOREIGN KEY(qc_by) REFERENCES users(id),
 CONSTRAINT fk_prod_finisher FOREIGN KEY(finished_by) REFERENCES users(id));

CREATE TABLE production_steps(id INT AUTO_INCREMENT PRIMARY KEY, production_id INT NOT NULL, position TINYINT UNSIGNED NOT NULL, name VARCHAR(80) NOT NULL,
 operator_id INT NULL, status VARCHAR(12) NOT NULL DEFAULT 'À faire', started_at DATETIME NULL, finished_at DATETIME NULL,
 INDEX idx_step_operator(operator_id,status), CONSTRAINT fk_step_prod FOREIGN KEY(production_id) REFERENCES productions(id),
 CONSTRAINT fk_step_operator FOREIGN KEY(operator_id) REFERENCES users(id));

-- Historique complet du bon (création, validation, modifications avec motif, étapes, contrôle, reprises, livraison)
CREATE TABLE production_events(id INT AUTO_INCREMENT PRIMARY KEY, production_id INT NOT NULL, user_id INT NOT NULL, kind VARCHAR(30) NOT NULL,
 details VARCHAR(1000) NULL, reason VARCHAR(255) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_pev_prod(production_id), CONSTRAINT fk_pev_prod FOREIGN KEY(production_id) REFERENCES productions(id), CONSTRAINT fk_pev_user FOREIGN KEY(user_id) REFERENCES users(id));

-- Matières premières et grand livre de stock (entrées, sorties, ajustements d'inventaire)
CREATE TABLE materials(id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(20) NOT NULL, name VARCHAR(120) NOT NULL, unit VARCHAR(12) NOT NULL DEFAULT 'u',
 stock DECIMAL(12,2) NOT NULL DEFAULT 0, min_stock DECIMAL(12,2) NOT NULL DEFAULT 0, active TINYINT NOT NULL DEFAULT 1, UNIQUE KEY uq_material_code(code));
CREATE TABLE material_requests(id INT AUTO_INCREMENT PRIMARY KEY, number VARCHAR(20) NOT NULL, production_id INT NOT NULL, user_id INT NOT NULL, reason VARCHAR(255) NOT NULL,
 status VARCHAR(12) NOT NULL DEFAULT 'Demandée', decided_by INT NULL, decided_at DATETIME NULL, refusal_reason VARCHAR(255) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_mreq_number(number), CONSTRAINT fk_mreq_prod FOREIGN KEY(production_id) REFERENCES productions(id), CONSTRAINT fk_mreq_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_mreq_decider FOREIGN KEY(decided_by) REFERENCES users(id));
CREATE TABLE material_request_items(id INT AUTO_INCREMENT PRIMARY KEY, request_id INT NOT NULL, material_id INT NOT NULL, qty DECIMAL(12,2) NOT NULL,
 CONSTRAINT fk_mri_req FOREIGN KEY(request_id) REFERENCES material_requests(id), CONSTRAINT fk_mri_mat FOREIGN KEY(material_id) REFERENCES materials(id));
CREATE TABLE stock_exits(id INT AUTO_INCREMENT PRIMARY KEY, number VARCHAR(20) NOT NULL, request_id INT NOT NULL, production_id INT NOT NULL, user_id INT NOT NULL,
 justification VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_exit_number(number), UNIQUE KEY uq_exit_request(request_id),
 CONSTRAINT fk_exit_req FOREIGN KEY(request_id) REFERENCES material_requests(id), CONSTRAINT fk_exit_prod FOREIGN KEY(production_id) REFERENCES productions(id),
 CONSTRAINT fk_exit_user FOREIGN KEY(user_id) REFERENCES users(id));
CREATE TABLE stock_movements(id INT AUTO_INCREMENT PRIMARY KEY, material_id INT NOT NULL, kind VARCHAR(12) NOT NULL, qty DECIMAL(12,2) NOT NULL, exit_id INT NULL,
 reason VARCHAR(255) NOT NULL, user_id INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_mov_material(material_id,created_at),
 CONSTRAINT fk_smov_mat FOREIGN KEY(material_id) REFERENCES materials(id), CONSTRAINT fk_smov_exit FOREIGN KEY(exit_id) REFERENCES stock_exits(id),
 CONSTRAINT fk_smov_user FOREIGN KEY(user_id) REFERENCES users(id));

-- Fichiers clients et techniques (stockés hors de la racine web, téléchargés via contrôle d'accès)
CREATE TABLE attachments(id INT AUTO_INCREMENT PRIMARY KEY, quote_id INT NOT NULL, production_id INT NULL, kind VARCHAR(12) NOT NULL DEFAULT 'client',
 name VARCHAR(160) NOT NULL, path VARCHAR(80) NOT NULL, size INT UNSIGNED NOT NULL, user_id INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_att_quote FOREIGN KEY(quote_id) REFERENCES quotes(id), CONSTRAINT fk_att_prod FOREIGN KEY(production_id) REFERENCES productions(id),
 CONSTRAINT fk_att_user FOREIGN KEY(user_id) REFERENCES users(id));

-- Notifications internes
CREATE TABLE notifications(id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, message VARCHAR(255) NOT NULL, link VARCHAR(120) NULL,
 read_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_notif_user(user_id,read_at),
 CONSTRAINT fk_notif_user FOREIGN KEY(user_id) REFERENCES users(id));

INSERT INTO permissions(code,label,module) VALUES
 ('production.view','Consulter la production','production'),('production.manage','Créer, planifier et affecter les bons de production','production'),
 ('production.work','Exécuter les étapes de production qui lui sont affectées','production'),('production.quality','Contrôle qualité','production'),
 ('production.validate','Valider la fin de production et transmettre pour livraison','production'),
 ('stock.view','Consulter les stocks','production'),('stock.request','Demander des matières premières','production'),
 ('stock.issue','Générer les bons de sortie de stock','production'),('stock.manage','Gérer le catalogue et les entrées de stock','production');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='super_admin' AND p.code IN('production.view','production.manage','production.work','production.quality','production.validate','stock.view','stock.request','stock.issue','stock.manage');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='production' AND p.code IN('production.view','production.manage','production.work','production.quality','production.validate','stock.view','stock.request','stock.issue');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code IN('operateur','graphiste') AND p.code='production.work';
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='magasinier' AND p.code IN('stock.view','stock.issue','stock.manage');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='directeur' AND p.code IN('production.view','stock.view');
INSERT INTO settings(k,v) VALUES('module.production','1'),('production.steps','Préparation,Fabrication,Finition');
