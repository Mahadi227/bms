-- 014 – Identité centrale et unicité des numéros de téléphone (clients, utilisateurs, accueil).
-- Réversible : 014_personnes_telephones_down.sql. Aucune donnée existante n'est supprimée ni fusionnée : chaque fiche client
-- et chaque compte reçoit sa propre personne ; un numéro déjà pris par une fiche antérieure n'est pas attribué (conflit listé
-- dans « Doublons de téléphones », résolution manuelle). customers.phone et visits.phone sont conservés tels quels.
SET NAMES utf8mb4;
CREATE TABLE persons(id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(120) NOT NULL, first_name VARCHAR(60) NULL, last_name VARCHAR(60) NULL,
 email VARCHAR(160) NULL, status VARCHAR(10) NOT NULL DEFAULT 'active', created_by INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, src_customer INT NULL, src_user INT NULL,
 INDEX idx_persons_name(full_name), CONSTRAINT fk_persons_creator FOREIGN KEY(created_by) REFERENCES users(id));
-- Numéros normalisés (E.164) : l'unicité globale, principaux et secondaires confondus, est garantie par la base.
CREATE TABLE person_phones(id INT AUTO_INCREMENT PRIMARY KEY, person_id INT NOT NULL, normalized VARCHAR(16) NOT NULL, raw VARCHAR(30) NULL,
 is_primary TINYINT NOT NULL DEFAULT 0, label VARCHAR(12) NOT NULL DEFAULT 'mobile', created_by INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_phone_normalized(normalized), INDEX idx_phone_person(person_id,is_primary),
 CONSTRAINT fk_phone_person FOREIGN KEY(person_id) REFERENCES persons(id), CONSTRAINT fk_phone_creator FOREIGN KEY(created_by) REFERENCES users(id));
CREATE TABLE person_phone_history(id INT AUTO_INCREMENT PRIMARY KEY, person_id INT NOT NULL, old_normalized VARCHAR(16) NULL, new_normalized VARCHAR(16) NULL,
 action VARCHAR(12) NOT NULL, user_id INT NULL, reason VARCHAR(255) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_phist_person(person_id,id), CONSTRAINT fk_phist_person FOREIGN KEY(person_id) REFERENCES persons(id), CONSTRAINT fk_phist_user FOREIGN KEY(user_id) REFERENCES users(id));
-- Profils : une même personne peut être utilisateur et cliente (une fiche client par agence au plus).
ALTER TABLE customers ADD COLUMN person_id INT NULL AFTER agency_id, ADD UNIQUE KEY uq_customer_person_agency(person_id,agency_id),
 ADD CONSTRAINT fk_customers_person FOREIGN KEY(person_id) REFERENCES persons(id);
ALTER TABLE users ADD COLUMN person_id INT NULL AFTER department_id, ADD UNIQUE KEY uq_user_person(person_id),
 ADD CONSTRAINT fk_users_person FOREIGN KEY(person_id) REFERENCES persons(id);
-- Reprise : une personne par fiche client et par compte existants (aucune fusion automatique).
INSERT INTO persons(full_name,email,created_by,created_at,src_customer) SELECT name,email,created_by,created_at,id FROM customers ORDER BY id;
UPDATE customers c JOIN persons p ON p.src_customer=c.id SET c.person_id=p.id;
INSERT INTO persons(full_name,email,src_user) SELECT name,email,id FROM users ORDER BY id;
UPDATE users u JOIN persons p ON p.src_user=u.id SET u.person_id=p.id;
-- Normalisation identique à phone_normalize() (app/phones.php) : +… ou 00… international, 8 chiffres = Niger (+227).
CREATE TABLE _phone_migration(customer_id INT PRIMARY KEY, person_id INT NOT NULL, raw VARCHAR(30) NOT NULL, normalized VARCHAR(16) NULL, INDEX(normalized));
INSERT INTO _phone_migration(customer_id,person_id,raw,normalized)
 SELECT id,person_id,phone,CASE WHEN d REGEXP '^[1-9][0-9]{7,14}$' AND (d NOT LIKE '227%' OR d REGEXP '^227[2-9][0-9]{7}$') THEN CONCAT('+',d) END
 FROM (SELECT id,person_id,phone,CASE WHEN LEFT(TRIM(phone),1)='+' THEN g WHEN g LIKE '00%' THEN SUBSTRING(g,3) WHEN LENGTH(g)=8 THEN CONCAT('227',g)
   WHEN LENGTH(g)=11 AND g LIKE '227%' THEN g END d FROM (SELECT id,person_id,phone,IF(REGEXP_REPLACE(TRIM(phone),'^(t[ée]l|phone)\\.?\\s*:?\\s*','') REGEXP '[[:alpha:]]|[/;,|]','',REGEXP_REPLACE(phone,'[^0-9]','')) g
   FROM customers WHERE phone IS NOT NULL AND TRIM(phone)<>'') x) y;
-- Le numéro va à la fiche la plus ancienne ; les suivantes restent sans numéro central (conflit à résoudre, rien n'est effacé).
INSERT INTO person_phones(person_id,normalized,raw,is_primary,label)
 SELECT m.person_id,m.normalized,m.raw,1,'mobile' FROM _phone_migration m
 JOIN (SELECT normalized,MIN(customer_id) first_id FROM _phone_migration WHERE normalized IS NOT NULL GROUP BY normalized) f ON f.first_id=m.customer_id;
INSERT INTO person_phone_history(person_id,old_normalized,new_normalized,action,reason) SELECT person_id,NULL,normalized,'ajout','Reprise des données (migration 014)' FROM person_phones;
DROP TABLE _phone_migration;
ALTER TABLE persons DROP COLUMN src_customer, DROP COLUMN src_user;
-- Recherche automatique : limite anti-énumération (recherches par minute et par utilisateur)
INSERT IGNORE INTO settings(k,v) VALUES('persons.lookup_per_minute','30');
