-- Annule 008_production.sql. Sauvegardez avant : bons de production, historique, stocks, bons de sortie, pièces jointes (références) et notifications sont supprimés.
-- Les fichiers déposés dans storage/ ne sont pas effacés.
SET NAMES utf8mb4;
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code IN('production.view','production.manage','production.work','production.quality','production.validate','stock.view','stock.request','stock.issue','stock.manage');
DELETE FROM permissions WHERE code IN('production.view','production.manage','production.work','production.quality','production.validate','stock.view','stock.request','stock.issue','stock.manage');
DELETE FROM settings WHERE k IN('module.production','production.steps');
DROP TABLE notifications;
DROP TABLE attachments;
DROP TABLE stock_movements;
DROP TABLE stock_exits;
DROP TABLE material_request_items;
DROP TABLE material_requests;
DROP TABLE materials;
DROP TABLE production_events;
DROP TABLE production_steps;
DROP TABLE productions;
