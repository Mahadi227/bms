-- 021 – Espace Responsable financier : supervision (lecture), exports, motifs de dépenses, remboursements (désactivés par défaut).
-- Aucune table de transactions n'est dupliquée : recettes, encaissements, dépenses et soldes sont lus dans sales, quotes, payments, cash_movements.
-- Seule table ajoutée : refunds (pièce RB distincte, jamais de modification d'un encaissement validé).

CREATE TABLE refunds(id INT AUTO_INCREMENT PRIMARY KEY, number VARCHAR(20) NULL, agency_id INT NOT NULL, payment_id INT NOT NULL, amount INT UNSIGNED NOT NULL,
 reason VARCHAR(255) NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'Demandé', requested_by INT NOT NULL, requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 decided_by INT NULL, decided_at DATETIME NULL, decision_note VARCHAR(255) NULL,
 method VARCHAR(30) NULL, reference VARCHAR(60) NULL, cash_session_id INT NULL, disbursed_by INT NULL, disbursed_at DATETIME NULL,
 UNIQUE KEY uq_refund_number(number), INDEX idx_refund_status(status), INDEX idx_refund_payment(payment_id),
 CONSTRAINT fk_rf_agency FOREIGN KEY(agency_id) REFERENCES agencies(id), CONSTRAINT fk_rf_payment FOREIGN KEY(payment_id) REFERENCES payments(id),
 CONSTRAINT fk_rf_requester FOREIGN KEY(requested_by) REFERENCES users(id), CONSTRAINT fk_rf_decider FOREIGN KEY(decided_by) REFERENCES users(id),
 CONSTRAINT fk_rf_session FOREIGN KEY(cash_session_id) REFERENCES cash_sessions(id), CONSTRAINT fk_rf_disburser FOREIGN KEY(disbursed_by) REFERENCES users(id));

INSERT INTO permissions(code,label,module) VALUES
 ('finance.view','Consulter l’espace financier (recettes, encaissements, dépenses, créances, caisses)','pos'),
 ('finance.export','Exporter les rapports financiers (PDF, Excel)','pos'),
 ('finance.settings','Gérer les motifs de dépenses et les paramètres financiers','pos'),
 ('refund.request','Demander un remboursement','pos'),
 ('refund.approve','Valider un remboursement','pos'),
 ('refund.disburse','Effectuer un remboursement (caisse ouverte) – permission spécifique','pos');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT DISTINCT rp.role_id,n.id FROM role_permissions rp JOIN permissions o ON o.id=rp.permission_id JOIN permissions n ON
  (n.code IN('finance.view','finance.export') AND o.code='cash.supervise')
  OR (n.code='finance.settings' AND o.code='cash.expense_approve')
  OR (n.code='refund.request' AND o.code='pos.cancel')
  OR (n.code='refund.approve' AND o.code='cash.expense_approve');
-- refund.disburse n'est accordée à aucun rôle : un administrateur l'attribue explicitement (Rôles et permissions).
