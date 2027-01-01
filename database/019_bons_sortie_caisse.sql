-- 019 – Bon de sortie de caisse : demande de décaissement sans caisse ouverte, montants demandé / autorisé / décaissé, mode de paiement, clôture
-- (intégration des quatre bons, étape 4, docs/audit-bons.md). Pas de nouvelle table : cash_movements (moteur de caisse 007/010) est enrichi.
-- Workflow : Brouillon → Demandée (en attente de validation) → Approuvée (validée et autorisée au paiement, une seule approbation – décision 3) ou Refusée
--            → Décaissée (BSC, rattachée à la session du caissier qui paie) → Clôturée. Une sortie clôturée reste comptée comme décaissée.
-- Les sorties existantes gardent leur statut ; leur agence est reprise de la session, leurs montants autorisé / décaissé du montant.
-- Réversible : 019_bons_sortie_caisse_down.sql.
SET NAMES utf8mb4;
ALTER TABLE cash_movements MODIFY cash_session_id INT NULL;
ALTER TABLE cash_movements
 ADD COLUMN agency_id INT NULL AFTER cash_session_id,
 ADD COLUMN amount_authorized INT UNSIGNED NULL AFTER amount,
 ADD COLUMN amount_disbursed INT UNSIGNED NULL AFTER amount_authorized,
 ADD COLUMN payment_method VARCHAR(20) NULL AFTER amount_disbursed,
 ADD COLUMN beneficiary_category VARCHAR(12) NULL AFTER beneficiary,
 ADD COLUMN decision_note VARCHAR(255) NULL AFTER decided_at,
 ADD COLUMN closed_by INT NULL AFTER disbursed_at,
 ADD COLUMN closed_at DATETIME NULL AFTER closed_by,
 ADD INDEX idx_mov_agency(agency_id,status),
 ADD CONSTRAINT fk_mov_agency FOREIGN KEY(agency_id) REFERENCES agencies(id),
 ADD CONSTRAINT fk_mov_closer FOREIGN KEY(closed_by) REFERENCES users(id);
UPDATE cash_movements m JOIN cash_sessions s ON s.id=m.cash_session_id SET m.agency_id=s.agency_id;
ALTER TABLE cash_movements MODIFY agency_id INT NOT NULL;
UPDATE cash_movements SET amount_authorized=amount WHERE status IN('Approuvée','Décaissée');
UPDATE cash_movements SET amount_disbursed=amount,payment_method='Espèces' WHERE kind='depense' AND status='Décaissée';

INSERT INTO permissions(code,label,module) VALUES
 ('cash_exit.view','Consulter les demandes et bons de sortie de caisse','pos'),
 ('cash_exit.create','Initier une demande de décaissement (sans caisse ouverte)','pos'),
 ('cash_exit.validate','Valider et autoriser le paiement des sorties de caisse','pos'),
 ('cash_exit.disburse','Effectuer le décaissement (caisse ouverte)','pos'),
 ('cash_exit.print','Imprimer les bons de sortie de caisse','pos');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT DISTINCT rp.role_id,n.id FROM role_permissions rp JOIN permissions o ON o.id=rp.permission_id JOIN permissions n ON
  (n.code='cash_exit.view' AND o.code IN('cash.supervise','cash.expense_approve'))
  OR (n.code='cash_exit.create' AND o.code IN('cash.expense_request','reception.queue'))
  OR (n.code='cash_exit.validate' AND o.code='cash.expense_approve')
  OR (n.code='cash_exit.disburse' AND o.code='cash.session')
  OR (n.code='cash_exit.print' AND o.code IN('cash.session','cash.expense_approve','cash.supervise'));
