-- Caisse / POS : sessions de caisse, encaissements séparés des ventes, sorties de caisse, factures, annulations tracées.
-- Prérequis : 006. Annulation : 007_caisse_down.sql. Compatible MySQL 8 et MariaDB 10.4+.
SET NAMES utf8mb4;

-- Sessions de caisse (open_flag=1 tant qu'ouverte : l'index unique interdit deux caisses ouvertes pour un même caissier)
CREATE TABLE cash_sessions(id INT AUTO_INCREMENT PRIMARY KEY, agency_id INT NOT NULL, user_id INT NOT NULL, opening_float INT UNSIGNED NOT NULL DEFAULT 0,
 opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, status VARCHAR(12) NOT NULL DEFAULT 'Ouverte', open_flag TINYINT NULL DEFAULT 1,
 closed_at DATETIME NULL, expected_cash INT NULL, counted_cash INT NULL, difference INT NULL, difference_note VARCHAR(255) NULL,
 UNIQUE KEY uq_cash_open(user_id,open_flag), INDEX idx_cash_agency(agency_id,opened_at),
 CONSTRAINT fk_cash_agency FOREIGN KEY(agency_id) REFERENCES agencies(id), CONSTRAINT fk_cash_user FOREIGN KEY(user_id) REFERENCES users(id));

-- Ventes : client, session, remise, taxe, statut (une vente validée n'est jamais supprimée, seulement annulée selon la procédure)
ALTER TABLE sales ADD COLUMN customer_id INT NULL, ADD COLUMN cash_session_id INT NULL, ADD COLUMN subtotal INT UNSIGNED NOT NULL DEFAULT 0,
 ADD COLUMN discount INT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN tax_rate DECIMAL(5,2) NOT NULL DEFAULT 0, ADD COLUMN tax INT UNSIGNED NOT NULL DEFAULT 0,
 ADD COLUMN status VARCHAR(10) NOT NULL DEFAULT 'Validée', ADD COLUMN cancel_reason VARCHAR(255) NULL, ADD COLUMN cancelled_by INT NULL, ADD COLUMN cancelled_at DATETIME NULL,
 ADD CONSTRAINT fk_sales_customer FOREIGN KEY(customer_id) REFERENCES customers(id), ADD CONSTRAINT fk_sales_session FOREIGN KEY(cash_session_id) REFERENCES cash_sessions(id),
 ADD CONSTRAINT fk_sales_canceller FOREIGN KEY(cancelled_by) REFERENCES users(id);
UPDATE sales SET subtotal=total;

-- Encaissements : moteur unique pour les ventes comptoir et les dossiers (devis acceptés)
CREATE TABLE payments(id INT AUTO_INCREMENT PRIMARY KEY, receipt_no VARCHAR(20) NOT NULL, agency_id INT NOT NULL, cash_session_id INT NULL, user_id INT NOT NULL,
 sale_id INT NULL, quote_id INT NULL, method VARCHAR(30) NOT NULL, amount INT UNSIGNED NOT NULL, reference VARCHAR(60) NULL, idem_key CHAR(32) NULL,
 status VARCHAR(10) NOT NULL DEFAULT 'Validé', cancel_reason VARCHAR(255) NULL, cancelled_by INT NULL, cancelled_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, legacy_sale_id INT NULL,
 UNIQUE KEY uq_payments_receipt(receipt_no), UNIQUE KEY uq_payments_idem(idem_key), INDEX idx_payments_session(cash_session_id), INDEX idx_payments_created(agency_id,created_at),
 CONSTRAINT fk_pay_agency FOREIGN KEY(agency_id) REFERENCES agencies(id), CONSTRAINT fk_pay_session FOREIGN KEY(cash_session_id) REFERENCES cash_sessions(id),
 CONSTRAINT fk_pay_user FOREIGN KEY(user_id) REFERENCES users(id), CONSTRAINT fk_pay_sale FOREIGN KEY(sale_id) REFERENCES sales(id),
 CONSTRAINT fk_pay_quote FOREIGN KEY(quote_id) REFERENCES quotes(id), CONSTRAINT fk_pay_canceller FOREIGN KEY(cancelled_by) REFERENCES users(id));
-- Reprise : chaque vente comptoir devient vente + encaissement ; les paiements de dossiers (ventes « quote ») deviennent des encaissements.
-- Les numéros de reçu existants (RC-<id>) sont conservés.
INSERT INTO payments(receipt_no,agency_id,user_id,sale_id,quote_id,method,amount,status,created_at,legacy_sale_id)
 SELECT CONCAT('RC-',LPAD(id,6,'0')),agency_id,user_id,IF(channel='pos',id,NULL),IF(channel='quote',quote_id,NULL),method,total,'Validé',created_at,id FROM sales WHERE total>0;
DELETE FROM sales WHERE channel='quote';

-- Mouvements de caisse hors ventes : dépenses (sorties) et apports, soumis à approbation
CREATE TABLE cash_movements(id INT AUTO_INCREMENT PRIMARY KEY, cash_session_id INT NOT NULL, kind VARCHAR(10) NOT NULL, amount INT UNSIGNED NOT NULL, reason VARCHAR(255) NOT NULL,
 status VARCHAR(10) NOT NULL DEFAULT 'Demandée', user_id INT NOT NULL, decided_by INT NULL, decided_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_mov_status(status), CONSTRAINT fk_mov_session FOREIGN KEY(cash_session_id) REFERENCES cash_sessions(id),
 CONSTRAINT fk_mov_user FOREIGN KEY(user_id) REFERENCES users(id), CONSTRAINT fk_mov_decider FOREIGN KEY(decided_by) REFERENCES users(id));

-- Factures : une par vente ou par commande, numérotation unique ; le statut payé découle uniquement des encaissements
CREATE TABLE invoices(id INT AUTO_INCREMENT PRIMARY KEY, number VARCHAR(20) NOT NULL, agency_id INT NOT NULL, customer_id INT NULL, sale_id INT NULL, quote_id INT NULL,
 subtotal INT UNSIGNED NOT NULL, discount INT UNSIGNED NOT NULL DEFAULT 0, tax_rate DECIMAL(5,2) NOT NULL DEFAULT 0, tax INT UNSIGNED NOT NULL DEFAULT 0, total INT UNSIGNED NOT NULL,
 user_id INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_invoice_number(number), UNIQUE KEY uq_invoice_sale(sale_id), UNIQUE KEY uq_invoice_quote(quote_id),
 CONSTRAINT fk_inv_agency FOREIGN KEY(agency_id) REFERENCES agencies(id), CONSTRAINT fk_inv_customer FOREIGN KEY(customer_id) REFERENCES customers(id),
 CONSTRAINT fk_inv_sale FOREIGN KEY(sale_id) REFERENCES sales(id), CONSTRAINT fk_inv_quote FOREIGN KEY(quote_id) REFERENCES quotes(id), CONSTRAINT fk_inv_user FOREIGN KEY(user_id) REFERENCES users(id));

INSERT INTO permissions(code,label,module) VALUES
 ('cash.session','Ouvrir et clôturer sa caisse','pos'),('pos.discount','Accorder une remise en caisse (dans la limite)','pos'),
 ('pos.cancel','Annuler une vente ou un encaissement (procédure)','pos'),('cash.expense_request','Demander une sortie ou un apport de caisse','pos'),
 ('cash.expense_approve','Approuver les sorties et apports de caisse','pos'),('invoices.create','Établir des factures','pos');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='super_admin' AND p.code IN('cash.session','pos.discount','pos.cancel','cash.expense_request','cash.expense_approve','invoices.create');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='caissier' AND p.code IN('cash.session','cash.expense_request','invoices.create');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='finance' AND p.code IN('pos.cancel','cash.expense_approve','cash.supervise','payments.view','invoices.create')
 AND NOT EXISTS(SELECT 1 FROM role_permissions x WHERE x.role_id=r.id AND x.permission_id=p.id);
INSERT INTO settings(k,v) VALUES('payment.methods','Espèces,Mobile Money,Virement'),('pos.max_discount','10');
