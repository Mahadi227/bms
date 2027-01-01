-- Annule 005_front_office.sql. PERTE DE DONNÉES : demandes, visites, interactions, versions de devis, paiements rattachés
-- (les ventes restent, seul leur lien au devis disparaît), champs CRM et numéros de devis. Sauvegardez avant.
-- Les devis au statut « Refusé » le restent. Échoue si un utilisateur a encore l'un des 3 rôles créés : réattribuez-le d'abord.
SET NAMES utf8mb4;
DELETE FROM settings WHERE k IN('module.crm','module.reception','quotes.approval_threshold','quotes.max_discount');
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code IN('crm.view','crm.create','crm.manage','requests.create','requests.view_all','requests.assign','requests.handle','tracking.view','quotes.view_all','quotes.discount','quotes.approve','commercial.dashboard','orders.deliver','reception.queue','reception.supervise','payments.view','payments.record');
DELETE FROM permissions WHERE code IN('crm.view','crm.create','crm.manage','requests.create','requests.view_all','requests.assign','requests.handle','tracking.view','quotes.view_all','quotes.discount','quotes.approve','commercial.dashboard','orders.deliver','reception.queue','reception.supervise','payments.view','payments.record');
DELETE rp FROM role_permissions rp JOIN roles r ON r.id=rp.role_id WHERE r.code IN('accueil','resp_accueil','agent_commercial');
DELETE FROM roles WHERE code IN('accueil','resp_accueil','agent_commercial');
ALTER TABLE sales DROP FOREIGN KEY fk_sales_quote;
ALTER TABLE sales DROP COLUMN quote_id;
DROP TABLE interactions;
DROP TABLE quote_versions;
ALTER TABLE quotes DROP FOREIGN KEY fk_quotes_request, DROP FOREIGN KEY fk_quotes_assigned, DROP FOREIGN KEY fk_quotes_approver;
ALTER TABLE quotes DROP INDEX uq_quotes_number, DROP COLUMN number, DROP COLUMN subtotal, DROP COLUMN discount, DROP COLUMN version, DROP COLUMN request_id, DROP COLUMN assigned_to,
 DROP COLUMN approved_by, DROP COLUMN approved_at, DROP COLUMN sent_at, DROP COLUMN decided_at, DROP COLUMN refusal_reason, DROP COLUMN delivered_to, DROP COLUMN delivered_at;
DROP TABLE visits;
DROP TABLE requests;
ALTER TABLE customers DROP FOREIGN KEY fk_customers_owner;
ALTER TABLE customers DROP INDEX idx_customers_phone, DROP INDEX idx_customers_name, DROP COLUMN kind, DROP COLUMN email, DROP COLUMN company, DROP COLUMN address,
 DROP COLUMN notes, DROP COLUMN owner_id, DROP COLUMN created_by, DROP COLUMN created_at, DROP COLUMN updated_at;
