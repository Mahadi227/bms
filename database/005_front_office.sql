-- Front office : CRM, demandes, accueil (visiteurs, file d'attente), workflow des devis, paiements sur dossier.
-- Prérequis : 003 et 004. Annulation : 005_front_office_down.sql. Compatible MySQL 8 et MariaDB 10.4+.
SET NAMES utf8mb4;
SET SESSION group_concat_max_len=1000000;

-- CRM : la table customers devient la fiche unique (clients et prospects)
ALTER TABLE customers ADD COLUMN kind VARCHAR(10) NOT NULL DEFAULT 'client', ADD COLUMN email VARCHAR(160) NULL, ADD COLUMN company VARCHAR(120) NULL,
 ADD COLUMN address VARCHAR(255) NULL, ADD COLUMN notes VARCHAR(1000) NULL, ADD COLUMN owner_id INT NULL, ADD COLUMN created_by INT NULL,
 ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, ADD COLUMN updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 ADD INDEX idx_customers_phone(phone), ADD INDEX idx_customers_name(name), ADD CONSTRAINT fk_customers_owner FOREIGN KEY(owner_id) REFERENCES users(id);
UPDATE customers c JOIN (SELECT customer_id,MIN(created_at) m,MIN(user_id) u FROM quotes GROUP BY customer_id) x ON x.customer_id=c.id SET c.created_at=x.m,c.created_by=x.u;

-- Demandes de service / opportunités
CREATE TABLE requests(id INT AUTO_INCREMENT PRIMARY KEY, agency_id INT NOT NULL, customer_id INT NOT NULL, activity_id INT NULL, department_id INT NULL,
 subject VARCHAR(160) NOT NULL, details VARCHAR(2000) NULL, channel VARCHAR(20) NOT NULL DEFAULT 'accueil', status VARCHAR(20) NOT NULL DEFAULT 'Nouvelle',
 estimate INT UNSIGNED NULL, assigned_to INT NULL, created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_requests_status(agency_id,status), INDEX idx_requests_assigned(assigned_to,status),
 CONSTRAINT fk_requests_agency FOREIGN KEY(agency_id) REFERENCES agencies(id), CONSTRAINT fk_requests_customer FOREIGN KEY(customer_id) REFERENCES customers(id),
 CONSTRAINT fk_requests_activity FOREIGN KEY(activity_id) REFERENCES activities(id), CONSTRAINT fk_requests_department FOREIGN KEY(department_id) REFERENCES departments(id),
 CONSTRAINT fk_requests_assigned FOREIGN KEY(assigned_to) REFERENCES users(id), CONSTRAINT fk_requests_creator FOREIGN KEY(created_by) REFERENCES users(id));

-- Visites et numéros de passage (un numéro par agence et par jour)
CREATE TABLE visits(id INT AUTO_INCREMENT PRIMARY KEY, agency_id INT NOT NULL, day DATE NOT NULL, ticket_no INT NOT NULL, visitor_name VARCHAR(120) NOT NULL, phone VARCHAR(30) NULL,
 customer_id INT NULL, purpose VARCHAR(160) NOT NULL, activity_id INT NULL, department_id INT NULL, request_id INT NULL, status VARCHAR(15) NOT NULL DEFAULT 'En attente',
 created_by INT NOT NULL, handled_by INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, called_at DATETIME NULL, done_at DATETIME NULL,
 UNIQUE KEY uq_visits_ticket(agency_id,day,ticket_no), INDEX idx_visits_status(agency_id,day,status),
 CONSTRAINT fk_visits_agency FOREIGN KEY(agency_id) REFERENCES agencies(id), CONSTRAINT fk_visits_customer FOREIGN KEY(customer_id) REFERENCES customers(id),
 CONSTRAINT fk_visits_activity FOREIGN KEY(activity_id) REFERENCES activities(id), CONSTRAINT fk_visits_department FOREIGN KEY(department_id) REFERENCES departments(id),
 CONSTRAINT fk_visits_request FOREIGN KEY(request_id) REFERENCES requests(id), CONSTRAINT fk_visits_creator FOREIGN KEY(created_by) REFERENCES users(id),
 CONSTRAINT fk_visits_handler FOREIGN KEY(handled_by) REFERENCES users(id));

-- Devis : numérotation unique, remise, versions, approbation, transmission, décision, retrait
ALTER TABLE quotes ADD COLUMN number VARCHAR(20) NULL, ADD COLUMN subtotal INT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN discount INT UNSIGNED NOT NULL DEFAULT 0,
 ADD COLUMN version INT NOT NULL DEFAULT 1, ADD COLUMN request_id INT NULL, ADD COLUMN assigned_to INT NULL, ADD COLUMN approved_by INT NULL, ADD COLUMN approved_at DATETIME NULL,
 ADD COLUMN sent_at DATETIME NULL, ADD COLUMN decided_at DATETIME NULL, ADD COLUMN refusal_reason VARCHAR(255) NULL, ADD COLUMN delivered_to VARCHAR(120) NULL, ADD COLUMN delivered_at DATETIME NULL,
 ADD CONSTRAINT fk_quotes_request FOREIGN KEY(request_id) REFERENCES requests(id), ADD CONSTRAINT fk_quotes_assigned FOREIGN KEY(assigned_to) REFERENCES users(id),
 ADD CONSTRAINT fk_quotes_approver FOREIGN KEY(approved_by) REFERENCES users(id);
UPDATE quotes SET subtotal=total, number=CONCAT('DV-',YEAR(created_at),'-',LPAD(id,4,'0'));
ALTER TABLE quotes ADD UNIQUE KEY uq_quotes_number(number);
CREATE TABLE quote_versions(id INT AUTO_INCREMENT PRIMARY KEY, quote_id INT NOT NULL, version INT NOT NULL, items TEXT NOT NULL, subtotal INT UNSIGNED NOT NULL, discount INT UNSIGNED NOT NULL,
 total INT UNSIGNED NOT NULL, reason VARCHAR(255) NULL, user_id INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_quote_version(quote_id,version),
 CONSTRAINT fk_qv_quote FOREIGN KEY(quote_id) REFERENCES quotes(id), CONSTRAINT fk_qv_user FOREIGN KEY(user_id) REFERENCES users(id));
INSERT INTO quote_versions(quote_id,version,items,subtotal,discount,total,reason,user_id,created_at)
 SELECT q.id,1,CONCAT('[',GROUP_CONCAT(JSON_OBJECT('service_id',i.service_id,'label',i.label,'qty',i.qty,'unit_price',i.unit_price) ORDER BY i.id),']'),q.total,0,q.total,'Version initiale (reprise)',q.user_id,q.created_at
 FROM quotes q JOIN quote_items i ON i.quote_id=q.id GROUP BY q.id,q.total,q.user_id,q.created_at;

-- Historique des interactions client
CREATE TABLE interactions(id INT AUTO_INCREMENT PRIMARY KEY, customer_id INT NOT NULL, request_id INT NULL, quote_id INT NULL, user_id INT NOT NULL, kind VARCHAR(20) NOT NULL,
 content VARCHAR(1000) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_interactions_customer(customer_id,created_at),
 CONSTRAINT fk_int_customer FOREIGN KEY(customer_id) REFERENCES customers(id), CONSTRAINT fk_int_request FOREIGN KEY(request_id) REFERENCES requests(id),
 CONSTRAINT fk_int_quote FOREIGN KEY(quote_id) REFERENCES quotes(id), CONSTRAINT fk_int_user FOREIGN KEY(user_id) REFERENCES users(id));

-- Paiements sur dossier : une vente de canal « quote » rattachée au devis (statut financier séparé du statut commercial)
ALTER TABLE sales ADD COLUMN quote_id INT NULL, ADD CONSTRAINT fk_sales_quote FOREIGN KEY(quote_id) REFERENCES quotes(id);

INSERT INTO roles(code,name) VALUES('accueil','Agent d’accueil'),('resp_accueil','Responsable accueil et réception'),('agent_commercial','Agent commercial');
INSERT INTO permissions(code,label,module) VALUES
 ('crm.view','Consulter les fiches clients','crm'),('crm.create','Créer une fiche client (champs d’accueil)','crm'),('crm.manage','Gérer les fiches clients et prospects','crm'),
 ('requests.create','Créer une demande de service','crm'),('requests.view_all','Voir toutes les demandes de l’agence','crm'),('requests.assign','Affecter les demandes et dossiers','crm'),
 ('requests.handle','Traiter les demandes qui lui sont affectées','crm'),('tracking.view','Suivre l’état des devis et productions (sans montants)','crm'),
 ('quotes.view_all','Voir les devis de tous les commerciaux','quotes'),('quotes.discount','Accorder des remises dans la limite autorisée','quotes'),
 ('quotes.approve','Approuver les devis au-delà des seuils','quotes'),('commercial.dashboard','Tableau de bord commercial','quotes'),('orders.deliver','Enregistrer les retraits et livraisons','quotes'),
 ('reception.queue','Gérer les visiteurs et la file d’attente','reception'),('reception.supervise','Superviser l’accueil et ses rapports','reception'),
 ('payments.view','Consulter les montants dus et paiements','pos'),('payments.record','Enregistrer un paiement sur dossier','pos');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='super_admin' AND p.code IN('crm.view','crm.create','crm.manage','requests.create','requests.view_all','requests.assign','requests.handle','tracking.view','quotes.view_all','quotes.discount','quotes.approve','commercial.dashboard','orders.deliver','reception.queue','reception.supervise','payments.view','payments.record');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='directeur' AND p.code IN('crm.view','requests.view_all','tracking.view','quotes.view_all','commercial.dashboard','reception.supervise','payments.view');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='commercial' AND p.code IN('crm.view','crm.create','crm.manage','requests.create','requests.view_all','requests.assign','requests.handle','tracking.view','quotes.view_all','quotes.discount','quotes.approve','commercial.dashboard','reports.view','reports.export');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='agent_commercial' AND p.code IN('crm.view','crm.create','crm.manage','requests.create','requests.handle','quotes.manage','quotes.discount');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='resp_accueil' AND p.code IN('crm.view','crm.create','requests.create','requests.view_all','requests.assign','tracking.view','reception.queue','reception.supervise','orders.deliver');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='accueil' AND p.code IN('crm.view','crm.create','requests.create','tracking.view','reception.queue');
INSERT INTO role_permissions SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.code='caissier' AND p.code IN('payments.view','payments.record','tracking.view');

INSERT INTO settings(k,v) VALUES('module.crm','1'),('module.reception','1'),('quotes.approval_threshold','500000'),('quotes.max_discount','10');
