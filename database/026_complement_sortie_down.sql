-- 026 (retour) : retire le complément de sortie de caisse. Les compléments déjà créés restent des sorties de caisse ordinaires (lien parent perdu).
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code='cash_exit.adjust';
DELETE FROM permissions WHERE code='cash_exit.adjust';
ALTER TABLE cash_movements DROP FOREIGN KEY fk_cm_parent;
ALTER TABLE cash_movements DROP KEY idx_cm_parent, DROP COLUMN parent_id;
