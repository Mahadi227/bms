-- Annulation de 014 : retire l'identité centrale. customers.phone et visits.phone n'ont jamais été vidés : les données d'origine restent.
ALTER TABLE users DROP FOREIGN KEY fk_users_person, DROP INDEX uq_user_person, DROP COLUMN person_id;
ALTER TABLE customers DROP FOREIGN KEY fk_customers_person, DROP INDEX uq_customer_person_agency, DROP COLUMN person_id;
DROP TABLE IF EXISTS person_phone_history;
DROP TABLE IF EXISTS person_phones;
DROP TABLE IF EXISTS persons;
DELETE FROM settings WHERE k='persons.lookup_per_minute';
