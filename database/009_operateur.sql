-- Espace Opérateur / Technicien : acceptation, progression et dernier auteur des étapes ; signalements (difficulté, besoin de matériel).
-- Prérequis : 008. Annulation : 009_operateur_down.sql. Compatible MySQL 8 et MariaDB 10.4+.
SET NAMES utf8mb4;
ALTER TABLE production_steps ADD COLUMN accepted_at DATETIME NULL, ADD COLUMN progress TINYINT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN note VARCHAR(255) NULL,
 ADD COLUMN updated_by INT NULL, ADD COLUMN updated_at DATETIME NULL, ADD CONSTRAINT fk_step_updater FOREIGN KEY(updated_by) REFERENCES users(id);
UPDATE production_steps SET progress=100 WHERE status='Terminée';
-- Signalements de l'opérateur : ils informent le responsable, sans jamais créer de demande de matières ni de sortie de stock officielle
CREATE TABLE task_reports(id INT AUTO_INCREMENT PRIMARY KEY, production_id INT NOT NULL, step_id INT NOT NULL, user_id INT NOT NULL, kind VARCHAR(12) NOT NULL,
 content VARCHAR(500) NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'Ouvert', handled_by INT NULL, handled_at DATETIME NULL, response VARCHAR(255) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_report_status(status), INDEX idx_report_user(user_id,created_at),
 CONSTRAINT fk_rep_prod FOREIGN KEY(production_id) REFERENCES productions(id), CONSTRAINT fk_rep_step FOREIGN KEY(step_id) REFERENCES production_steps(id),
 CONSTRAINT fk_rep_user FOREIGN KEY(user_id) REFERENCES users(id), CONSTRAINT fk_rep_handler FOREIGN KEY(handled_by) REFERENCES users(id));
