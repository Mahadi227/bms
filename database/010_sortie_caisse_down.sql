-- Annule 010 (sans perte de mouvement : les sorties décaissées redeviennent « Approuvée », statut compté avant 010)
UPDATE cash_movements SET status='Approuvée' WHERE status='Décaissée';
ALTER TABLE cash_movements DROP FOREIGN KEY fk_mov_dept, DROP FOREIGN KEY fk_mov_disburser;
ALTER TABLE cash_movements DROP INDEX uq_mov_number, DROP INDEX fk_mov_dept, DROP INDEX fk_mov_disburser,
 DROP COLUMN number, DROP COLUMN category, DROP COLUMN beneficiary, DROP COLUMN department_id, DROP COLUMN proof, DROP COLUMN disbursed_by, DROP COLUMN disbursed_at;
DELETE FROM settings WHERE k='expense.categories';
