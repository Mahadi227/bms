-- 020 – Espace stock / magasinier : catégories, unités, type d'article, coût moyen pondéré (CMP), fournisseurs,
-- réceptions (bons de réception BR), lots tracés, ajustements proposés puis approuvés, inventaires, historique valorisé.
-- Le stock reste suivi par article (materials.stock) ; stock_movements reste le grand livre unique.

CREATE TABLE material_categories(id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL, active TINYINT NOT NULL DEFAULT 1,
 UNIQUE KEY uq_matcat_name(name));
INSERT INTO material_categories(name) VALUES('Matières premières'),('Consommables'),('Fournitures'),('Produits finis');

CREATE TABLE stock_units(id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(12) NOT NULL, label VARCHAR(60) NULL, active TINYINT NOT NULL DEFAULT 1,
 UNIQUE KEY uq_unit_name(name));
INSERT INTO stock_units(name,label) VALUES('u','Unité'),('m','Mètre'),('m²','Mètre carré'),('kg','Kilogramme'),('l','Litre'),('rouleau','Rouleau'),('feuille','Feuille'),('boîte','Boîte'),('rame','Rame');
INSERT IGNORE INTO stock_units(name) SELECT DISTINCT unit FROM materials;

ALTER TABLE materials ADD category_id INT NULL AFTER name, ADD kind VARCHAR(20) NOT NULL DEFAULT 'Matière première' AFTER category_id,
 ADD avg_cost DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER min_stock, ADD CONSTRAINT fk_mat_cat FOREIGN KEY(category_id) REFERENCES material_categories(id);

CREATE TABLE suppliers(id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, phone VARCHAR(30) NULL, email VARCHAR(120) NULL,
 address VARCHAR(255) NULL, nif VARCHAR(40) NULL, active TINYINT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_supplier_name(name));

CREATE TABLE stock_receipts(id INT AUTO_INCREMENT PRIMARY KEY, number VARCHAR(20) NOT NULL, source VARCHAR(20) NOT NULL DEFAULT 'Fournisseur',
 supplier_id INT NULL, supplier_ref VARCHAR(60) NULL, received_on DATE NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'Brouillon', notes VARCHAR(255) NULL,
 created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, validated_by INT NULL, validated_at DATETIME NULL,
 cancelled_by INT NULL, cancelled_at DATETIME NULL, cancel_reason VARCHAR(255) NULL,
 UNIQUE KEY uq_receipt_number(number), INDEX idx_receipt_status(status),
 CONSTRAINT fk_rcpt_supplier FOREIGN KEY(supplier_id) REFERENCES suppliers(id), CONSTRAINT fk_rcpt_creator FOREIGN KEY(created_by) REFERENCES users(id),
 CONSTRAINT fk_rcpt_validator FOREIGN KEY(validated_by) REFERENCES users(id), CONSTRAINT fk_rcpt_canceller FOREIGN KEY(cancelled_by) REFERENCES users(id));
CREATE TABLE stock_receipt_items(id INT AUTO_INCREMENT PRIMARY KEY, receipt_id INT NOT NULL, material_id INT NOT NULL, qty DECIMAL(12,2) NOT NULL,
 unit_cost DECIMAL(14,2) NOT NULL DEFAULT 0, lot_number VARCHAR(40) NULL, expiry_date DATE NULL,
 CONSTRAINT fk_rcpti_receipt FOREIGN KEY(receipt_id) REFERENCES stock_receipts(id), CONSTRAINT fk_rcpti_mat FOREIGN KEY(material_id) REFERENCES materials(id));

CREATE TABLE stock_adjustments(id INT AUTO_INCREMENT PRIMARY KEY, number VARCHAR(20) NOT NULL, material_id INT NOT NULL,
 qty_system DECIMAL(12,2) NOT NULL, qty_counted DECIMAL(12,2) NOT NULL, delta DECIMAL(12,2) NOT NULL, reason VARCHAR(255) NOT NULL,
 status VARCHAR(12) NOT NULL DEFAULT 'Proposé', proposed_by INT NOT NULL, proposed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 decided_by INT NULL, decided_at DATETIME NULL, decision_note VARCHAR(255) NULL,
 UNIQUE KEY uq_adj_number(number), INDEX idx_adj_status(status),
 CONSTRAINT fk_adj_mat FOREIGN KEY(material_id) REFERENCES materials(id), CONSTRAINT fk_adj_proposer FOREIGN KEY(proposed_by) REFERENCES users(id),
 CONSTRAINT fk_adj_decider FOREIGN KEY(decided_by) REFERENCES users(id));

CREATE TABLE inventories(id INT AUTO_INCREMENT PRIMARY KEY, number VARCHAR(20) NOT NULL, category_id INT NULL, status VARCHAR(12) NOT NULL DEFAULT 'En cours',
 notes VARCHAR(255) NULL, created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, submitted_by INT NULL, submitted_at DATETIME NULL,
 decided_by INT NULL, decided_at DATETIME NULL, decision_note VARCHAR(255) NULL,
 UNIQUE KEY uq_inv_number(number), INDEX idx_inv_status(status),
 CONSTRAINT fk_inv_cat FOREIGN KEY(category_id) REFERENCES material_categories(id), CONSTRAINT fk_inv_creator FOREIGN KEY(created_by) REFERENCES users(id),
 CONSTRAINT fk_inv_submitter FOREIGN KEY(submitted_by) REFERENCES users(id), CONSTRAINT fk_inv_decider FOREIGN KEY(decided_by) REFERENCES users(id));
CREATE TABLE inventory_lines(id INT AUTO_INCREMENT PRIMARY KEY, inventory_id INT NOT NULL, material_id INT NOT NULL, qty_system DECIMAL(12,2) NOT NULL,
 qty_counted DECIMAL(12,2) NULL, note VARCHAR(120) NULL, UNIQUE KEY uq_invline(inventory_id,material_id),
 CONSTRAINT fk_invl_inv FOREIGN KEY(inventory_id) REFERENCES inventories(id), CONSTRAINT fk_invl_mat FOREIGN KEY(material_id) REFERENCES materials(id));

ALTER TABLE stock_movements ADD unit_cost DECIMAL(14,2) NULL, ADD balance_after DECIMAL(12,2) NULL, ADD receipt_id INT NULL, ADD adjustment_id INT NULL,
 ADD inventory_id INT NULL, ADD lot_number VARCHAR(40) NULL, ADD expiry_date DATE NULL, ADD INDEX idx_mov_kind(kind,created_at),
 ADD CONSTRAINT fk_smov_receipt FOREIGN KEY(receipt_id) REFERENCES stock_receipts(id), ADD CONSTRAINT fk_smov_adj FOREIGN KEY(adjustment_id) REFERENCES stock_adjustments(id),
 ADD CONSTRAINT fk_smov_inv FOREIGN KEY(inventory_id) REFERENCES inventories(id);

INSERT INTO permissions(code,label,module) VALUES
 ('stock.receive','Enregistrer les réceptions et entrées de stock, gérer les fournisseurs','production'),
 ('stock.adjust','Proposer des ajustements et saisir les inventaires','production'),
 ('stock.adjust_approve','Approuver les ajustements et valider les inventaires','production');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT DISTINCT rp.role_id,n.id FROM role_permissions rp JOIN permissions o ON o.id=rp.permission_id JOIN permissions n ON
  (n.code IN('stock.receive','stock.adjust') AND o.code='stock.manage')
  OR (n.code='stock.adjust_approve' AND o.code='production.manage');
