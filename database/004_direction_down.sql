-- Annule 004_direction.sql. Les devis passés au statut « Refusé » le restent (donnée métier conservée).
SET NAMES utf8mb4;
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code IN('direction.dashboard','scope.all','reports.view','reports.export','customers.view','cash.supervise');
DELETE FROM permissions WHERE code IN('direction.dashboard','scope.all','reports.view','reports.export','customers.view','cash.supervise');
DROP INDEX idx_sales_created ON sales;
DROP INDEX idx_quotes_status ON quotes;
