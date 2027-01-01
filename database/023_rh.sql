-- 023 – Espaces Responsable RH et Agent RH, BMS Smart Attendance.
-- Dossiers employés (liés aux personnes, compte BMS facultatif), historique professionnel, horaires, pointages bruts IMMUABLES
-- (terminaux via API à jeton, ou import de fichier), corrections soumises à validation, congés et absences, feuilles mensuelles validées.
-- Aucune donnée biométrique : BMS ne connaît que le numéro d'enrôlement de l'employé sur les terminaux.
-- Documents RH : table attachments existante. Prérequis : 003 (terminaux, départements), 014 (personnes), 022. Annulation : 023_rh_down.sql
CREATE TABLE hr_shifts(id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(60) NOT NULL UNIQUE, start_time TIME NOT NULL, end_time TIME NOT NULL,
 break_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60, grace_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 10, work_days VARCHAR(20) NOT NULL DEFAULT '1,2,3,4,5', active TINYINT NOT NULL DEFAULT 1);
INSERT INTO hr_shifts(name,start_time,end_time,break_minutes,grace_minutes,work_days) VALUES('Journée (8 h – 17 h)','08:00','17:00',60,10,'1,2,3,4,5');

CREATE TABLE employees(id INT AUTO_INCREMENT PRIMARY KEY, number VARCHAR(20) NOT NULL UNIQUE, person_id INT NOT NULL UNIQUE, user_id INT NULL UNIQUE,
 agency_id INT NOT NULL, department_id INT NULL, job_title VARCHAR(120) NULL, status VARCHAR(12) NOT NULL DEFAULT 'Actif', contract_type VARCHAR(20) NULL,
 hire_date DATE NOT NULL, contract_end DATE NULL, end_date DATE NULL, end_reason VARCHAR(255) NULL,
 birth_date DATE NULL, gender CHAR(1) NULL, national_id VARCHAR(40) NULL, id_expires DATE NULL, social_number VARCHAR(40) NULL,
 address VARCHAR(255) NULL, emergency_contact VARCHAR(160) NULL, salary INT UNSIGNED NULL, shift_id INT NULL, enroll_no VARCHAR(20) NULL UNIQUE,
 created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_emp_status(status), CONSTRAINT fk_emp_person FOREIGN KEY(person_id) REFERENCES persons(id), CONSTRAINT fk_emp_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_emp_agency FOREIGN KEY(agency_id) REFERENCES agencies(id), CONSTRAINT fk_emp_dept FOREIGN KEY(department_id) REFERENCES departments(id),
 CONSTRAINT fk_emp_shift FOREIGN KEY(shift_id) REFERENCES hr_shifts(id), CONSTRAINT fk_emp_creator FOREIGN KEY(created_by) REFERENCES users(id));

CREATE TABLE hr_events(id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NOT NULL, kind VARCHAR(20) NOT NULL, details VARCHAR(255) NOT NULL,
 effective_date DATE NULL, user_id INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_hrev_emp(employee_id,id),
 CONSTRAINT fk_hrev_emp FOREIGN KEY(employee_id) REFERENCES employees(id), CONSTRAINT fk_hrev_user FOREIGN KEY(user_id) REFERENCES users(id));

CREATE TABLE hr_leaves(id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NOT NULL, type VARCHAR(30) NOT NULL, start_date DATE NOT NULL, end_date DATE NOT NULL,
 days SMALLINT UNSIGNED NOT NULL, reason VARCHAR(255) NULL, status VARCHAR(12) NOT NULL DEFAULT 'Demandée', recorded_by INT NOT NULL, recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 decided_by INT NULL, decided_at DATETIME NULL, decision_note VARCHAR(255) NULL, INDEX idx_leave_emp(employee_id,start_date), INDEX idx_leave_status(status),
 CONSTRAINT fk_leave_emp FOREIGN KEY(employee_id) REFERENCES employees(id), CONSTRAINT fk_leave_rec FOREIGN KEY(recorded_by) REFERENCES users(id),
 CONSTRAINT fk_leave_dec FOREIGN KEY(decided_by) REFERENCES users(id));

CREATE TABLE att_imports(id INT AUTO_INCREMENT PRIMARY KEY, source VARCHAR(10) NOT NULL, device_id INT NULL, filename VARCHAR(160) NULL,
 total INT UNSIGNED NOT NULL DEFAULT 0, inserted INT UNSIGNED NOT NULL DEFAULT 0, duplicates INT UNSIGNED NOT NULL DEFAULT 0, rejected INT UNSIGNED NOT NULL DEFAULT 0,
 user_id INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_atti_device FOREIGN KEY(device_id) REFERENCES attendance_devices(id), CONSTRAINT fk_atti_user FOREIGN KEY(user_id) REFERENCES users(id));
-- Pointages bruts : jamais modifiés ni supprimés par l'application (seule la purge de conservation, journalisée, les retire).
CREATE TABLE att_punches(id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NULL, enroll_no VARCHAR(20) NOT NULL, punched_at DATETIME NOT NULL,
 kind VARCHAR(10) NOT NULL DEFAULT 'auto', source VARCHAR(10) NOT NULL, device_id INT NULL, import_id INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_punch(enroll_no,punched_at), INDEX idx_punch_emp(employee_id,punched_at), INDEX idx_punch_at(punched_at),
 CONSTRAINT fk_punch_emp FOREIGN KEY(employee_id) REFERENCES employees(id), CONSTRAINT fk_punch_device FOREIGN KEY(device_id) REFERENCES attendance_devices(id),
 CONSTRAINT fk_punch_import FOREIGN KEY(import_id) REFERENCES att_imports(id));
-- Corrections : ajout d'un pointage manquant ou neutralisation d'un pointage erroné, sans toucher au pointage d'origine.
CREATE TABLE att_corrections(id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NOT NULL, day DATE NOT NULL, action VARCHAR(12) NOT NULL,
 punched_at DATETIME NULL, punch_id INT NULL, reason VARCHAR(255) NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'Préparée',
 prepared_by INT NOT NULL, prepared_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, decided_by INT NULL, decided_at DATETIME NULL, decision_note VARCHAR(255) NULL,
 INDEX idx_corr_emp(employee_id,day), INDEX idx_corr_status(status),
 CONSTRAINT fk_corr_emp FOREIGN KEY(employee_id) REFERENCES employees(id), CONSTRAINT fk_corr_punch FOREIGN KEY(punch_id) REFERENCES att_punches(id) ON DELETE SET NULL,
 CONSTRAINT fk_corr_prep FOREIGN KEY(prepared_by) REFERENCES users(id), CONSTRAINT fk_corr_dec FOREIGN KEY(decided_by) REFERENCES users(id));
-- Feuilles de présence mensuelles (par agence) : préparées, puis validées par une autre personne ; figées une fois validées.
CREATE TABLE att_sheets(id INT AUTO_INCREMENT PRIMARY KEY, month CHAR(7) NOT NULL, agency_id INT NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'Préparée',
 prepared_by INT NOT NULL, prepared_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, decided_by INT NULL, decided_at DATETIME NULL, decision_note VARCHAR(255) NULL,
 UNIQUE KEY uq_sheet(month,agency_id), CONSTRAINT fk_sheet_agency FOREIGN KEY(agency_id) REFERENCES agencies(id),
 CONSTRAINT fk_sheet_prep FOREIGN KEY(prepared_by) REFERENCES users(id), CONSTRAINT fk_sheet_dec FOREIGN KEY(decided_by) REFERENCES users(id));
CREATE TABLE att_sheet_lines(sheet_id INT NOT NULL, employee_id INT NOT NULL, workdays SMALLINT UNSIGNED NOT NULL, present_days SMALLINT UNSIGNED NOT NULL,
 absent_days SMALLINT UNSIGNED NOT NULL, leave_days SMALLINT UNSIGNED NOT NULL, late_count SMALLINT UNSIGNED NOT NULL, late_minutes INT UNSIGNED NOT NULL,
 worked_minutes INT UNSIGNED NOT NULL, overtime_minutes INT UNSIGNED NOT NULL, anomalies SMALLINT UNSIGNED NOT NULL, PRIMARY KEY(sheet_id,employee_id),
 CONSTRAINT fk_sl_sheet FOREIGN KEY(sheet_id) REFERENCES att_sheets(id), CONSTRAINT fk_sl_emp FOREIGN KEY(employee_id) REFERENCES employees(id));

-- Documents du personnel (contrats, pièces, justificatifs) dans la table des fichiers existante.
ALTER TABLE attachments ADD COLUMN employee_id INT NULL AFTER movement_id, ADD COLUMN leave_id INT NULL AFTER employee_id,
 ADD COLUMN correction_id INT NULL AFTER leave_id, ADD COLUMN expires_on DATE NULL AFTER correction_id,
 ADD CONSTRAINT fk_att_employee FOREIGN KEY(employee_id) REFERENCES employees(id), ADD CONSTRAINT fk_att_leave FOREIGN KEY(leave_id) REFERENCES hr_leaves(id),
 ADD CONSTRAINT fk_att_correction FOREIGN KEY(correction_id) REFERENCES att_corrections(id);

INSERT INTO roles(code,name) VALUES('agent_rh','Agent RH');
INSERT INTO permissions(code,label,module) VALUES
 ('hr.view','Consulter le personnel, les présences et les absences','core'),
 ('hr.manage','Enregistrer les employés et mettre à jour leurs informations administratives','core'),
 ('hr.documents','Classer les documents du personnel','core'),
 ('hr.assign','Affectations, fonctions, contrats et statuts des employés','core'),
 ('hr.salary','Consulter et modifier les salaires (confidentiel)','core'),
 ('hr.validate','Valider congés, corrections de pointage et feuilles de présence','core'),
 ('hr.settings','Horaires, shifts, paramètres RH et purge des pointages','core'),
 ('hr.export','Exporter les rapports RH (PDF, Excel, CSV)','core'),
 ('attendance.import','Importer les pointages des terminaux','core'),
 ('attendance.prepare','Recevoir les demandes de congé, préparer corrections et feuilles de présence','core');
-- Responsable RH : tout l'espace. Agent RH : enregistre, classe, consulte, prépare ; ne valide pas, ne voit pas les salaires, ne règle rien.
INSERT INTO role_permissions(role_id,permission_id) SELECT r.id,p.id FROM roles r JOIN permissions p
 WHERE (r.code='rh' AND p.code IN('hr.view','hr.manage','hr.documents','hr.assign','hr.salary','hr.validate','hr.settings','hr.export','attendance.import','attendance.prepare'))
    OR (r.code='agent_rh' AND p.code IN('hr.view','hr.manage','hr.documents','hr.export','attendance.import','attendance.prepare'))
    OR (r.code='super_admin' AND p.code LIKE 'hr.%') OR (r.code='super_admin' AND p.code LIKE 'attendance.%');
