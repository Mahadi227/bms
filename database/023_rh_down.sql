-- 023 (retour) : retire les espaces RH et Smart Attendance. Les dossiers employés, pointages, congés et feuilles sont supprimés
-- (exportez-les avant) ; les fichiers restent dans storage/attachments. Réaffectez d'abord les utilisateurs du rôle Agent RH.
DELETE FROM attachments WHERE employee_id IS NOT NULL OR leave_id IS NOT NULL OR correction_id IS NOT NULL;
ALTER TABLE attachments DROP FOREIGN KEY fk_att_employee, DROP FOREIGN KEY fk_att_leave, DROP FOREIGN KEY fk_att_correction;
ALTER TABLE attachments DROP INDEX fk_att_employee, DROP INDEX fk_att_leave, DROP INDEX fk_att_correction;
ALTER TABLE attachments DROP COLUMN expires_on, DROP COLUMN correction_id, DROP COLUMN leave_id, DROP COLUMN employee_id;
DROP TABLE att_sheet_lines;
DROP TABLE att_sheets;
DROP TABLE att_corrections;
DROP TABLE att_punches;
DROP TABLE att_imports;
DROP TABLE hr_leaves;
DROP TABLE hr_events;
DROP TABLE employees;
DROP TABLE hr_shifts;
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code LIKE 'hr.%' OR p.code IN('attendance.import','attendance.prepare');
DELETE rp FROM role_permissions rp JOIN roles r ON r.id=rp.role_id WHERE r.code='agent_rh';
DELETE FROM permissions WHERE code LIKE 'hr.%' OR code IN('attendance.import','attendance.prepare');
DELETE FROM roles WHERE code='agent_rh';
DELETE FROM settings WHERE k LIKE 'hr.%';
