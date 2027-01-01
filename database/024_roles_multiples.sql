-- 024 – Plusieurs rôles par utilisateur. users.role_id reste le rôle principal (accueil, affichage, super administrateur) ;
-- user_roles ne contient que les rôles ADDITIONNELS. Droits effectifs = union des permissions du rôle principal et des rôles additionnels.
-- Aucune donnée existante n'est modifiée. Le rôle Super Administrateur ne peut pas être additionnel (contrôlé par l'application).
-- Prérequis : schéma de base. Annulation : 024_roles_multiples_down.sql
CREATE TABLE user_roles(
 user_id INT NOT NULL,
 role_id INT NOT NULL,
 granted_by INT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,role_id),
 INDEX idx_user_roles_role(role_id),
 CONSTRAINT fk_user_roles_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_user_roles_role FOREIGN KEY(role_id) REFERENCES roles(id),
 CONSTRAINT fk_user_roles_by FOREIGN KEY(granted_by) REFERENCES users(id) ON DELETE SET NULL
);
