-- 027 – Reçus et encaissements centralisés : un reçu BMS-REC-AAAA-NNNNNN par opération d'encaissement, qui regroupe une ou plusieurs
-- lignes de paiement (une par moyen : espèces, Mobile Money, virement…). Chaque ligne reste un enregistrement « payments » (numéro RC,
-- clé d'idempotence, caisse, annulation et remboursement inchangés) : soldes, caisse attendue, créances et rapports continuent de lire payments.
-- Le reçu fige les données d'origine (total du document, déjà payé, montant reçu, monnaie rendue) pour être réimprimé à l'identique.
-- doc_sequences : numérotation atomique (une ligne verrouillée par préfixe et par année), jamais par comptage de lignes, sans réutilisation.
-- receipt_shares : liens de consultation d'un reçu (WhatsApp), jeton aléatoire dont seul le hash est conservé, durée de validité, révocation.
-- Décisions du propriétaire (docs/recus-audit.md) : l'Accueil encaisse sous plafond (payments.collect_limited, caisse personnelle),
-- remboursements versés par les tenants de caisse (refund.disburse ; l'activation reste le réglage audité Finance > Paramètres).
-- Aucune donnée existante modifiée ; les reçus RC déjà émis ne sont pas rattachés. Prérequis : 007, 021. Annulation : 027_recus_down.sql
CREATE TABLE doc_sequences(
  prefix VARCHAR(16) NOT NULL,
  year SMALLINT UNSIGNED NOT NULL,
  last INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY(prefix,year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE receipts(
  id INT NOT NULL AUTO_INCREMENT,
  number VARCHAR(20) NOT NULL,
  agency_id INT NOT NULL,
  cash_session_id INT NULL,
  user_id INT NOT NULL,
  sale_id INT NULL,
  quote_id INT NULL,
  customer_id INT NULL,
  doc_total INT UNSIGNED NOT NULL,
  paid_before INT UNSIGNED NOT NULL DEFAULT 0,
  amount INT UNSIGNED NOT NULL,
  tendered INT UNSIGNED NULL,
  change_given INT UNSIGNED NOT NULL DEFAULT 0,
  note VARCHAR(255) NULL,
  idem_key CHAR(32) NULL,
  print_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(id),
  UNIQUE KEY uq_receipts_number(number),
  UNIQUE KEY uq_receipts_idem(idem_key),
  KEY idx_receipts_created(agency_id,created_at),
  KEY idx_receipts_session(cash_session_id),
  KEY fk_rec_user(user_id), KEY fk_rec_sale(sale_id), KEY fk_rec_quote(quote_id), KEY fk_rec_customer(customer_id),
  CONSTRAINT fk_rec_agency FOREIGN KEY(agency_id) REFERENCES agencies(id),
  CONSTRAINT fk_rec_session FOREIGN KEY(cash_session_id) REFERENCES cash_sessions(id),
  CONSTRAINT fk_rec_user FOREIGN KEY(user_id) REFERENCES users(id),
  CONSTRAINT fk_rec_sale FOREIGN KEY(sale_id) REFERENCES sales(id),
  CONSTRAINT fk_rec_quote FOREIGN KEY(quote_id) REFERENCES quotes(id),
  CONSTRAINT fk_rec_customer FOREIGN KEY(customer_id) REFERENCES customers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE payments ADD COLUMN receipt_id INT NULL AFTER id, ADD KEY idx_pay_receipt(receipt_id),
 ADD CONSTRAINT fk_pay_receipt FOREIGN KEY(receipt_id) REFERENCES receipts(id);

CREATE TABLE receipt_shares(
  id INT NOT NULL AUTO_INCREMENT,
  receipt_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  channel VARCHAR(20) NOT NULL DEFAULT 'whatsapp',
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  revoked_by INT NULL,
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  last_view_at DATETIME NULL,
  PRIMARY KEY(id),
  UNIQUE KEY uq_rshare_token(token_hash),
  KEY fk_rshare_receipt(receipt_id), KEY fk_rshare_creator(created_by), KEY fk_rshare_revoker(revoked_by),
  CONSTRAINT fk_rshare_receipt FOREIGN KEY(receipt_id) REFERENCES receipts(id),
  CONSTRAINT fk_rshare_creator FOREIGN KEY(created_by) REFERENCES users(id),
  CONSTRAINT fk_rshare_revoker FOREIGN KEY(revoked_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO permissions(code,label,module) VALUES
 ('payments.collect_limited','Encaisser sous plafond (Accueil) : avec sa propre caisse, cumul du dossier limité au plafond des Paramètres','pos'),
 ('receipts.share','Partager un reçu (lien de consultation sécurisé, WhatsApp)','pos');
-- Accueil & Réception : encaissement plafonné (décision du propriétaire) ; modifiable dans Rôles
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code='payments.collect_limited' WHERE r.code IN('accueil','resp_accueil');
-- Partage : rôles qui encaissent
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT DISTINCT rp.role_id,n.id FROM role_permissions rp JOIN permissions o ON o.id=rp.permission_id AND o.code IN('payments.record','payments.collect_limited') JOIN permissions n ON n.code='receipts.share';
-- Remboursements : versés par les rôles qui tiennent une caisse
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT DISTINCT rp.role_id,n.id FROM role_permissions rp JOIN permissions o ON o.id=rp.permission_id AND o.code='cash.session' JOIN permissions n ON n.code='refund.disburse';
