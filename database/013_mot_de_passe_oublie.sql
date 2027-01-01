-- 013 – Mot de passe oublié : demandes de réinitialisation et liens à usage unique.
-- Réversible : 013_mot_de_passe_oublie_down.sql. Aucune donnée existante n'est modifiée.
SET NAMES utf8mb4;
-- Une ligne sans jeton = demande en attente (traitée par un administrateur) ; une ligne avec jeton = lien de réinitialisation.
-- Seule l'empreinte SHA-256 du jeton est stockée : le lien n'est jamais relisible en base.
CREATE TABLE password_resets(id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, token_hash CHAR(64) NULL, requested_ip VARCHAR(45) NULL,
 created_by INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, expires_at DATETIME NULL, used_at DATETIME NULL, handled_at DATETIME NULL,
 UNIQUE KEY uq_reset_token(token_hash), INDEX idx_reset_user(user_id,used_at),
 CONSTRAINT fk_reset_user FOREIGN KEY(user_id) REFERENCES users(id), CONSTRAINT fk_reset_creator FOREIGN KEY(created_by) REFERENCES users(id));
-- Durée de validité du lien (minutes) et envoi par e-mail (désactivé tant qu'aucun serveur d'envoi n'est configuré)
INSERT IGNORE INTO settings(k,v) VALUES('security.reset_minutes','30'),('mail.enabled','0'),('mail.from','');
