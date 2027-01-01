-- Annule 007_caisse.sql. Sauvegardez avant.
-- Les encaissements de dossiers redeviennent des lignes de ventes « quote » (numéro d'origine si repris, sinon nouveau numéro).
-- PERTE : sessions de caisse, mouvements, factures, annulations, encaissements partiels de ventes comptoir (la vente garde son total),
-- client et remise des ventes. Les ventes et encaissements annulés redeviennent indiscernables : NE PAS annuler en production après usage réel.
SET NAMES utf8mb4;
INSERT INTO sales(id,agency_id,user_id,channel,method,total,created_at,quote_id)
 SELECT legacy_sale_id,agency_id,user_id,'quote',LEFT(method,20),amount,created_at,quote_id FROM payments WHERE quote_id IS NOT NULL AND legacy_sale_id IS NOT NULL AND status='Validé';
INSERT INTO sales(agency_id,user_id,channel,method,total,created_at,quote_id)
 SELECT agency_id,user_id,'quote',LEFT(method,20),amount,created_at,quote_id FROM payments WHERE quote_id IS NOT NULL AND legacy_sale_id IS NULL AND status='Validé';
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code IN('cash.session','pos.discount','pos.cancel','cash.expense_request','cash.expense_approve','invoices.create');
DELETE FROM permissions WHERE code IN('cash.session','pos.discount','pos.cancel','cash.expense_request','cash.expense_approve','invoices.create');
DELETE FROM settings WHERE k IN('payment.methods','pos.max_discount');
DROP TABLE invoices;
DROP TABLE cash_movements;
DROP TABLE payments;
ALTER TABLE sales DROP FOREIGN KEY fk_sales_customer, DROP FOREIGN KEY fk_sales_session, DROP FOREIGN KEY fk_sales_canceller;
ALTER TABLE sales DROP COLUMN customer_id, DROP COLUMN cash_session_id, DROP COLUMN subtotal, DROP COLUMN discount, DROP COLUMN tax_rate, DROP COLUMN tax,
 DROP COLUMN status, DROP COLUMN cancel_reason, DROP COLUMN cancelled_by, DROP COLUMN cancelled_at;
DROP TABLE cash_sessions;
