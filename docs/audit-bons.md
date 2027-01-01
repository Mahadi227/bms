# Audit initial – Intégration des quatre bons (production, sortie, livraison, sortie de caisse)

**Date :** 2026-12-23 · **Portée :** phase 1 du cahier « BMS ERP – Intégration des quatre modules de gestion des bons » · **Statut :** en attente de validation, aucune implémentation engagée.

Références : cahier des charges v2.0 et v2.1 (`docs/`), écart de conformité (`docs/conformite-cdc-v2.md`).

---

## 1. Architecture constatée

| Élément | Constat |
|---|---|
| Routage | `public/index.php` : `?r=route` → table `$routes` → `app/modules/<module>.php`. Route inconnue : 404. |
| Contrôleurs | Un fichier par module (`app/modules/*.php`), plusieurs routes par fichier, `if($r==='…')`. Pas de classes. |
| Vues | `app/views/<vue>.php` via `view()`, gabarit commun `layout.php` (menu par groupes, alias d'activation). |
| Accès données | PDO, helper `q($sql,$params)`, requêtes préparées. Transactions explicites (`beginTransaction` / `FOR UPDATE`) sur caisse et stock. |
| Sécurité | CSRF global sur tout POST (`index.php`), `need(...)` = 403 + `audit('access.denied')`, périmètre agence `in_scope()` / `scope_all()`. |
| RBAC | Tables `roles`, `permissions(code,label,module)`, `role_permissions` ; `can('x.y')` ; écran « Rôles et permissions » existant. Modules activables (`module_on`). |
| Audit | `audit_log` (`audit(action, détails)`), plus `production_events` (historique du bon de production) et `person_phone_history`. |
| Numérotation | `next_doc_number(préfixe, table, colonne)` : `PRÉFIXE-AAAA-NNNNNN`, verrou `FOR UPDATE`. Préfixes utilisés : BP, BS, BSC, DM, FA, FM, RC. |
| Impression | Modèles papier HTML A4 : `_doc_head.php` (logo, raison sociale, n°, date) / `_doc_foot.php` (RCCM, NIF, e-mail), classes `.paper*`, `print.js` (aperçu + impression). |
| PDF | Générateur natif sans dépendance (`app/reporting.php` : `pdf_doc` / `export_pdf`), au format tableau. Utilisé par le bon de production et le bon de sortie. |
| Pièces jointes | Table `attachments` (liée à un devis et, en option, à une production), route `attachment`. |
| Notifications | Table `notifications`, `notify([...], message, lien)`. |
| Tests | `tests/authz_test.php` + `tests/*_cases.php` : base jetable, migrations montée/descente/montée, requêtes HTTP réelles. **820 vérifications, 0 échec.** |
| Environnement | PHP 8.0 / MariaDB 10.4 en local : pas de JSON_ARRAYAGG ni de `ADD COLUMN IF NOT EXISTS` dans le SQL. |

Contraintes respectées pour la suite : pas de framework, pas de Composer, pas de nouvelle architecture. Chaque migration est numérotée (`016_…`) avec son `_down.sql`, et une sauvegarde est faite avant de l'appliquer à la base réelle.

---

## 2. État des quatre bons face au cahier

### 2.1 Bon de production – **déjà en place à ~85 %**

Existant (`app/modules/production.php`, `app/production.php`, migrations 008, 009, 011, 012, 015) :

- Tables `productions`, `production_steps` (étapes + opérateur + machine), `production_events` (historique horodaté), `task_reports`, `attachments`.
- Numéro BP automatique. Fiche papier officielle : travaux cochés, dimensions, signatures. Version imprimable et PDF.
- Création par le responsable de production depuis la demande saisie à l'accueil (015). Planification, affectation des opérateurs et des machines, exécution par l'opérateur, contrôle qualité, reprise, transmission à l'accueil, livraison.
- Permissions : `production.view`, `production.manage`, `production.work`, `production.quality`, `production.validate`.

Workflow actuel comparé au workflow demandé :

| Demandé | Existant | Écart |
|---|---|---|
| Brouillon | Brouillon | — |
| Soumis | — (le bon naît chez le responsable de production) | à ajouter si une soumission distincte est voulue |
| Validé | Planifiée (action « valider ») | libellé |
| Affecté | — (l'affectation se fait étape par étape, sans statut) | statut dérivé possible |
| En cours | En cours | — |
| Contrôle qualité | Contrôle qualité | — |
| À corriger / Qualité validée | Reprise / Terminée | libellés |
| Prêt à livrer | Transmise (à l'accueil) | libellé |
| Livré | Livrée | — |
| Clôturé | — | **à ajouter** (et archivage) |

Manque : statut Clôturé et archivage, permissions plus fines (`production.create/edit/assign/close`, aujourd'hui couvertes par `production.manage`), page liste avec filtre « archivés ».

### 2.2 Bon de sortie (stock) – **partiel**

Existant :

- `material_requests` + `material_request_items` (DM) : **réservées à la production**. Workflow `Demandée → Servie / Refusée`.
- `stock_exits` (BS) : bon d'exécution, lié à une demande ou « sortie directe » avec bénéficiaire (« Doit »). Mouvements `stock_movements` liés par `exit_id`. Stock jamais négatif. Contrôle ligne par ligne en transaction.
- Modèle papier BMS, PDF, et la page liste `stock_exits` ajoutée aujourd'hui.

Manque par rapport au cahier :

- Une demande de sortie **hors production** (agent, accueil, service), avec catégorie du bénéficiaire (Agent / Particulier / Institution) et service demandeur.
- **Quantités autorisées ≠ quantités demandées**, valideur hiérarchique distinct du magasinier.
- Statuts intermédiaires (Brouillon, Soumis, En attente de validation, En préparation, Clôturé).
- La sortie directe actuelle (`stock.issue`) n'a pas d'étape de validation.

Proposition : **généraliser `material_requests`** au lieu de créer une table concurrente (production facultative, bénéficiaire, catégorie, service, quantité autorisée par ligne, valideur). `stock_exits` reste le document d'exécution qui seul génère les mouvements. Les règles anti-doublon et anti-négatif existantes sont réutilisées.

### 2.3 Bon de livraison – **quasi inexistant**

Existant : `quotes.delivered_to` / `delivered_at` (une remise unique, totale, par commande), statut de devis « Livrée », passage de la production à « Livrée ». Il y a aussi le bon imprimable `delivery_note` ajouté aujourd'hui, dont le n° BL est dérivé de la commande. Le mode retrait / livraison n'est conservé que dans le texte d'une interaction.

Manque : tout le reste. Livraisons partielles, quantités prévues et livrées, adresse, livreur, réceptionnaire, réserves, confirmation, références BP et BS, workflow complet.

Proposition : **deux tables nouvelles et non redondantes**, `deliveries` (BL, numéro `next_doc_number('BL',…)`) et `delivery_items`, rattachées à `quotes` et, en option, à `productions` et `stock_exits`. Les lignes viennent de `quote_items`. Le contrôle « livré ≤ prévu − déjà livré » sert de garde contre les doubles livraisons. L'action « remise » actuelle du devis deviendrait la création d'un BL, et le statut « Livrée » serait posé quand tout est livré. Aucune facture ni aucun encaissement automatique. Le BL actuel dérivé de la commande serait remplacé, et les remises déjà enregistrées seraient reprises en BL « Clôturé » par la migration.

### 2.4 Bon de sortie de caisse – **déjà en place à ~75 %**

Existant (`app/modules/pos.php`, migrations 007, 010, 012) :

- `cash_movements` (kind `depense`), workflow `Demandée → Approuvée / Refusée → Décaissée` (+ `Expirée` à la clôture de caisse).
- Séparation des tâches : le demandeur ne peut pas approuver.
- Décaissement transactionnel (`FOR UPDATE`, contrôle des espèces disponibles), numéro BSC, lignes du modèle papier, montant en lettres, signatures.
- Le moteur financier est déjà intégré : le décaissement entre dans le solde théorique de la session de caisse.
- Permissions : `cash.expense_request`, `cash.expense_approve`, `cash.session`, `cash.supervise`. Page liste `cash_vouchers`.

Manque par rapport au cahier :

- **La demande exige une caisse ouverte par le demandeur** (`cash_session_id NOT NULL`). Un agent ou l'accueil ne peut donc pas demander.
- Montant autorisé ≠ montant demandé, mode de paiement, catégorie Agent / Particulier / Institution.
- Deux niveaux distincts « Validé » puis « Autorisé au paiement », statut « Clôturé ».

Proposition : la session de caisse devient facultative à la demande et est fixée au décaissement, sur la caisse du caissier qui paie. Ajout des colonnes `amount_authorized`, `payment_method`, `beneficiary_category`. Statuts étendus sans casser les existants.

---

## 3. Points bloquants et écarts de fond

1. **Catégories Agent / Particulier / Institution : elles n'existent pas encore en base.** `customers.kind` vaut `client` / `prospect` et `customers.company` est un texte libre. Le cahier v2.1 (daté du 2026-12-23) prévoit un référentiel des tiers (`parties`, `organizations`…) et une refonte de l'accueil (`reception_requests`), **non implémentés**. Le cahier des bons parle de « catégories existantes », ce qui ne correspond pas au code.
2. **Accueil (phase 7)** : l'accueil actuel est une file de visiteurs. La version 2.1 le remplace par des demandes catégorisées. Intégrer les bons « dans l'accueil » dépend de ce chantier, sinon il faudra le refaire.
3. **Workflows renommés** : adopter mot pour mot les statuts du cahier change les libellés stockés de données réelles (productions, sorties de caisse) et des tests existants. Une correspondance de libellés est possible sans migration de données.
4. **« Consultation des anciennes versions »** : aucun mécanisme de versions de document. L'historique existe (`audit_log`, `production_events`, journal des impressions BSC). Un vrai versionnage demanderait une table d'instantanés.
5. **Autorisations codées sur le nom de rôle** : 9 occurrences de `role==='super_admin'` dans le code (par exemple le périmètre agence dans `in_scope`). Le nouveau code n'en ajoutera pas. Les supprimer de l'existant est un chantier à part.

---

## 4. Plan proposé (module par module, tests verts à chaque étape)

| Étape | Contenu | Migration |
|---|---|---|
| 0 | Dashboard : section « Gestion des documents & Bons » (renommage de la section actuelle, boutons déjà filtrés par RBAC) | — |
| 1 | Bon de production : statut Clôturé + archivage, permissions fines `production.create/edit/assign/close` (attribuées aux rôles qui ont `production.manage`), libellés alignés, filtre archivés | 016 |
| 2 | Bon de sortie : demande généralisée, validation hiérarchique, quantités autorisées, préparation, clôture ; permissions `stock_exit.view/create/validate/execute` | 017 |
| 3 | Bon de livraison : `deliveries` + `delivery_items`, partiels, réserves, confirmation, clôture, reprise des remises existantes ; permissions `delivery.view/create/validate/confirm` | 018 |
| 4 | Bon de sortie de caisse : demande sans caisse ouverte, montant autorisé, autorisation de paiement, mode de paiement, clôture ; permissions `cash_exit.*` mappées sur les `cash.*` existantes | 019 |
| 5 | Accueil : initier, suivre, transmettre et imprimer chaque bon selon les permissions (après décision sur le point 3.2) | selon décision |
| 6 | Impression : statut du document, noms et fonctions des signataires, journal des impressions pour les quatre bons | — |

Chaque étape : migration montée / descente, tests de la suite complète, sauvegarde `C:\xampp\bms_backups\bms-avant-0NN-*.sql` avant application à la base réelle.

---

## 5. Décisions (validées le 2026-12-23)

1. **Statuts** : les statuts stockés sont conservés. Les libellés affichés sont alignés sur le cahier et les statuts manquants (Clôturé, Soumis…) sont ajoutés. Aucune donnée existante n'est renommée.
2. **Catégories** : une colonne `beneficiary_category` (Agent / Particulier / Institution) et un nom de bénéficiaire sur chaque bon. Le référentiel des tiers v2.1 s'y raccrochera plus tard.
3. **Sortie de caisse** : une seule approbation (demandeur exclu) vaut validation et autorisation de paiement, puis le caissier décaisse.
4. **Accueil** : les bons sont intégrés dès maintenant à l'écran Accueil actuel (initier, suivre, imprimer selon les permissions).

---

# Rapport de réalisation (2026-12-23)

## 6. Fichiers

**Créés.**
- Migrations : `database/016_bons_production.sql`, `017_bons_sortie.sql`, `018_bons_livraison.sql` et `019_bons_sortie_caisse.sql`, chacune avec son `_down.sql`.
- Logique métier : `app/deliveries.php`.
- Modules : `app/modules/stock_requests.php` et `app/modules/delivery.php`.
- Vues : `stock_request.php`, `_stock_request_form.php`, `delivery.php`, `delivery_new.php`, `_delivery_form.php` et `cash_exit.php`.
- Tests : `stock_exit_cases.php`, `delivery_cases.php`, `cash_exit_cases.php` et `accueil_bons_cases.php`.

**Modifiés.**
- Socle : `app/bootstrap.php` (droit de voir l'historique, catégories de bénéficiaires), `app/production.php` (libellés de statut, clôture, exécution des sorties de stock), `app/finance.php` et `app/reporting.php` (sorties de caisse décaissées et clôturées).
- Modules : `production`, `pos`, `quotes`, `reception`, `dashboard` et `direction`.
- Vues : `dashboard`, `reception`, `layout`, `production`, `productions`, `production_print`, `customer`, `stock`, `stock_exits`, `stock_exit`, `quote`, `deliveries`, `delivery_notes`, `delivery_note`, `cash_vouchers` et `cash_voucher`.
- Autres : `public/index.php` (routes), `public/assets/app.css`, et les tests existants (`authz_test`, `dashboard_cases`, `frontoffice_cases`, `production_cases`, `cash_cases`).

## 7. Migrations

Chaque migration est rejouée par les tests dans l'ordre montée, descente, montée, et le schéma obtenu est comparé à l'identique.

- **016 (bons de production).** Ajoute le statut « Clôturée » et les colonnes `closed_by`/`closed_at`. Crée les permissions `production.create`, `.edit`, `.assign` et `.close`.
- **017 (bons de sortie).** Les demandes de matière deviennent des demandes de sortie générales : production facultative, agence, catégorie de bénéficiaire, bénéficiaire, service, observations, validation, préparation, clôture, quantité autorisée par ligne. Crée les permissions `stock_exit.*`.
- **018 (bons de livraison).** Crée les tables `deliveries` et `delivery_items`, et reprend les commandes déjà livrées en bons de livraison « Livré ». Crée les permissions `delivery.*`.
- **019 (bons de sortie de caisse).** Ajoute à `cash_movements` : caisse facultative tant que la sortie n'est pas payée, agence, montants autorisé et décaissé, mode de paiement, catégorie de bénéficiaire, note de décision, clôture. Crée les permissions `cash_exit.*`.

## 8. Les quatre modules

Chaque bon a son statut affiché, ses signatures, son impression journalisée et un historique tiré du journal d'audit.

| Bon | Numéro | Circuit (libellés affichés) | Routes |
|---|---|---|---|
| Production | BP-AAAA-NNNNNN | Validé · affecté → En cours → À corriger → Qualité validée → Prêt à livrer → Livré → Clôturé (ou Annulé) | `productions`, `production`, `production_new` |
| Sortie (stock) | BS-… | Brouillon → Soumis → Validé (quantités autorisées) ou Refusé (motif) → Préparé → Sorti (mouvements de stock, en une transaction) → Clôturé | `stock_exits`, `stock_request`, `stock_exit` (impression) |
| Livraison | BL-… | Brouillon → Validé → Préparé → Expédié → Livré, totalement ou partiellement (réception, réserves) → Confirmé → Clôturé (ou Annulé) | `delivery_notes`, `delivery_new`, `delivery`, `delivery_note` (impression) |
| Sortie de caisse | BSC-… (attribué au décaissement) | Brouillon → En attente de validation → Validé et autorisé au paiement (montant ≤ demandé, jamais par le demandeur) ou Refusé (motif) → Décaissé (caissier, caisse ouverte, montant ≤ autorisé, espèces contrôlées) → Clôturé | `cash_vouchers`, `cash_exit`, `cash_voucher` (impression) |

Où trouver les bons :
- **Accueil (`dashboard&home=1`)** : section « Gestion des documents & Bons », filtrée par permissions.
- **Écran Accueil-Réception** : panneau « Gestion des bons », qui propose d'initier ou de suivre chaque bon selon les droits.

## 9. Permissions

Les permissions sont attribuées par correspondance avec les droits existants, jamais d'après le nom des rôles.

| Permission | Accordée aux rôles qui ont |
|---|---|
| `production.create` / `.edit` / `.assign` / `.close` | `production.manage` |
| `stock_exit.view` | `stock.view`, `stock.issue` ou `stock.manage` |
| `stock_exit.create` | `stock.request`, `stock.issue` ou `requests.create` |
| `stock_exit.validate` | `stock.manage` |
| `stock_exit.execute` | `stock.issue` |
| `delivery.view` | `orders.deliver` ou `tracking.view` |
| `delivery.create` / `delivery.confirm` | `orders.deliver` |
| `delivery.validate` | `reception.supervise` |
| `cash_exit.view` | `cash.supervise` ou `cash.expense_approve` |
| `cash_exit.create` | `cash.expense_request` ou `reception.queue` |
| `cash_exit.validate` | `cash.expense_approve` |
| `cash_exit.disburse` | `cash.session` |
| `cash_exit.print` | `cash.session`, `cash.expense_approve` ou `cash.supervise` |

L'historique (« Mon historique », « Mon activité récente ») est masqué aux agents d'accueil. Il reste visible pour les détenteurs de `reception.supervise` ou `audit.view`.

## 10. Tests

La commande `php tests/authz_test.php` donne **926 réussis, 0 échec**, contre 854 avant l'étape 2. La suite couvre :
- les circuits complets des quatre bons ;
- les refus RBAC (403 et journalisation) ;
- la séparation des tâches ;
- l'impossibilité de rejouer une action (double sortie de stock, double décaissement, double clôture) ;
- le contrôle des stocks et des espèces ;
- les impressions et leur journalisation ;
- les liens de l'accueil, chacun vérifié comme menant à une page autorisée ;
- les migrations 016 à 019 en montée, descente et montée ;
- la non-régression de tous les modules existants.

## 11. Problèmes et points ouverts

1. **Base réelle `bms` au niveau de migration 008 seulement.** Les migrations 009 à 015 n'y ont jamais été appliquées. Il faut appliquer 009 à 019 dans l'ordre, après une sauvegarde dans `C:\xampp\bms_backups\`. Rien n'a été appliqué sans accord.
   Le code fonctionne aussi sur cette base non migrée. `has_col()`, `has_cash_exit()`, `has_stock_requests()` et `has_prod_close()` détectent les colonnes manquantes. Dans ce cas, les calculs de caisse reprennent la règle antérieure. Les écrans des bons qui exigent une migration sont masqués ; s’ils sont appelés directement, l’Tilisateur revient au tableau de bord avec le message « mise à jour requise ». Ce comportement a été vérifié le 2026-12-23 sur une copie de la base réelle.
2. **Sortie directe de stock.** La sortie directe par le magasin (`stock.issue`) ne passe pas par la validation. C'est le comportement existant, conservé.
3. **Demandes de matière liées à une production.** Elles sont exécutables dès l'état « Demandée », car considérées comme validées par la hiérarchie de production.
4. **Décaissements hors espèces.** Ils ne diminuent plus l'attendu en espèces de la caisse, ce qui est la correction attendue. Les sorties clôturées restent comptées.
5. **Reprise des livraisons (018).** La reprise des commandes déjà livrées n'a pas de test dédié, et la base de test ne contient pas de livraisons antérieures.
6. **Versions des documents.** Il n'y a pas de versionnage de document : l'historique provient du journal d'audit et des événements.
7. **Contrôles sur le nom de rôle.** Des contrôles `role==='super_admin'` antérieurs subsistent dans le code ; ils ne viennent pas de ces travaux.

## 12. Validation finale

Les quatre modules sont opérationnels, intégrés au tableau de bord et à l'écran d'accueil, et couverts par des tests. La suite de non-régression est entièrement au vert. La mise en production demande d'appliquer les migrations sur la base réelle (point 11.1).
