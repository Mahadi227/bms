-- Annulation de 018 (après sauvegarde, retour arrière volontaire) : les bons de livraison sont supprimés ;
-- les remises restent tracées sur les commandes (quotes.delivered_to / delivered_at) et dans le journal.
SET NAMES utf8mb4;
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code IN('delivery.view','delivery.create','delivery.validate','delivery.confirm');
DELETE FROM permissions WHERE code IN('delivery.view','delivery.create','delivery.validate','delivery.confirm');
DROP TABLE delivery_items;
DROP TABLE deliveries;
