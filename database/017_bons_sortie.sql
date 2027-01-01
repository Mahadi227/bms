-- 017 – Bon de sortie (stock) : demande généralisée avec validation hiérarchique (intégration des quatre bons, étape 2, docs/audit-bons.md).
-- Pas de table concurrente : material_requests (DM) devient la demande de sortie, hors production possible ;
-- stock_exits (BS) reste le seul document qui génère les mouvements de stock.
-- Workflow : Brouillon → Demandée (soumise, en attente de validation) → Validée (quantités autorisées) ou Refusée → En préparation → Servie (sortie effectuée) → Clôturée.
-- Les demandes existantes (production) conservent leur statut ; leur agence est reprise du bon de production.
-- Réversible : 017_bons_sortie_down.sql.
SET NAMES utf8mb4;
ALTER TABLE material_requests MODIFY production_id INT NULL;
ALTER TABLE material_requests
 MODIFY status VARCHAR(20) NOT NULL DEFAULT 'Demandée',
 ADD COLUMN agency_id INT NULL AFTER number,
 ADD COLUMN beneficiary_category VARCHAR(12) NULL AFTER user_id,
 ADD COLUMN beneficiary VARCHAR(120) NULL AFTER beneficiary_category,
 ADD COLUMN department_id INT NULL AFTER beneficiary,
 ADD COLUMN observations VARCHAR(255) NULL AFTER reason,
 ADD COLUMN validated_by INT NULL AFTER refusal_reason,
 ADD COLUMN validated_at DATETIME NULL AFTER validated_by,
 ADD COLUMN prepared_by INT NULL AFTER validated_at,
 ADD COLUMN prepared_at DATETIME NULL AFTER prepared_by,
 ADD COLUMN closed_by INT NULL AFTER prepared_at,
 ADD COLUMN closed_at DATETIME NULL AFTER closed_by,
 ADD INDEX idx_mreq_agency(agency_id,status),
 ADD CONSTRAINT fk_mreq_agency FOREIGN KEY(agency_id) REFERENCES agencies(id),
 ADD CONSTRAINT fk_mreq_dept FOREIGN KEY(department_id) REFERENCES departments(id),
 ADD CONSTRAINT fk_mreq_validator FOREIGN KEY(validated_by) REFERENCES users(id),
 ADD CONSTRAINT fk_mreq_preparer FOREIGN KEY(prepared_by) REFERENCES users(id),
 ADD CONSTRAINT fk_mreq_closer FOREIGN KEY(closed_by) REFERENCES users(id);
UPDATE material_requests m JOIN productions p ON p.id=m.production_id SET m.agency_id=p.agency_id;
ALTER TABLE material_requests MODIFY agency_id INT NOT NULL;
-- Quantité autorisée par le valideur (NULL tant que la ligne n'est pas validée ; demandes de production : quantité demandée)
ALTER TABLE material_request_items ADD COLUMN qty_authorized DECIMAL(12,2) NULL AFTER qty;
ALTER TABLE stock_exits ADD COLUMN beneficiary_category VARCHAR(12) NULL AFTER number;

INSERT INTO permissions(code,label,module) VALUES
 ('stock_exit.view','Consulter les demandes et bons de sortie','production'),
 ('stock_exit.create','Initier une demande de sortie de stock','production'),
 ('stock_exit.validate','Valider ou refuser les demandes de sortie (quantités autorisées)','production'),
 ('stock_exit.execute','Préparer et exécuter les sorties validées (magasin)','production');
-- Accordées d'après les habilitations existantes (aucun rôle codé en dur)
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT DISTINCT rp.role_id,n.id FROM role_permissions rp JOIN permissions o ON o.id=rp.permission_id JOIN permissions n ON
  (n.code='stock_exit.view' AND o.code IN('stock.view','stock.issue','stock.manage'))
  OR (n.code='stock_exit.create' AND o.code IN('stock.request','stock.issue','requests.create'))
  OR (n.code='stock_exit.validate' AND o.code='stock.manage')
  OR (n.code='stock_exit.execute' AND o.code='stock.issue');
