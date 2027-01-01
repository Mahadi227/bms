-- Espace Agent commercial : taxes, prestations rattachées aux activités, soumission pour validation.
-- Prérequis : 005. Annulation : 006_agent_commercial_down.sql. Taux par défaut 0 % : aucun total existant ne change.
SET NAMES utf8mb4;
ALTER TABLE services ADD COLUMN activity_id INT NULL, ADD COLUMN taxable TINYINT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_services_activity FOREIGN KEY(activity_id) REFERENCES activities(id);
-- Taxe figée sur chaque devis et chaque version (le taux en vigueur au moment de l'offre)
ALTER TABLE quotes ADD COLUMN tax_rate DECIMAL(5,2) NOT NULL DEFAULT 0, ADD COLUMN tax INT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN submitted_at DATETIME NULL;
ALTER TABLE quote_versions ADD COLUMN tax_rate DECIMAL(5,2) NOT NULL DEFAULT 0, ADD COLUMN tax INT UNSIGNED NOT NULL DEFAULT 0;
INSERT INTO settings(k,v) VALUES('tax.rate','0'),('tax.label','TVA'),('quotes.validity_days','30');
