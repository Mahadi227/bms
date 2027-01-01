-- 027 (retour) : retire les reçus centralisés. Les lignes de paiement (payments) sont conservées avec leur numéro RC :
-- soldes, caisse et historique restent exacts ; seuls le regroupement BMS-REC, la monnaie rendue figée et les liens de partage sont perdus.
-- refund.disburse : seules les attributions ajoutées par 027 (rôles tenant une caisse) sont retirées ; une attribution manuelle à un autre rôle est conservée.
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id AND p.code='refund.disburse'
 WHERE rp.role_id IN(SELECT x.role_id FROM (SELECT r2.role_id FROM role_permissions r2 JOIN permissions p2 ON p2.id=r2.permission_id AND p2.code='cash.session') x);
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code IN('payments.collect_limited','receipts.share');
DELETE FROM permissions WHERE code IN('payments.collect_limited','receipts.share');
DROP TABLE receipt_shares;
ALTER TABLE payments DROP FOREIGN KEY fk_pay_receipt;
ALTER TABLE payments DROP KEY idx_pay_receipt, DROP COLUMN receipt_id;
DROP TABLE receipts;
DROP TABLE doc_sequences;
