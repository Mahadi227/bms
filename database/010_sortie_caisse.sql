-- 010 – Sorties de caisse et bon de sortie de caisse (cahier des charges v2.0, §14.1.A et §15.3)
-- Workflow : Demandée → Approuvée (habilité, jamais le demandeur) → Décaissée par le caissier (numéro BSC attribué, bon imprimable)
-- Réversible : voir 010_sortie_caisse_down.sql. Aucune table créée : on enrichit cash_movements.
ALTER TABLE cash_movements
 ADD COLUMN number VARCHAR(20) NULL AFTER id,
 ADD COLUMN category VARCHAR(60) NULL AFTER kind,
 ADD COLUMN beneficiary VARCHAR(120) NULL AFTER reason,
 ADD COLUMN department_id INT NULL AFTER beneficiary,
 ADD COLUMN proof VARCHAR(120) NULL AFTER department_id,
 ADD COLUMN disbursed_by INT NULL AFTER decided_at,
 ADD COLUMN disbursed_at DATETIME NULL AFTER disbursed_by,
 ADD UNIQUE KEY uq_mov_number(number),
 ADD CONSTRAINT fk_mov_dept FOREIGN KEY(department_id) REFERENCES departments(id),
 ADD CONSTRAINT fk_mov_disburser FOREIGN KEY(disbursed_by) REFERENCES users(id);

-- Les sorties déjà approuvées avant cette version ont été comptées en caisse : elles deviennent « Décaissée » avec un numéro BSC.
UPDATE cash_movements m JOIN (SELECT id,YEAR(COALESCE(decided_at,created_at)) y,ROW_NUMBER() OVER(PARTITION BY YEAR(COALESCE(decided_at,created_at)) ORDER BY COALESCE(decided_at,created_at),id) n
  FROM cash_movements WHERE kind='depense' AND status='Approuvée') x ON x.id=m.id
 SET m.status='Décaissée',m.disbursed_by=m.decided_by,m.disbursed_at=m.decided_at,m.number=CONCAT('BSC-',x.y,'-',LPAD(x.n,6,'0'));

INSERT IGNORE INTO settings(k,v) VALUES('expense.categories','Fournitures,Transport,Carburant,Maintenance,Achat matières,Restauration,Divers');
