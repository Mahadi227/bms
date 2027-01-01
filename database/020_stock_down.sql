-- 020 (retour) : retire l'espace stock étendu. Les quantités en stock et les mouvements sont conservés (sans valorisation ni références).
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code IN('stock.receive','stock.adjust','stock.adjust_approve');
DELETE FROM permissions WHERE code IN('stock.receive','stock.adjust','stock.adjust_approve');
ALTER TABLE stock_movements DROP FOREIGN KEY fk_smov_receipt, DROP FOREIGN KEY fk_smov_adj, DROP FOREIGN KEY fk_smov_inv;
ALTER TABLE stock_movements DROP INDEX idx_mov_kind, DROP INDEX fk_smov_receipt, DROP INDEX fk_smov_adj, DROP INDEX fk_smov_inv;
ALTER TABLE stock_movements DROP COLUMN unit_cost, DROP COLUMN balance_after, DROP COLUMN receipt_id, DROP COLUMN adjustment_id, DROP COLUMN inventory_id,
 DROP COLUMN lot_number, DROP COLUMN expiry_date;
UPDATE stock_movements SET kind='ajustement' WHERE kind='inventaire';
DROP TABLE inventory_lines; DROP TABLE inventories; DROP TABLE stock_adjustments; DROP TABLE stock_receipt_items; DROP TABLE stock_receipts; DROP TABLE suppliers;
ALTER TABLE materials DROP FOREIGN KEY fk_mat_cat;
ALTER TABLE materials DROP INDEX fk_mat_cat;
ALTER TABLE materials DROP COLUMN category_id, DROP COLUMN kind, DROP COLUMN avg_cost;
DROP TABLE stock_units; DROP TABLE material_categories;
