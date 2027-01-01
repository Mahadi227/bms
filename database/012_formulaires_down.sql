-- Annule 012_formulaires.sql. Sauvegardez avant : les rubriques de fiche des bons de production et les lignes des sorties de caisse sont perdues.
-- Les bons de sortie directs (hors production) sont supprimés ; leurs quantités sont remises en stock pour garder un stock cohérent.
SET NAMES utf8mb4;
UPDATE materials m JOIN (SELECT s.material_id,SUM(-s.qty) q FROM stock_movements s JOIN stock_exits x ON x.id=s.exit_id WHERE x.request_id IS NULL GROUP BY s.material_id) d ON d.material_id=m.id SET m.stock=m.stock+d.q;
DELETE s FROM stock_movements s JOIN stock_exits x ON x.id=s.exit_id WHERE x.request_id IS NULL;
DELETE FROM stock_exits WHERE request_id IS NULL;
ALTER TABLE stock_exits DROP COLUMN beneficiary, MODIFY request_id INT NOT NULL, MODIFY production_id INT NOT NULL;
DROP TABLE cash_movement_lines;
ALTER TABLE productions DROP COLUMN tasks, DROP COLUMN work_types, DROP COLUMN width, DROP COLUMN width_unit, DROP COLUMN height, DROP COLUMN height_unit,
 DROP COLUMN other_dims, DROP COLUMN qty_to_produce, DROP COLUMN result;
DELETE FROM settings WHERE k IN('company.legal_name','company.tagline','company.slogan','company.email','company.rccm','company.nif','production.work_types');
