-- Annule 009_operateur.sql. PERTE : signalements, dates d'acceptation, progression et notes des étapes. Sauvegardez avant.
SET NAMES utf8mb4;
UPDATE production_steps SET status='À faire' WHERE status='Acceptée';
DROP TABLE task_reports;
ALTER TABLE production_steps DROP FOREIGN KEY fk_step_updater;
ALTER TABLE production_steps DROP COLUMN accepted_at, DROP COLUMN progress, DROP COLUMN note, DROP COLUMN updated_by, DROP COLUMN updated_at;
