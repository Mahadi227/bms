-- 012 – Formulaires officiels BMS (modèles papier fournis) : bon de production / fiche de transmission de travaux, bon de sortie, sortie de caisse
-- Réversible : 012_formulaires_down.sql. Aucune donnée existante n'est modifiée (les sorties de caisse existantes reçoivent une ligne n°1 reprenant leur motif).
SET NAMES utf8mb4;
-- Bon de production : rubriques du modèle papier (2 tâches à exécuter, 3 travaux, 4 dimensions / nombre à produire, 5 résultat)
ALTER TABLE productions
 ADD COLUMN tasks VARCHAR(500) NULL AFTER instructions,
 ADD COLUMN work_types VARCHAR(255) NULL AFTER tasks,
 ADD COLUMN width DECIMAL(10,2) NULL AFTER work_types, ADD COLUMN width_unit VARCHAR(2) NULL AFTER width,
 ADD COLUMN height DECIMAL(10,2) NULL AFTER width_unit, ADD COLUMN height_unit VARCHAR(2) NULL AFTER height,
 ADD COLUMN other_dims VARCHAR(255) NULL AFTER height_unit, ADD COLUMN qty_to_produce INT UNSIGNED NULL AFTER other_dims,
 ADD COLUMN result VARCHAR(500) NULL AFTER qty_to_produce;
-- Bon de sortie : sortie directe possible (hors production), « Doit » = bénéficiaire
ALTER TABLE stock_exits MODIFY request_id INT NULL, MODIFY production_id INT NULL, ADD COLUMN beneficiary VARCHAR(120) NULL AFTER number;
-- Sortie de caisse : lignes numérotées (N° d'ordre, nature de l'opération, montant) ; le montant du mouvement reste le total
CREATE TABLE cash_movement_lines(id INT AUTO_INCREMENT PRIMARY KEY, movement_id INT NOT NULL, position TINYINT UNSIGNED NOT NULL, label VARCHAR(255) NOT NULL, amount INT UNSIGNED NOT NULL,
 UNIQUE KEY uq_cml(movement_id,position), CONSTRAINT fk_cml_movement FOREIGN KEY(movement_id) REFERENCES cash_movements(id));
INSERT INTO cash_movement_lines(movement_id,position,label,amount) SELECT id,1,reason,amount FROM cash_movements;
-- En-tête et pied des documents (repris des modèles papier ; modifiables dans Paramètres)
INSERT IGNORE INTO settings(k,v) VALUES('company.legal_name','AGENCE BMS SAS'),('company.tagline','Communication - Imprimerie - Commerce Général IM-EX'),
 ('company.slogan','Solution rapide et concrète'),('company.email','busymultiservice@yahoo.fr'),('company.rccm','NE-NIM-01-2023-B16'),('company.nif','99523/R'),
 ('production.work_types','Panneau,Lettrage,Affichage / décoration,Conception,Impression,Broderie,Création,Maquette,Gravure,Charte graphique,Découpe,Autre');
