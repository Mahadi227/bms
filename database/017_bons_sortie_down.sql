-- Annulation de 017. À n'utiliser qu'après sauvegarde, pour un retour arrière volontaire :
-- les demandes hors production (inexistantes avant 017) sont supprimées, leurs bons de sortie déjà émis sont conservés (sans lien de demande),
-- les nouveaux statuts reviennent aux statuts d'origine (Brouillon / Validée / En préparation → Demandée ; Clôturée → Servie).
SET NAMES utf8mb4;
UPDATE stock_exits x JOIN material_requests m ON m.id=x.request_id SET x.request_id=NULL WHERE m.production_id IS NULL;
DELETE i FROM material_request_items i JOIN material_requests m ON m.id=i.request_id WHERE m.production_id IS NULL;
DELETE FROM material_requests WHERE production_id IS NULL;
UPDATE material_requests SET status='Demandée' WHERE status IN('Brouillon','Validée','En préparation');
UPDATE material_requests SET status='Servie' WHERE status='Clôturée';
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code IN('stock_exit.view','stock_exit.create','stock_exit.validate','stock_exit.execute');
DELETE FROM permissions WHERE code IN('stock_exit.view','stock_exit.create','stock_exit.validate','stock_exit.execute');
ALTER TABLE stock_exits DROP COLUMN beneficiary_category;
ALTER TABLE material_request_items DROP COLUMN qty_authorized;
ALTER TABLE material_requests DROP FOREIGN KEY fk_mreq_agency, DROP FOREIGN KEY fk_mreq_dept, DROP FOREIGN KEY fk_mreq_validator, DROP FOREIGN KEY fk_mreq_preparer, DROP FOREIGN KEY fk_mreq_closer;
ALTER TABLE material_requests DROP INDEX idx_mreq_agency;
ALTER TABLE material_requests DROP COLUMN agency_id, DROP COLUMN beneficiary_category, DROP COLUMN beneficiary, DROP COLUMN department_id, DROP COLUMN observations,
 DROP COLUMN validated_by, DROP COLUMN validated_at, DROP COLUMN prepared_by, DROP COLUMN prepared_at, DROP COLUMN closed_by, DROP COLUMN closed_at,
 MODIFY status VARCHAR(12) NOT NULL DEFAULT 'Demandée';
ALTER TABLE material_requests MODIFY production_id INT NOT NULL;
