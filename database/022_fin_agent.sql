-- 022 – Espace Agent financier : justificatifs des sorties de caisse (table attachments existante, aucune table ajoutée),
-- informations de paiement (moyen prévu, coordonnées du bénéficiaire, référence de transaction hors espèces), rôle Agent financier.
-- Prérequis : 019 (bons de sortie de caisse), 021 (espace financier). Annulation : 022_fin_agent_down.sql
ALTER TABLE attachments MODIFY quote_id INT NULL;
ALTER TABLE attachments ADD COLUMN movement_id INT NULL AFTER production_id,
 ADD CONSTRAINT fk_att_movement FOREIGN KEY(movement_id) REFERENCES cash_movements(id);
ALTER TABLE cash_movements ADD COLUMN planned_method VARCHAR(20) NULL AFTER payment_method,
 ADD COLUMN payee_account VARCHAR(80) NULL AFTER planned_method,
 ADD COLUMN payment_reference VARCHAR(60) NULL AFTER payee_account;

INSERT INTO roles(code,name) VALUES('agent_financier','Agent financier');
INSERT INTO permissions(code,label,module) VALUES
 ('fin_agent.space','Espace agent financier : opérations autorisées, demandes, justificatifs, historique personnel','pos'),
 ('cash_exit.attach','Ajouter des justificatifs aux sorties de caisse (jamais de suppression)','pos');
-- Justificatifs : à ceux qui demandent ou valident des sorties de caisse.
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT DISTINCT rp.role_id,n.id FROM role_permissions rp JOIN permissions o ON o.id=rp.permission_id JOIN permissions n ON n.code='cash_exit.attach'
 WHERE o.code IN('cash_exit.create','cash_exit.validate');
-- Agent financier : enregistre (demande), justifie, consulte et imprime. Ni validation, ni décaissement, ni remboursement, ni paramètres.
INSERT INTO role_permissions(role_id,permission_id) SELECT r.id,p.id FROM roles r JOIN permissions p
 WHERE r.code='agent_financier' AND p.code IN('fin_agent.space','cash_exit.attach','cash_exit.create','cash_exit.view','cash_exit.print','payments.view');
