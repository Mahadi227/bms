-- Annule 006_agent_commercial.sql. PERTE : taux et montants de taxe des devis (les totaux enregistrés, taxe incluse, restent inchangés),
-- rattachement des prestations aux activités, dates de soumission.
SET NAMES utf8mb4;
DELETE FROM settings WHERE k IN('tax.rate','tax.label','quotes.validity_days');
ALTER TABLE quote_versions DROP COLUMN tax_rate, DROP COLUMN tax;
ALTER TABLE quotes DROP COLUMN tax_rate, DROP COLUMN tax, DROP COLUMN submitted_at;
ALTER TABLE services DROP FOREIGN KEY fk_services_activity;
ALTER TABLE services DROP COLUMN activity_id, DROP COLUMN taxable;
