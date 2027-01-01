-- Annulation de 015 : retire les rubriques de fiche des demandes (les demandes elles-mêmes sont conservées).
-- À n'utiliser qu'après sauvegarde, pour un retour arrière volontaire.
ALTER TABLE requests DROP COLUMN tasks, DROP COLUMN work_types, DROP COLUMN width, DROP COLUMN width_unit, DROP COLUMN height,
  DROP COLUMN height_unit, DROP COLUMN other_dims, DROP COLUMN qty_to_produce, DROP COLUMN due_date;
