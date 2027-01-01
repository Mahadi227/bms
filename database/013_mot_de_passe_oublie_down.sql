-- Annulation de 013 : supprime les demandes et liens de réinitialisation (aucune autre donnée touchée).
DROP TABLE IF EXISTS password_resets;
DELETE FROM settings WHERE k IN('security.reset_minutes','mail.enabled','mail.from');
