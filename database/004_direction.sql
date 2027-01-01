-- Espace Directeur général. Prérequis : 003_super_admin.sql. Annulation : 004_direction_down.sql
SET NAMES utf8mb4;
INSERT INTO permissions(code,label,module) VALUES
 ('direction.dashboard','Tableau de bord de direction','core'),
 ('scope.all','Vue consolidée de toutes les agences','core'),
 ('reports.view','Consulter les rapports','core'),
 ('reports.export','Exporter les rapports (PDF, Excel)','core'),
 ('customers.view','Consulter les dossiers clients','core'),
 ('cash.supervise','Superviser les caisses (lecture seule)','pos');
-- Lecture seule pour le directeur : aucune permission de modification, validation ou remboursement n'est ajoutée ici
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code IN('super_admin','directeur') AND p.code IN('direction.dashboard','scope.all','reports.view','reports.export','customers.view','cash.supervise');
CREATE INDEX idx_sales_created ON sales(created_at);
CREATE INDEX idx_quotes_status ON quotes(status,created_at);
