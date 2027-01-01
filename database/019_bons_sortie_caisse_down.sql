-- Annulation de 019 (après sauvegarde, retour arrière volontaire) : les demandes sans caisse jamais décaissées sont supprimées,
-- les sorties clôturées redeviennent « Décaissée » ; les décaissements gardent leur montant (montant décaissé reporté dans amount).
SET NAMES utf8mb4;
DELETE l FROM cash_movement_lines l JOIN cash_movements m ON m.id=l.movement_id WHERE m.cash_session_id IS NULL;
DELETE FROM cash_movements WHERE cash_session_id IS NULL;
UPDATE cash_movements SET status='Décaissée' WHERE status='Clôturée';
UPDATE cash_movements SET amount=amount_disbursed WHERE amount_disbursed IS NOT NULL;
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code LIKE 'cash\_exit.%';
DELETE FROM permissions WHERE code LIKE 'cash\_exit.%';
ALTER TABLE cash_movements DROP FOREIGN KEY fk_mov_agency, DROP FOREIGN KEY fk_mov_closer;
ALTER TABLE cash_movements DROP INDEX idx_mov_agency;
ALTER TABLE cash_movements DROP COLUMN agency_id, DROP COLUMN amount_authorized, DROP COLUMN amount_disbursed, DROP COLUMN payment_method,
 DROP COLUMN beneficiary_category, DROP COLUMN decision_note, DROP COLUMN closed_by, DROP COLUMN closed_at;
ALTER TABLE cash_movements MODIFY cash_session_id INT NOT NULL;
