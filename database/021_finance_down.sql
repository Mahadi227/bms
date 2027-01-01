-- 021 (retour) : retire l'espace financier. Les remboursements effectués sont supprimés avec leur table (à exporter avant si besoin).
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code IN('finance.view','finance.export','finance.settings','refund.request','refund.approve','refund.disburse');
DELETE FROM permissions WHERE code IN('finance.view','finance.export','finance.settings','refund.request','refund.approve','refund.disburse');
DELETE FROM settings WHERE k='finance.refunds';
DROP TABLE refunds;
