-- 026 – Complément de sortie de caisse : après décaissement, un prix qui a changé (hausse) ou une somme à ajouter fait l'objet d'un complément,
-- nouvelle sortie rattachée au bon payé (parent_id) qui suit le circuit normal ; le bon BSC imprimé et signé n'est jamais modifié.
-- Une permission dédiée (cash_exit.adjust), accordée par défaut aux rôles qui valident les sorties de caisse ; modifiable dans Rôles.
-- Aucune donnée existante modifiée. Prérequis : 019. Annulation : 026_complement_sortie_down.sql
ALTER TABLE cash_movements ADD COLUMN parent_id INT NULL AFTER id, ADD KEY idx_cm_parent(parent_id),
 ADD CONSTRAINT fk_cm_parent FOREIGN KEY(parent_id) REFERENCES cash_movements(id);
INSERT IGNORE INTO permissions(code,label,module) VALUES
 ('cash_exit.adjust','Ajuster une sortie de caisse payée : demander un complément (prix modifié, somme à ajouter)','pos');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
 SELECT DISTINCT rp.role_id,n.id FROM role_permissions rp JOIN permissions o ON o.id=rp.permission_id AND o.code='cash_exit.validate' JOIN permissions n ON n.code='cash_exit.adjust';
