-- 024 (retour) : supprime les rôles additionnels. Chaque utilisateur garde son rôle principal (users.role_id) et ses droits redeviennent ceux de ce seul rôle.
DROP TABLE IF EXISTS user_roles;
