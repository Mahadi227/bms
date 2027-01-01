-- 016 – Bon de production : clôture / archivage et permissions fines (intégration des quatre bons, étape 1, docs/audit-bons.md).
-- Statuts conservés (décision 1) ; nouveau statut « Clôturée » après « Livrée ». Aucune donnée existante n'est modifiée.
-- Les permissions fines complètent production.manage : elles sont accordées aux rôles qui la détiennent déjà (aucun droit perdu ni gagné).
-- Réversible : 016_bons_production_down.sql.
SET NAMES utf8mb4;
ALTER TABLE productions
 ADD COLUMN closed_by INT NULL AFTER delivered_at,
 ADD COLUMN closed_at DATETIME NULL AFTER closed_by,
 ADD CONSTRAINT fk_prod_closer FOREIGN KEY(closed_by) REFERENCES users(id);

INSERT INTO permissions(code,label,module) VALUES
 ('production.create','Créer un bon de production','production'),
 ('production.edit','Modifier la fiche d’un bon de production','production'),
 ('production.assign','Affecter opérateurs et machines aux étapes','production'),
 ('production.close','Clôturer et archiver les bons livrés','production');
INSERT INTO role_permissions(role_id,permission_id)
 SELECT rp.role_id,p.id FROM role_permissions rp JOIN permissions m ON m.id=rp.permission_id AND m.code='production.manage'
 JOIN permissions p ON p.code IN('production.create','production.edit','production.assign','production.close');
