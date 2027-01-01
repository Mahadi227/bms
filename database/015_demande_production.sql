-- 015 : bon de production saisi à l'accueil (modèle papier BMS).
-- La demande (table requests, existante) porte la fiche de transmission de travaux telle que saisie avec le client ;
-- le responsable de production la reprend lors de la création du bon (table productions). Aucune nouvelle table.
-- « Informations et détails à respecter » = requests.details (existant). Annulation : 015_demande_production_down.sql.
ALTER TABLE requests
  ADD COLUMN tasks VARCHAR(500) NULL AFTER details,
  ADD COLUMN work_types VARCHAR(255) NULL AFTER tasks,
  ADD COLUMN width DECIMAL(10,2) NULL AFTER work_types,
  ADD COLUMN width_unit VARCHAR(2) NULL AFTER width,
  ADD COLUMN height DECIMAL(10,2) NULL AFTER width_unit,
  ADD COLUMN height_unit VARCHAR(2) NULL AFTER height,
  ADD COLUMN other_dims VARCHAR(255) NULL AFTER height_unit,
  ADD COLUMN qty_to_produce INT UNSIGNED NULL AFTER other_dims,
  ADD COLUMN due_date DATE NULL AFTER qty_to_produce;
