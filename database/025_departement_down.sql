-- 025 (retour) : retire l'espace « Responsable de département ».
-- Le rôle n'est supprimé que s'il n'est plus le rôle principal d'aucun compte (réaffecter ces comptes avant l'annulation).
DELETE ur FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE r.code='resp_departement';
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code='dept.supervise';
DELETE rp FROM role_permissions rp JOIN roles r ON r.id=rp.role_id WHERE r.code='resp_departement' AND NOT EXISTS(SELECT 1 FROM users u WHERE u.role_id=r.id);
DELETE FROM roles WHERE code='resp_departement' AND NOT EXISTS(SELECT 1 FROM users u WHERE u.role_id=roles.id);
DELETE FROM permissions WHERE code='dept.supervise';
