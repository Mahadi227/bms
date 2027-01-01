-- Annulation de 016 : les bons clôturés redeviennent « Livrée » (état précédent), puis colonnes et permissions retirées.
SET NAMES utf8mb4;
UPDATE productions SET status='Livrée' WHERE status='Clôturée';
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code IN('production.create','production.edit','production.assign','production.close');
DELETE FROM permissions WHERE code IN('production.create','production.edit','production.assign','production.close');
ALTER TABLE productions DROP FOREIGN KEY fk_prod_closer;
ALTER TABLE productions DROP COLUMN closed_by, DROP COLUMN closed_at;
