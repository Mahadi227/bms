-- 018 – Bon de livraison (intégration des quatre bons, étape 3, docs/audit-bons.md).
-- Un bon (BL) par remise : rattaché à une commande (devis accepté), et le cas échéant au bon de production et au bon de sortie.
-- Livraisons partielles : quantités prévues / effectivement livrées par ligne ; le reste à livrer est recalculé (jamais au-delà du commandé).
-- Workflow : Brouillon → Validé → En préparation → En cours (de livraison) → Livré partiellement / Livré → Confirmé → Clôturé (ou Annulé avant remise).
-- Aucun lien automatique vers la facturation ni l'encaissement.
-- Reprise : chaque remise déjà enregistrée sur une commande (quotes.delivered_at) devient un BL « Livré » couvrant toutes ses lignes.
-- Réversible : 018_bons_livraison_down.sql.
SET NAMES utf8mb4;
CREATE TABLE deliveries(id INT AUTO_INCREMENT PRIMARY KEY, number VARCHAR(20) NOT NULL, agency_id INT NOT NULL, quote_id INT NOT NULL,
 production_id INT NULL, stock_exit_id INT NULL, status VARCHAR(24) NOT NULL DEFAULT 'Brouillon', mode VARCHAR(10) NOT NULL DEFAULT 'livraison',
 beneficiary_category VARCHAR(12) NULL, planned_date DATE NULL, address VARCHAR(255) NULL, driver VARCHAR(120) NULL, receiver VARCHAR(120) NULL,
 observations VARCHAR(255) NULL, reserves VARCHAR(500) NULL, cancel_reason VARCHAR(255) NULL,
 created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, validated_by INT NULL, validated_at DATETIME NULL,
 shipped_at DATETIME NULL, delivered_by INT NULL, delivered_at DATETIME NULL, confirmed_by INT NULL, confirmed_at DATETIME NULL, closed_by INT NULL, closed_at DATETIME NULL,
 UNIQUE KEY uq_delivery_number(number), INDEX idx_delivery_quote(quote_id,status), INDEX idx_delivery_agency(agency_id,status),
 CONSTRAINT fk_dlv_agency FOREIGN KEY(agency_id) REFERENCES agencies(id), CONSTRAINT fk_dlv_quote FOREIGN KEY(quote_id) REFERENCES quotes(id),
 CONSTRAINT fk_dlv_prod FOREIGN KEY(production_id) REFERENCES productions(id), CONSTRAINT fk_dlv_exit FOREIGN KEY(stock_exit_id) REFERENCES stock_exits(id),
 CONSTRAINT fk_dlv_creator FOREIGN KEY(created_by) REFERENCES users(id), CONSTRAINT fk_dlv_validator FOREIGN KEY(validated_by) REFERENCES users(id),
 CONSTRAINT fk_dlv_deliverer FOREIGN KEY(delivered_by) REFERENCES users(id), CONSTRAINT fk_dlv_confirmer FOREIGN KEY(confirmed_by) REFERENCES users(id),
 CONSTRAINT fk_dlv_closer FOREIGN KEY(closed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE delivery_items(id INT AUTO_INCREMENT PRIMARY KEY, delivery_id INT NOT NULL, quote_item_id INT NOT NULL, label VARCHAR(120) NOT NULL,
 qty_planned INT UNSIGNED NOT NULL, qty_delivered INT UNSIGNED NULL,
 UNIQUE KEY uq_dlv_item(delivery_id,quote_item_id),
 CONSTRAINT fk_dli_delivery FOREIGN KEY(delivery_id) REFERENCES deliveries(id), CONSTRAINT fk_dli_qitem FOREIGN KEY(quote_item_id) REFERENCES quote_items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Reprise des remises existantes (numérotation BL-AAAA-NNNNNN par année de remise)
INSERT INTO deliveries(number,agency_id,quote_id,production_id,status,mode,receiver,created_by,created_at,delivered_by,delivered_at)
 SELECT CONCAT('BL-',x.y,'-',LPAD(x.n,6,'0')),q.agency_id,q.id,(SELECT MAX(p.id) FROM productions p WHERE p.quote_id=q.id AND p.status='Livrée'),'Livré','retrait',q.delivered_to,q.user_id,q.delivered_at,NULL,q.delivered_at
 FROM quotes q JOIN (SELECT id,YEAR(delivered_at) y,ROW_NUMBER() OVER(PARTITION BY YEAR(delivered_at) ORDER BY delivered_at,id) n FROM quotes WHERE delivered_at IS NOT NULL) x ON x.id=q.id;
INSERT INTO delivery_items(delivery_id,quote_item_id,label,qty_planned,qty_delivered)
 SELECT d.id,i.id,i.label,i.qty,i.qty FROM deliveries d JOIN quote_items i ON i.quote_id=d.quote_id;

INSERT INTO permissions(code,label,module) VALUES
 ('delivery.view','Consulter les bons de livraison','quotes'),
 ('delivery.create','Établir les bons de livraison et enregistrer les remises','quotes'),
 ('delivery.validate','Valider, clôturer ou annuler les bons de livraison','quotes'),
 ('delivery.confirm','Confirmer la réception par le client','quotes');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT DISTINCT rp.role_id,n.id FROM role_permissions rp JOIN permissions o ON o.id=rp.permission_id JOIN permissions n ON
  (n.code='delivery.view' AND o.code IN('orders.deliver','tracking.view'))
  OR (n.code IN('delivery.create','delivery.confirm') AND o.code='orders.deliver')
  OR (n.code='delivery.validate' AND o.code='reception.supervise');
