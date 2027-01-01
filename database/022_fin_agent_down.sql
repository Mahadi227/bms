-- 022 (retour) : retire l'espace Agent financier. Les justificatifs des sorties de caisse sont supprimés de la base
-- (les fichiers restent dans storage/attachments). Réaffectez d'abord les utilisateurs du rôle Agent financier.
DELETE FROM attachments WHERE movement_id IS NOT NULL;
ALTER TABLE attachments DROP FOREIGN KEY fk_att_movement;
ALTER TABLE attachments DROP INDEX fk_att_movement;
ALTER TABLE attachments DROP COLUMN movement_id;
ALTER TABLE attachments MODIFY quote_id INT NOT NULL;
ALTER TABLE cash_movements DROP COLUMN payment_reference, DROP COLUMN payee_account, DROP COLUMN planned_method;
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code IN('fin_agent.space','cash_exit.attach');
DELETE rp FROM role_permissions rp JOIN roles r ON r.id=rp.role_id WHERE r.code='agent_financier';
DELETE FROM permissions WHERE code IN('fin_agent.space','cash_exit.attach');
DELETE FROM roles WHERE code='agent_financier';
