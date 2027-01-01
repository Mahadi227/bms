-- 025 – Espace « Responsable de département » : supervision limitée au département de l'utilisateur (users.department_id).
-- Une permission (dept.supervise) et un rôle qui la porte. Aucune table, aucune donnée existante modifiée.
-- Le périmètre est calculé par l'application : département de l'utilisateur ET son agence ; jamais de finances.
-- Prérequis : 003 (départements, libellés de permissions), 008/009 (production), 017 (demandes de sortie). Annulation : 025_departement_down.sql
INSERT IGNORE INTO permissions(code,label,module) VALUES
 ('dept.supervise','Superviser son département : équipe, tâches, incidents, validations et rapports (sans finances)','dept');
INSERT IGNORE INTO roles(code,name) VALUES('resp_departement','Responsable de département');   -- rôle conservé par l'annulation s'il était encore attribué
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code='dept.supervise' WHERE r.code='resp_departement';
-- Les comptes qui gèrent les rôles (super administrateur) reçoivent aussi l'espace, d'après leur habilitation, sans rôle codé en dur
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT DISTINCT rp.role_id,n.id FROM role_permissions rp JOIN permissions o ON o.id=rp.permission_id AND o.code='roles.manage' JOIN permissions n ON n.code='dept.supervise';
