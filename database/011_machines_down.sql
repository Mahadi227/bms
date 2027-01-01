-- Annule 011_machines.sql. Sauvegardez avant : parc machines, maintenances, pannes et affectations machines des étapes sont supprimés.
SET NAMES utf8mb4;
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code IN('machines.view','machines.manage','machines.maintain','machines.report','machines.override');
DELETE FROM permissions WHERE code IN('machines.view','machines.manage','machines.maintain','machines.report','machines.override');
DELETE FROM settings WHERE k='machines.categories';
ALTER TABLE production_steps DROP FOREIGN KEY fk_step_machine;
ALTER TABLE production_steps DROP INDEX fk_step_machine, DROP COLUMN machine_id;
DROP TABLE machine_events;
DROP TABLE machines;
