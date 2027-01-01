# Module « Reçus et encaissements » : rapport d'audit initial et plan d'intégration

Phase A (audit), réalisée le 31/12/2026 en lecture seule : aucun fichier de l'application ni aucune donnée de la base `bms` n'a été modifié. Seules des requêtes SHOW et SELECT sur des colonnes non personnelles ont été lancées.

## Décisions du propriétaire (31/12/2026)

- **PDF** : page d’\impression A4 et 80 mm ; le PDF s’\obtient par « Enregistrer en PDF » du navigateur. Aucune dépendance n’st ajoutée.
- **Accueil & Réception** : encaisse avec sa propre caisse, **jusqu’\à un plafond paramétrable**. Au-delà, c’st le caissier qui encaisse.
- **Remboursements** : activés. La validation revient à la finance ou à un responsable, et le **caissier verse** depuis une caisse ouverte. La personne qui verse doit être différente du demandeur et du valideur (règle existante).
- **Acompte** : uniquement sur un devis accepté ou sur une vente comptoir (règle actuelle inchangée).

Choix par défaut retenus, en attente d’\avis contraire :
- **Numéros** : un reçu BMS-REC-AAAA-NNNNNN par opération. Chaque ligne de paiement garde son numéro RC.
- **Séquence** : une table de séquences verrouillée ligne par ligne, pour éviter les échecs en cas d’ncaissements simultanés.
- **Anciens reçus** : les deux reçus RC déjà émis ne sont pas rattachés.
- **Lien de partage** : valable 72 h, durée réglable.

---

## Synthèse

BMS dispose déjà d'un moteur d'encaissement. Le nouveau module doit **s'appuyer dessus et non le dupliquer**.

- **Une seule table d'encaissement client : `payments`.**
  - Une ligne par paiement, avec un numéro RC-AAAA-NNNNNN unique et une clé d'idempotence unique (`idem_key`).
  - Chaque paiement est rattaché à une vente comptoir (`sale_id`) ou à un dossier/devis (`quote_id`).
- **Une seule fonction d'écriture : `record_payment()`** (app/finance.php:84-99). Ses trois appelants sont le POS, les soldes à encaisser (`dues`) et le dossier client.
  - Elle exige une caisse ouverte et un moyen autorisé, ainsi qu'une référence pour tout moyen autre que les espèces.
  - Elle verrouille le document (FOR UPDATE) et refuse un montant supérieur au reste dû.
- **Les soldes ne sont jamais stockés.** Ils sont recalculés (payé − remboursé), sans jamais modifier un paiement antérieur.
- **Caisses** (`cash_sessions`) : ouverture, clôture avec écart, espèces attendues calculées depuis `payments`.
  - Les encaissements clients ne passent **pas** par `cash_movements`, qui ne sert qu'aux sorties et aux apports.
  - Y écrire les encaissements compterait l'argent deux fois.
- **Remboursements** (table `refunds`) et **annulation de paiement** : les deux circuits existent.
  - Les remboursements sont désactivés par réglage, et `refund.disburse` n'a aucun titulaire.
- **Reçu actuel** : une page HTML au format ticket 80 mm.
  - Un seul moyen de paiement par reçu, pas de version A4.
  - Il n'existe aucun moteur PDF de mise en page, ni aucun lien public.

## Cartographie des relations SQL

```
customers ─┬─< quotes (devis / dossiers) ─┬─< payments >── cash_sessions >── agencies
           │                              ├── invoices (1 par document)
           └─< sales (vente comptoir) ────┤
                                          └─< payments ──< refunds
cash_sessions ─< cash_movements (sorties de caisse / apports, jamais les encaissements clients)
audit_log, notifications, settings, permissions ─< role_permissions >─ roles
```

## Correction d'une information antérieure

Je vous avais indiqué que les migrations 025 (espace département) et 026 (compléments de sortie) **n'étaient pas appliquées** sur la base réelle. C'est faux.

Les deux sont présentes en base :
- `users.department_id` existe ;
- `cash_movements.parent_id` existe ;
- les permissions `dept.supervise` et `cash_exit.adjust` existent et sont attribuées.

Il ne reste rien à appliquer pour elles. Je ne les ai pas appliquées moi-même.

---

## Partie 1 : vérification des affirmations des audits

Tout a été fait en lecture seule. J'ai lu les fichiers et lancé uniquement SHOW TABLES, SHOW CREATE TABLE et des SELECT sur des colonnes non personnelles. Aucun fichier n'a été modifié.

| # | Affirmation | Verdict | Preuve |
|---|---|---|---|
| 1 | `payments` est la seule table d'encaissement client. `receipt_no` VARCHAR(20) UNIQUE, `idem_key` CHAR(32) UNIQUE, `sale_id`/`quote_id` NULL sans CHECK, `method` VARCHAR(30), `status` VARCHAR(10). Pas de `customer_id`, pas de `invoice_id`. | CONFIRMÉ | SHOW CREATE TABLE payments (live) |
| 2 | Il n'existe ni table `receipts`, ni table de séquence/compteur, ni `payment_methods`, ni `payment_allocations`, ni table de partage. | CONFIRMÉ | SHOW TABLES live : 65 tables, aucune de ces tables |
| 3 | Données live : 2 paiements RC-2026-000001/2, Espèces, Validé, sur des ventes, `idem_key` de 32 caractères. 0 remboursement. `cash_movements` ne contient que des `depense`. | CONFIRMÉ | SELECT live |
| 4 | Tout encaissement passe par `record_payment()`. Contrôles : caisse ouverte, moyen autorisé, référence si le moyen n'est pas « espèces », FOR UPDATE, montant ≤ reste dû, numéro RC, audit. | CONFIRMÉ | app/finance.php:84-99 |
| 5 | Trois appelants : POS `pay`, `dues` et le dossier `pay`. | CONFIRMÉ | app/modules/pos.php:479-503 et 440-450 ; app/modules/quotes.php:169-176 |
| 6 | Numérotation par `SELECT MAX(...) ... LIKE ? FOR UPDATE`, sans séquence, remise à zéro chaque année. | CONFIRMÉ | app/finance.php:60-64 |
| 7 | Il n'existe aucune bibliothèque PDF. Un générateur PDF maison (Helvetica, A4 paysage, tableaux seulement) existe. | CONFIRMÉ | Pas de dossier vendor/ ni lib/. Le grep fpdf\|tcpdf\|dompdf\|mpdf\|wkhtml sur *.php ne trouve rien. Générateur : app/reporting.php:153-190 |
| 8 | Le reçu actuel est une page HTML au format ticket 80 mm. Chaque affichage écrit `receipt.print` dans l'audit, et la mention « duplicata » est calculée à partir de ce journal. La monnaie rendue n'est gardée qu'en session. | CONFIRMÉ | app/modules/pos.php:10-23 (lignes 18-20) ; app/views/receipt.php:1-17 ; app.css:171 et 222 |
| 9 | Le montant « payé à ce jour » du reçu et le `paid` de `quote_load` et de l'accueil sont calculés bruts, sans déduire les remboursements. | CONFIRMÉ | pos.php:17 ; app/frontoffice.php:170 ; app/modules/reception.php:35. Les helpers les déduisent bien : finance.php:54-57 |
| 10 | Les remboursements sont désactivés : le réglage `finance.refunds` est absent en live. | CONFIRMÉ | finance.php:53 ; SELECT settings ne renvoie que `payment.methods` et `tax.rate` |
| 11 | Le versement d'un remboursement exige : caisse ouverte, une personne autre que le demandeur et le valideur, la même agence, assez d'espèces, FOR UPDATE, numéro RB. | CONFIRMÉ | app/modules/finance.php:94-111 |
| 12 | Une seule route publique sans session (`att_push`). Le CSRF couvre tous les POST. Sans session, seuls `login`, `forgot` et `reset` sont accessibles. | CONFIRMÉ | public/index.php:6, 7 et 11 |
| 13 | Les fichiers sont servis uniquement par des routes authentifiées (`readfile` + audit). `storage/` est fermé au web. | CONFIRMÉ | pos.php:184-193 ; storage/.htaccess contient « Require all denied » |
| 14 | Le seul jeton à usage unique existant est celui du mot de passe oublié (sha256 stocké). `app_url()` construit un lien absolu. | CONFIRMÉ | app/password.php:10-14 |
| 15 | Codes de permission live : `payments.record`, `payments.view`, `pos.cancel`, `refund.request`, `refund.approve`, `refund.disburse`, `cash.session`, `cash.supervise`… Aucun code `receipt.*` ou `receipts.*`. | CONFIRMÉ | SELECT permissions ; grep « receipts\. » dans app/public/database ne trouve rien |
| 16 | Titulaires : `payments.record` = super_admin et caissier. `pos.cancel` = super_admin et finance. `refund.disburse` n'est attribué à aucun rôle. `accueil` n'a aucune permission d'encaissement. | CONFIRMÉ | SELECT role_permissions live |
| 17 | Largeurs de colonnes : `sales.method` et `cash_movements.payment_method` en VARCHAR(20), `payments.method` en VARCHAR(30). | CONFIRMÉ | information_schema live ; troncature à pos.php:493 |
| 18 | `notify()` n'accepte que des liens internes et coupe le lien à 120 caractères. | CONFIRMÉ | app/notify.php:31 ; `notifications.link` VARCHAR(120) |
| 19 | La clôture de caisse : écart, note obligatoire, passage en « Expirée », `open_flag` mis à NULL. `session_totals` calcule les espèces attendues. | CONFIRMÉ | pos.php:76-92 ; finance.php:101-113 |
| 20 | Le harnais de test enchaîne les migrations up/down/up jusqu'à 026. | CONFIRMÉ | tests/authz_test.php:69 |
| 21 | « 1259 appels `ok(` dans les sources de test » | NON VÉRIFIÉ, ÉCART | Mon décompte brut de la sous-chaîne « ok( » dans tests/*.php donne 1274 (ce chiffre inclut la définition de la fonction et d'éventuelles fausses correspondances). Je n'ai pas lancé la suite. |

Deux faits utiles qu'aucun audit ne mentionne :
- **La longueur du numéro tient dans la colonne.** « BMS-REC-2026-000001 » fait 19 caractères, donc il entre dans `receipt_no` VARCHAR(20). `next_doc_number('BMS-REC',…)` fonctionne tel quel (finance.php:61 : position de départ = strlen("BMS-REC-2026-")+1).
- **La numérotation ne crée jamais de doublon, mais peut faire échouer un paiement.** Quand deux transactions demandent en même temps le premier numéro de l'année, la plage est vide. Les deux posent des verrous d'intervalle compatibles, puis l'insertion de l'une est bloquée. InnoDB tue alors l'une des deux, ou la clé UNIQUE la rejette. Résultat : une PDOException, une annulation, et le message « Paiement refusé (doublon ou erreur) » (pos.php:448).

## Partie 2 : plan d'intégration du module « Reçus et encaissements »

## (a) Existant réutilisé tel quel

- **Moteur financier** (app/finance.php) :
  - `pay_methods()` (12), `open_session()` (58), `next_doc_number()` (60), `pay_token()` et `pay_token_take()` (66-67) ;
  - `doc_due()` (70) et `record_payment()` (84), qui deviennent la brique de base d'une ligne de paiement ;
  - `paid_sql()`, `paid_by_sql()` et `refunded_sql()` (54-57), `session_totals()` (101), `pay_status()` (115), `amount_words()` (29).
- **Tables** :
  - `payments` sert de ligne d'encaissement : une ligne par moyen de paiement ;
  - `refunds` (workflow demande / validation / versement, modules/finance.php:48-126) ;
  - `cash_sessions`, et `cash_movements` en lecture seule pour le rapprochement ;
  - `invoices`, `sales`, `quotes`, `audit_log`, `notifications`, `settings`.
- **Annulation** : la procédure existante est conservée (motif obligatoire, séparation des tâches, caisse encore ouverte ; pos.php:404-426).
- **Plateforme** :
  - `need()` / `can()` (bootstrap.php:58-69), `in_scope()` (81), `audit()` (17), `notify()` / `notify_perm()` (notify.php:26, 63) ;
  - `export_csv` (hr.php:187), `export_xlsx` et `export_pdf` (reporting.php:127, 186) ;
  - `rep_period()` (reporting.php:17), `fin_nav()` (fin.php:177) ;
  - `fin_receivables`, `fin_flows`, `fin_kpis` et `fin_controls` (fin.php:30-166).
- **Impression** :
  - styles `.thermal` (app.css:171, 222) et `@page` A4 (app.css:378) ;
  - en-tête et pied de document `_doc_head.php` / `_doc_foot.php` ;
  - bouton d'impression `print.js`.
- **Liens WhatsApp** : le modèle `wa.me` + `phone_normalize()` (views/customer.php:12) et `app_url()` (password.php:10).

## (b) Manques

1. **Paiement réparti.** Un reçu ne peut pas regrouper plusieurs moyens de paiement, car `receipt_no` est UNIQUE par ligne `payments`.
2. **Numéro BMS-REC.** Il n'existe pas.
3. **Monnaie rendue et montant remis.** Ils ne sont pas enregistrés en base (pos.php:20).
4. **Duplicata.** Il est déduit de chaque affichage, pas d'une vraie réimpression (pos.php:18-19).
5. **Version A4 et PDF.** Le reçu n'a ni l'une ni l'autre.
6. **Lien public.** Aucun lien public sécurisé n'existe, ni journal de partage.
7. **Permissions dédiées.** Aucun code `receipts.*`.
8. **Écrans du module.** Il manque le tableau de bord, la liste globale des reçus, l'historique, les rapports et les paramètres des reçus.
9. **Montants bruts.** Les calculs bruts du point 9 de la partie 1 sont à corriger (pos.php:17, frontoffice.php:170, reception.php:35, crm.php:124, sales.php:6).
10. **Acomptes sur devis.** Un acompte est impossible sur un devis non accepté (finance.php:73, 90).
11. **Remboursements.** Ils sont désactivés et la permission `refund.disburse` n'a aucun titulaire.

## (c) Changements de schéma minimaux (migration 027_recus.sql et 027_recus_down.sql)

**Nouvelle table `receipts`** (l'en-tête du reçu) :
- `id` ;
- `number` VARCHAR(20) UNIQUE (BMS-REC-AAAA-NNNNNN) ;
- `agency_id` FK, `cash_session_id` FK NULL, `user_id` FK ;
- `sale_id` FK NULL, `quote_id` FK NULL, `customer_id` FK NULL ;
- `total` INT UNSIGNED, `tendered` INT UNSIGNED NULL, `change_given` INT UNSIGNED DEFAULT 0 ;
- `status` VARCHAR(10) DEFAULT 'Validé' ;
- `idem_key` CHAR(32) UNIQUE ;
- `cancel_reason`, `cancelled_by`, `cancelled_at` ;
- `print_count` INT DEFAULT 0, `created_at` ;
- index (`agency_id`, `created_at`).

**Nouvelle colonne `payments.receipt_id`** INT NULL, FK vers `receipts`, avec un index.
- Chaque ligne par moyen de paiement reste une ligne `payments` avec son propre numéro RC.
- Ainsi `session_totals`, `paid_sql`, `refunds.payment_id` et `fin_*` continuent de fonctionner sans modification.
- Il n'y a pas de table `payment_allocations` : l'allocation reste « une ligne = une vente ou un devis » via les FK existantes.

**Nouvelle table `receipt_shares`** :
- `id`, `receipt_id` FK ;
- `token_hash` CHAR(64) UNIQUE (seul le sha256 est stocké, comme pour `password_resets`) ;
- `channel` VARCHAR(20) DEFAULT 'whatsapp' ;
- `expires_at`, `revoked_at` NULL, `created_by` FK, `created_at` ;
- `views` INT DEFAULT 0, `last_view_at`.

**Ce qui n'est pas créé :**
- **Tables de mouvements et d'audit.** On ne crée ni table de mouvements d'encaissement ni table d'audit des paiements. On ne crée pas non plus de table `payment_methods`, qui obligerait à migrer des libellés libres dans 4 tables.
- **Écriture dans `cash_movements`.** Rien n'y est écrit pour un encaissement client, car `session_totals` additionne déjà `payments` (finance.php:103-109). Écrire dans `cash_movements` compterait l'argent deux fois.
- **Journal.** L'historique utilise `audit_log`.
- **Remboursements.** On réutilise `refunds`, sans créer de table `payment_refunds`.

**Réglages** à ajouter dans `settings` (aucune table nouvelle) :
- `receipts.share_hours` (72 par défaut) ;
- `receipts.footer` ;
- `receipts.default_format` (80mm ou A4) ;
- `receipts.prefix` (BMS-REC, à figer après la première émission).

**Permissions**, insérées avec INSERT IGNORE comme dans 026 (database/026_complement_sortie.sql:7-10). Le détail est au point (h).

**Option soumise au propriétaire : table `doc_sequences`.** Colonnes : `prefix`, `year`, `last`, avec une PK (`prefix`, `year`). Elle sert à verrouiller une seule ligne par SELECT … FOR UPDATE au lieu de calculer un MAX sur une plage, et supprime l'échec possible en cas de concurrence. Si elle est retenue, il faut l'initialiser à partir du MAX existant pour ne pas heurter `uq_payments_receipt`.

## (d) Service central, à ajouter dans app/finance.php (ou dans un nouveau fichier app/receipts.php inclus par le bootstrap)

**`receipt_collect(string $kind, int $id, array $splits, int $tendered, string $token): int`**
- `$splits` est une liste `[[method, amount, reference], …]`.
- L'appelant ouvre la transaction, comme aujourd'hui.
- Étapes :
  1. `pay_token_take` a déjà été appelé par le module ;
  2. `doc_due($kind, $id, true)` pose le verrou FOR UPDATE sur la vente ou le devis ;
  3. contrôle que la somme des montants est ≤ au reste dû et qu'un seul moyen « espèces » est présent ;
  4. `next_doc_number('BMS-REC','receipts','number')` ;
  5. INSERT dans `receipts` avec `idem_key = $token` (UNIQUE : un double envoi échoue en base) ;
  6. pour chaque ligne, `record_payment(...)` avec la clé `idem_key = md5($token.'#'.$i)`, puis UPDATE `payments.receipt_id` ;
  7. `change_given = max(0, tendered − montant espèces)`, en espèces seulement ;
  8. `audit('receipt.create', …)`.
- `record_payment` reçoit un argument optionnel `?int $receiptId` pour écrire `receipt_id` directement à l'INSERT (finance.php:94).

**`receipt_cancel(int $rid, string $why): void`**
- Transaction, puis SELECT … FOR UPDATE sur `receipts` et sur ses `payments`.
- Mêmes règles que pos.php:412-415 : motif obligatoire, auteur différent sauf super-admin, caisse encore ouverte.
- UPDATE conditionnés par `WHERE status='Validé'`, puis audit et notification.

**`receipt_refund_request(int $paymentId, …)`** : simple adaptation qui délègue au flux existant modules/finance.php:51-66, avec une recherche possible par numéro BMS-REC.

**`receipt_load(int $rid): ?array`** :
- charge l'en-tête, les lignes, le client, le document lié ;
- le « payé à ce jour » est net des remboursements via `paid_sql` (cela corrige pos.php:17) ;
- le reste dû est calculé.

**`receipt_share_create(int $rid): string`** et **`receipt_share_resolve(string $token): ?array`** : voir le point (g).

**`receipt_reprint(int $rid)`** : `print_count++` ; la mention « DUPLICATA » s'affiche quand `print_count` > 1. Cela remplace le calcul par l'audit de pos.php:18.

## (e) Raccordement des parcours d'encaissement existants

1. **POS** (pos.php:479-503).
   - On garde l'INSERT `sales` / `sale_items` dans la même transaction.
   - On remplace l'appel ligne 496 par `receipt_collect('sale', $sid, [[method, amount, ref]], $tend, token)`.
   - La monnaie rendue est alors enregistrée (`receipts.change_given`).
   - Le formulaire POS peut ensuite recevoir plusieurs lignes de paiement. L'ancien POST à un seul moyen reste accepté (il donne une seule ligne).
2. **`dues`** (pos.php:443-449) : même substitution. La redirection mène à `receipt&rid=`.
3. **Dossier / devis `pay`** (quotes.php:169-176) : même substitution, avec les mêmes portées de jeton `due-quote-ID`.
4. **Accueil** (reception.php) : aujourd'hui il n'encaisse rien. Si le propriétaire le décide, on ajoute un bouton « Encaisser » vers le formulaire central, à condition que l'utilisateur ait `payments.record` et une caisse ouverte. On ne crée pas de parcours séparé.
5. **Route `receipt&id=<payment_id>`** (pos.php:10).
   - Elle reste compatible : si `payment.receipt_id` est renseigné, elle redirige vers le nouveau détail.
   - Sinon, c'est un ancien reçu RC, et l'ancienne vue est conservée. Les 2 lignes live RC-2026-000001/2 n'ont pas de `receipt_id`.
6. **Remboursements et factures** : sans changement. Le lien FA → reçus se fait par `sale_id` / `quote_id`, comme aujourd'hui (pos.php:46).

## (f) PDF

**Constat :** il n'existe aucun moteur PDF capable de mise en page. `pdf_doc` (reporting.php:156-185) ne produit que des sections de tableaux, en Helvetica, sur A4 paysage. Il ne gère ni le format 80 mm, ni les images ou logos, ni la mise en forme.

- **Option 1, sans dépendance (recommandée).** Une vue d'impression dédiée `receipt_print&rid=…&format=a4|80mm`, avec des styles `@page receipt-a4` et `@page receipt-80{size:80mm auto}` (même méthode que app.css:1422-1423 et `bsc_print.js`). Le PDF s'obtient par « Imprimer → Enregistrer en PDF » dans le navigateur. Compatible avec la CSP `default-src 'self'`.
- **Option 2, sans dépendance.** Étendre `pdf_doc` avec une variante portrait A4 et une variante 80 mm (paramètre de MediaBox), pour un PDF A4 simple en tableaux, téléchargeable par `format=pdf` comme pour les factures (pos.php:48-56). Le rendu reste sommaire.
- **Option 3, avec dépendance.** Ajouter une bibliothèque (dompdf ou TCPDF). Elle doit être copiée à la main, sans Composer. Cela demande l'accord explicite du propriétaire.

## (g) Partage WhatsApp par lien sécurisé

1. **Création du lien** (POST sur la page de détail, avec CSRF, permission `receipts.share`) :
   - `$t = bin2hex(random_bytes(32))` ;
   - INSERT `receipt_shares(token_hash = hash('sha256', $t), expires_at = NOW() + receipts.share_hours)` ;
   - `audit('receipt.share', …)`.
2. **Lien WhatsApp :** `https://wa.me/<phone_normalize(client) sans +>?text=` + `rawurlencode(« Votre reçu BMS-REC-… : » . app_url('r=receipt_public&t='.$t))`. Le lien `wa.me` est ouvert côté client et le serveur n'appelle aucune API.
3. **Route publique `receipt_public`**, déclarée dans public/index.php **avant** la ligne 11 (comme `att_push` ligne 6). Elle répond en GET uniquement, et chaque requête :
   - calcule le hash du jeton et le compare, avec une durée de validité ;
   - vérifie que `revoked_at` est NULL et que le reçu n'est pas annulé (sinon le bandeau « annulé » s'affiche) ;
   - incrémente `views` ;
   - envoie `Cache-Control: no-store` et `Referrer-Policy: no-referrer` ;
   - affiche une vue minimale en lecture seule, sans le menu de `layout.php`, et masque partiellement le téléphone du client ;
   - écrit `audit('receipt.public_view')`, ou `receipt.public_denied` en cas d'échec ;
   - applique une limite de requêtes par IP via `audit_log`, sur le modèle du verrouillage de connexion (auth.php:63-75).
4. **Révocation :** un bouton « Révoquer » et une liste des liens dans le détail du reçu.

## (h) Permissions

Codes nouveaux, ou réutilisation des codes existants :

| Permission | Origine | Rôles concernés |
|---|---|---|
| `payments.record` (existe) | réutilisée pour « nouvel encaissement » | caissier, super_admin |
| `payments.view` (existe) | réutilisée pour la consultation des reçus de son agence | directeur, caissier, finance, agent_financier, super_admin |
| `receipts.view_all` | copie de `cash.supervise` | super_admin, directeur, finance |
| `receipts.cancel` | copie de `pos.cancel` | super_admin, finance |
| `receipts.reprint` | copie de `payments.view` | |
| `receipts.share` | copie de `payments.record` + `payments.view` | |
| `receipts.reports` | copie de `finance.view` | |
| `receipts.settings` | copie de `finance.settings` | |
| `refund.*` (existe) | réutilisées | |

- **Question au propriétaire :** `refund.disburse` n'a aucun titulaire. Faut-il l'attribuer au caissier ?
- Les contrôles portent toujours sur `can()` ou `need()`, jamais sur un nom de rôle.
- La migration 027_down supprime d'abord les lignes `role_permissions`, puis les `permissions` (même schéma que 026_down).

## (i) Phases

- **A. Migration 027 up/down** (`receipts`, `payments.receipt_id`, `receipt_shares`, permissions, réglages).
  - Ajouter le bloc up/down/up et le contrôle `$snap()` dans tests/authz_test.php après la ligne 69.
  - Elle n'est pas appliquée en live sans accord.
- **B. Service** `receipt_collect`, `receipt_cancel`, `receipt_load` et `receipt_reprint` dans app/finance.php, avec un paramètre optionnel ajouté à `record_payment`.
- **C. Raccordements** POS, `dues` et devis `pay` (pos.php:443-449 et 479-503 ; quotes.php:169-176), en gardant la compatibilité de l'ancienne route `receipt`.
- **D. Écrans.**
  - Nouveau module app/modules/receipts.php : routes `receipts` (liste), `receipt_new`, `receipt_view`, `receipt_print`, à déclarer dans index.php:12-15.
  - Nouvelles vues `receipts.php`, `receipt_detail.php`, `receipt_print.php`.
  - Entrée dans le menu « Caisse » (layout.php:8) et dans `fin_nav` (fin.php:177).
- **E. Impression A4 et 80 mm**, et PDF selon l'option retenue au point (f) (app.css, print.js).
- **F. Annulations et remboursements** depuis le détail du reçu, réutilisant pos.php:404-426 et modules/finance.php.
- **G. Partage WhatsApp :** `receipt_shares`, la route publique dans index.php, la vue publique.
- **H. Tableau de bord, rapports, historique, notifications.**
  - Fonctions `fin_kpis` / `fin_flows`, `export_csv` / `export_xlsx`, `audit_log`, `notify_perm('cash.supervise')`.
  - Contrôles dans `fin_controls` : un reçu dont la somme des lignes diffère du total, des lignes sans reçu après la date de bascule.
- **I. Tests et corrections.**
  - Nouveau fichier tests/receipts_cases.php, inclus dans authz_test.php (lignes 215-248). Il couvre :
    - le paiement réparti, le double envoi (`idem_key`), le dépassement du reste dû, la concurrence ;
    - les permissions, le jeton expiré ou révoqué, l'annulation par l'auteur refusée.
  - Correction des montants « payés » calculés bruts (pos.php:17, frontoffice.php:170, reception.php:35, crm.php:124, sales.php:6).

## (j) Risques et questions pour le propriétaire

1. **Numérotation.** Peut-on émettre BMS-REC en plus du RC par ligne de paiement (proposition), ou faut-il remplacer RC ? Faut-il créer `doc_sequences` (point c) ?
2. **Reçus anciens.** Faut-il rattacher RC-2026-000001/2 à des reçus BMS-REC ? Je propose de ne pas le faire.
3. **Encaissement à l'accueil.** L'accueil doit-il encaisser ? Il lui faudrait `payments.record`, `cash.session` et une caisse ouverte par personne (UNIQUE `user_id`, `open_flag`).
4. **Acomptes.** Faut-il autoriser un acompte sur un devis non accepté ? Aujourd'hui c'est refusé (finance.php:73, 90).
5. **Remboursements.** Faut-il les activer (`finance.refunds=1`) et à qui attribuer `refund.disburse` ?
6. **PDF.** Option 1, 2 ou 3 (bibliothèque, à approuver) ?
7. **Lien public.** Durée de validité du lien, données visibles par un tiers à qui le lien serait transféré, conformité à la protection des données personnelles.
8. **Livraison.** Faut-il bloquer la livraison quand il reste un solde dû ? Aujourd'hui seule une alerte est émise (quotes.php:157-160).
9. **Colonnes trop étroites.** `sales.method` en VARCHAR(20) tronque les libellés de moyens de paiement (pos.php:493). `status` en VARCHAR(10) limite les nouveaux libellés.
10. **Migrations 025 et 026.** Elles sont présentes en live, ce qui contredit la prémisse qui les disait non appliquées : à reconfirmer avant d'écrire 027.

---

# Annexes : rapports d’audit détaillés

## Annexe 1 : encaissements, caisses, numérotation, impression

## Money-in audit (read-only) for BMS at c:\xampp\htdocs\dashboard\workstation\bms

Nothing was edited. The only DB statements run were SHOW TABLES, SHOW CREATE TABLE, COUNT(*) and SELECTs on non-personal columns (settings, receipt_no, method, status, numbers, permission codes).

### 1. Tables (live DB `bms`, from SHOW CREATE TABLE)
- **payments** (created in database/007_caisse.sql:21-28). This is the only customer-payment table. Columns:
  - receipt_no VARCHAR(20) NOT NULL, UNIQUE `uq_payments_receipt`
  - agency_id, cash_session_id (NULL allowed), user_id
  - sale_id NULL, quote_id NULL. There is no CHECK that exactly one is set.
  - method VARCHAR(30), amount INT UNSIGNED, reference VARCHAR(60)
  - idem_key CHAR(32), UNIQUE `uq_payments_idem`
  - status VARCHAR(10), default 'Validé' ('Validé' or 'Annulé')
  - cancel_reason, cancelled_by, cancelled_at, created_at
  - legacy_sale_id: migration rows, receipt_no `RC-<id>` (007_caisse.sql:31-32)
  - Live: 2 rows, RC-2026-000001 and RC-2026-000002, both Espèces, both on sales, both with idem_key.
- **sales**: counter (POS) sales.
  - Columns: channel enum('pos','quote'), method VARCHAR(20), total, customer_id, cash_session_id, subtotal, discount, tax_rate, tax.
  - status VARCHAR(10): 'Validée' or 'Annulée'. Also cancel_*.
  - 'quote' channel rows were moved into payments and deleted (007_caisse.sql:33).
  - Live: 2 rows. Lines are in **sale_items** (sale_id, service_id, label, qty, unit_price).
- **quotes**: number DV-YYYY-NNNN (UNIQUE), status VARCHAR(30), total/subtotal/discount/tax.
  - There is no paid or payment-status column.
  - Live: 7 rows (4 Brouillon, 3 Devis envoyé).
- **invoices** (007_caisse.sql:42-47): number FA-… UNIQUE, with UNIQUE sale_id and UNIQUE quote_id (one invoice per document).
  - Amounts are copied from the source document. There is no status column.
  - Live: 1 row, FA-2026-000001.
- **cash_sessions** (007_caisse.sql:6-10): agency_id, user_id, opening_float, opened_at, status ('Ouverte'/'Clôturée'), open_flag, closed_at, expected_cash, counted_cash, difference, difference_note.
  - UNIQUE(user_id, open_flag): one open till per cashier.
  - Live: 4 rows (3 Ouverte, 1 Clôturée).
- **cash_movements**: parent_id (026), number (BSC, UNIQUE `uq_mov_number`), cash_session_id NULL, agency_id, kind ('depense'/'apport').
  - Also: category, amount, amount_authorized, amount_disbursed, payment_method VARCHAR(20), planned_method, payee_account, payment_reference, reason, beneficiary, beneficiary_category, department_id, proof.
  - status: Brouillon / Demandée / Approuvée / Refusée / Décaissée / Clôturée / Expirée.
  - Also: user_id, decided_*, decision_note, disbursed_*, closed_*.
  - Live: 9 rows, all kind='depense'. **It never records customer payments.** The only inflow kind is 'apport' (money added to the till), which needs approval (pos.php:93-124).
  - Lines are in cash_movement_lines (movement_id, position, label, amount).
- **refunds**: number RB-… UNIQUE, payment_id FK, amount, reason, status (Demandé / Approuvé / Refusé / Remboursé / Annulé), method, reference, cash_session_id, requested_/decided_/disbursed_*. Live: 0 rows.
- **No sequence or counter table exists.** I checked the full SHOW TABLES list. There is also no receipts table: the receipt is the payments row itself.
- **deliveries**: number BL-… UNIQUE. Live: 0 rows.

### 2. Code paths that record a payment
Everything goes through `record_payment()` (app/finance.php:84-99). There are three callers:
1. **POS counter sale**, `pay` action (app/modules/pos.php:479-503):
   - In one transaction it INSERTs sales (pos.php:493), then sale_items (pos.php:495), then calls `record_payment('sale',…)` (pos.php:496), then commits.
   - amount = min(tendered, total); change = tendered − total, cash only (pos.php:490).
   - Partial payment requires a selected customer (pos.php:488). A non-cash payment cannot exceed the total (pos.php:487).
2. **Balances to collect, route `dues`** (pos.php:440-457): sales and accepted quotes with paid<total (pos.php:452-453). Payment at pos.php:443-449.
3. **Quote/order page, action `pay`** (app/modules/quotes.php:169-176): requires `payments.record`, then redirects to `receipt&id=`.
- Reception/accueil (app/modules/reception.php) and the CRM customer page (crm.php) record no payments. They only read `paid` (reception.php:35, crm.php:124).

### 3. What `record_payment` checks (app/finance.php:84-99)
- An open session exists (open_session, finance.php:58) (line 86).
- The method is in pay_methods() (87).
- A reference is required for any method other than cash (88).
- `doc_due($kind,$id,true)` locks the row FOR UPDATE (70-78, 89).
- The document must be payable (90): a sale must be 'Validée'; a quote's status must be in q_accepted() = QUOTE_STATUSES from index 2 on, i.e. Accepté through Terminée (bootstrap.php:79, reporting.php:13).
- amount > 0 (91) and amount ≤ amount due, to block double payment (92).
- receipt_no comes from `next_doc_number('RC','payments','receipt_no')` (93).
- INSERT (94-95): agency_id is the document's agency, not the session's; cash_session_id is the cashier's session; idem_key is the form token.
- audit('payment.record') (97).
- The caller owns the transaction. Callers catch DomainException and PDOException and roll back (pos.php:446-448, 501-502; quotes.php:173-175).

### 4. How balances are computed
**No status is ever stored.**
- `paid_sql($col,$on)` (finance.php:57): SUM of payments with status 'Validé', minus `refunded_sql` (refunds 'Remboursé', finance.php:54).
- `paid_by_sql($on)` (finance.php:56) is the grouped version, used for receivables.
- `doc_due()` returns total, paid and due = max(0, total − paid) (finance.php:70-78).
- `pay_status(total,paid)` returns 'Non payée' / 'Partiellement payée' / 'Payée' (finance.php:115).
- `fin_status($qt)` returns 'Non payé' / 'Partiellement payé' / 'Soldé' (frontoffice.php:180-183).
- **Inconsistency:** several places compute `paid` gross, without subtracting refunds:
  - quote_load (frontoffice.php:170)
  - reception.php:35, crm.php:124, sales.php:6
  - receipt "paid to date" (pos.php:17)
  - invoice paid (pos.php:46)
  - The finance helpers and dues/doc_due subtract refunds.
- Receivables: fin_receivables (fin.php:50-61). KPIs: fin_kpis (fin.php:30-44). Combined journal: fin_flows (fin.php:65-83). Consistency checks, including over-payment, payment without session, non-cash without reference: fin_controls (fin.php:142-166).

### 5. Cash sessions
- **Open** (pos.php:67-75): `cash.session` permission. Agency = the user's agency_id (pos.php:4, 72). Opening float ≥ 0. A duplicate open is blocked by the UNIQUE key.
- **Close** (pos.php:76-92):
  - counted cash is required; difference = counted − expected; a note is mandatory when difference ≠ 0.
  - In one transaction: movements still Demandée, and expenses still Approuvée, become 'Expirée' (85); the session row is UPDATEd with open_flag=NULL (86).
  - Audit cash.close / cash.difference, and a notification to supervisors.
- `session_totals($sid)` (finance.php:101-113):
  - per-method totals of 'Validé' payments;
  - expected = float + cash payments + approved apports − disbursed cash expenses − cash refunds;
  - also counts sales and cancelled payments.
- Session journal and PDF closing report: pos.php:140-157.

### 6. Numbering
- `next_doc_number($prefix,$table,$col)` (finance.php:60-64) produces PREFIX-YYYY-NNNNNN.
  - It runs `SELECT MAX(CAST(SUBSTRING…)) … LIKE ? FOR UPDATE` and must be called inside a transaction.
  - **It is MAX-based, not a sequence.** Concurrent calls are serialized by InnoDB row/gap locks. A collision would fail on the UNIQUE key (PDOException, rolled back); it would not create a duplicate. The number resets per year.
- Where it is used:
  - RC receipts (finance.php:93)
  - FA invoices (pos.php:35, inside a transaction)
  - BSC (pos.php:132, 249, 273)
  - RB refunds (modules/finance.php:107)
  - BL deliveries (deliveries.php:33)
  - BP productions (modules/production.php:92)
  - BS (production.php:233), DM (production.php:284; stock_requests.php:114)
  - BR / AJ / INV (stock.php:157, 224, 274), EMP (hr.php:74), FM (machines.php:75, 87)
- Quotes have their own `next_quote_number()`: DV-YYYY-NNNN, 4 digits, same MAX … FOR UPDATE pattern (frontoffice.php:184-187; called at quotes.php:51).
- Reception tickets: MAX(ticket_no)+1 per agency per day, FOR UPDATE, inside a transaction (reception.php:70).

### 7. Payment methods
- `pay_methods()` (finance.php:12-16) reads setting `payment.methods`, default 'Espèces,Mobile Money,Virement'. CASH='Espèces' (finance.php:4) is always added.
- Live value: `Espèces,NITA,AMANA,Virement`.
- Edited in settings.php:23-27; each item is cut to 30 characters.
- Column-length risk: sales.method is VARCHAR(20) and is truncated with mb_substr(…,0,20) (pos.php:493); cash_movements.payment_method is VARCHAR(20); payments.method is VARCHAR(30).

### 8. Idempotency and double-submit protection
- `pay_token($scope)` / `pay_token_take($scope,$t)` (finance.php:66-67): a one-time 32-hex session token per form.
  - Scopes: 'pos' (pos.php:482, 512), "due-sale-ID" and "due-quote-ID" (pos.php:444, 454; quotes.php:171, 190).
- The token is also stored in payments.idem_key, which is UNIQUE, so a replay fails at the DB.
- The amount ≤ due check runs under the FOR UPDATE row lock (finance.php:89-92).
- Invoices: existing-invoice check (pos.php:30) plus UNIQUE sale_id/quote_id.
- Status-guarded UPDATEs (`WHERE … AND status='…'`) are used for cancellations, BSC and refunds.

### 9. Cancellations and refunds
- **Cancellation** (pos.php:404-426): `pos.cancel` permission; a reason is mandatory; the canceller cannot be the author unless super-admin (414); the session must still be open (415).
  - Sale → 'Annulée' plus all its 'Validé' payments → 'Annulé'; or a single payment → 'Annulé' (417-420).
  - Audit and notification. Rows are never deleted.
- **Refunds** (app/modules/finance.php:48-126), route refunds/refund.
  - Off by default: `refunds_on()` requires setting finance.refunds='1' (finance.php:53). That setting is absent in the live DB, so refunds are disabled. Toggle: modules/finance.php:149.
  - request (looked up by receipt_no, amount ≤ remaining refundable, 51-66) → approve/refuse by another person (84-93) → disburse (94-111).
  - Disburse requires an open session, a person other than requester and approver, the same agency, and enough cash. It uses FOR UPDATE on the refund and the payment, assigns RB-…, and writes cash_session_id.
  - Cancel: 112-118. Print: `format=print` (123).

### 10. Invoices and quote payment status
- Invoice creation (pos.php:26-40) needs `invoices.create`; allowed only when the document is payable.
- The view computes paid and pay_status (pos.php:42-58; views/invoice.php:12).
- No code updates quotes.status from a payment: payment status is always computed (quote statuses are QUOTE_STATUSES, bootstrap.php:79).

### 11. Delivery vs payment
- **There is no payment gate on delivery.**
- quotes.php `deliver` (146-162) only requires status 'Prête' and a receiver. If due > 0, it adds audit 'quote.deliver_unpaid' (157), an interaction note (158), and notifications to the agent and to `payments.record` users (159-160).
- dlv_create / dlv_order_sync (deliveries.php:23-58) never check paid.
- A grep for paid/due/payment in app/modules/delivery.php and app/deliveries.php found nothing.

### 12. Receipt, ticket and print approach
- **Receipt**, route `receipt` (pos.php:10-23) with view app/views/receipt.php (17 lines): an HTML thermal ticket.
  - It shows company, receipt_no, date, agency, cashier, customer, item lines or the file total, amount paid, method and reference, change given, paid to date, balance due, and a cancelled banner.
  - Duplicate flag: COUNT of audit_log rows with action='receipt.print' and details=receipt_no (pos.php:18). Every view logs 'receipt.print' (19).
  - Change given is kept only in `$_SESSION['change'][pid]` and is not persisted (pos.php:20, 446, 499). The amount tendered is not stored.
  - Permissions: pos.use, payments.view, payments.record or cash.supervise (11).
- CSS: public/assets/app.css:171 `.thermal{max-width:80mm;…}`; print rules at app.css:217-222 (`.thermal{width:72mm…}`). The print button is in public/assets/print.js.
- Reception queue ticket: views/ticket.php (7 lines), not money-related.
- **There is no PDF library** (no vendor/ or lib/ folder; grep for fpdf/tcpdf/dompdf/mpdf/wkhtml found nothing). Instead, a hand-written PDF generator in app/reporting.php:153-190 (`pdf_txt`, `pdf_doc`, `export_pdf`) produces A4 landscape Helvetica table sections. Used by invoice PDF (pos.php:48-56) and closing report (pos.php:155).
- HTML paper documents:
  - shared header app/views/_doc_head.php (`$dh=['title','no','date','extra']`) and _doc_foot.php;
  - BSC sheet app/views/_bsc_sheet.php, included by cash_voucher.php, A5 landscape or A4 via `@page bsc-a5/bsc-a4` (app.css:1422-1424) and bsc_print.js.
  - Other print views: quote_print.php, delivery_note.php, production_print.php, request_print.php.

### 13. Reusable helpers (signatures)
In app/finance.php:
- `pay_methods(): array` (12)
- `has_finance(): bool` (10), `has_refunds(): bool` (52), `refunds_on(): bool` (53)
- `refunded_sql(string $col,string $on='quote_id'): string` (54)
- `paid_by_sql(string $on): string` (56)
- `paid_sql(string $col,string $on='quote_id'): string` (57)
- `open_session(?int $user=null): ?array` (58)
- `next_doc_number(string $prefix,string $table,string $col): string` (60)
- `pay_token(string $scope): string` (66), `pay_token_take(string $scope,string $t): bool` (67)
- `doc_due(string $kind,int $id,bool $lock=false): ?array` (70)
- `record_payment(string $kind,int $id,int $amount,string $method,string $reference,string $token): int` (84)
- `session_totals(int $sid): array` (101)
- `pay_status(int $total,int $paid): string` (115)
- `money_ok_for_session(array $p): bool` (116)
- `amount_words(int $n): string` (29)
- `cash_out_amount(string $a='m'): string` (8)

In app/fin.php:
- `fin_receivables(int $ag,string $filter=''): array` (50)
- `fin_flows(string $from,string $to,int $ag,string $type=''): array` (65)
- `fin_kpis(string $from,string $to,int $ag): array` (30)
- `fin_controls(int $ag): array` (142)

Others:
- app/frontoffice.php: `quote_totals(array $lines,int $disc): array` (198), `lines_total(array $lines): int` (194), `tax_label(): string` (196), `fin_status(array $qt): string` (180), `quote_load(int $id): ?array` (168)
- app/reporting.php: `export_pdf(string $title,array $sections,string $filename,bool $inline=false,bool $onePage=false): never` (186), `q_accepted(): array` (13), `qmarks(array $a): string` (12)
- app/hr.php: `export_csv(string $title,array $sections,string $filename): never` (187)
- app/bootstrap.php: `q()` (9), `audit(string $a,string $d='',?int $uid=null)` (17), `setting()` (28), `setting_int()` (33), `has_col()` (61), `fcfa()` (78), `in_scope()` (81), `int_post()` (86)
- app/notify.php: `notify(array $users,string $msg,?string $link=null,bool $urgent=false): int` (26), `notify_perm(string $perm,int $agency=0): array` (63)

### 14. Permissions and tests
- Live permission codes: cash.session, cash.supervise, cash.expense_request, cash.expense_approve, cash_exit.* (view/create/validate/disburse/print/adjust/attach), finance.view/export/settings, invoices.create, orders.deliver, payments.record, payments.view, pos.use, pos.discount, pos.cancel, refund.request/approve/disburse.
- Routes in public/index.php:12: pos, receipt, register, transactions, dues, invoice and cash_* go to the pos module; refunds/refund/finance_* go to the finance module.
- Tests touching payments: tests/cash_cases.php (16 matching lines), tests/finance_cases.php (11), tests/frontoffice_cases.php (2). Payments are also mentioned in agent_cases, customer_file_cases, delivery_cases, fin_agent_cases and authz_test.

## Annexe 2 : schéma réel de la base

BMS DB SCHEMA AUDIT (read-only; queries run: SHOW TABLES, SHOW CREATE TABLE, SELECT COUNT(*), GROUP BY on status/method/kind columns, settings keys. No personal data printed.)

1. LIVE TABLES (65): activities, agencies, att_corrections, att_imports, att_punches, att_sheet_lines, att_sheets, attachments, attendance_devices, audit_log, cash_movement_lines, cash_movements, cash_sessions, companies, customers, deliveries, delivery_items, departments, employees, hr_events, hr_leaves, hr_shifts, interactions, inventories, inventory_lines, invoices, machine_events, machines, material_categories, material_request_items, material_requests, materials, notifications, password_resets, payments, permissions, person_phone_history, person_phones, persons, production_events, production_steps, productions, quote_items, quote_versions, quotes, refunds, requests, role_permissions, roles, sale_items, sales, services, settings, stock_*(adjustments, exits, movements, receipt_items, receipts, units), suppliers, task_reports, user_roles, user_sessions, users, visits.
Tables that do NOT exist live: "clients", "orders", "receipts", "sequences"/counters, "migrations"/schema_version, payment_methods, payment_allocations, receipt_sequences, payment_audit_logs, receipt_share_logs. An "order" is a quote whose status is past 'Accepté' (app/bootstrap.php:79 QUOTE_STATUSES; app/reporting.php:4 Q_ORDERS).

2. EXACT ROW COUNTS (COUNT(*)): customers 14 (5 client, 9 prospect), quotes 7 (4 'Brouillon', 3 'Devis envoyé'), quote_items 7, quote_versions 7, invoices 1 (FA-2026-000001), payments 2 (both 'Validé', 'Espèces', receipts RC-2026-000001/2, both sale_id set, quote_id NULL, idem_key 32 chars, legacy_sale_id NULL), refunds 0, sales 2 (pos, Espèces, 'Validée'), sale_items 2, cash_movements 9 (all kind 'depense': 2 Clôturée, 6 Décaissée, 1 Refusée; numbers BSC-2026-00000N; one number NULL), cash_movement_lines 18, cash_sessions 4 (3 Ouverte, 1 Clôturée), agencies 2, companies 1, attachments 3 (kind client), notifications 133, audit_log 798, settings 33, permissions 97, roles 17, role_permissions 257, user_roles 4, requests 31, productions 0, deliveries 0.

3. MONEY STORAGE: every amount is INT(10) UNSIGNED (whole XOF/FCFA, no decimals): quotes.total/subtotal/discount/tax, quote_items.unit_price, quote_versions.*, invoices.subtotal/discount/tax/total, payments.amount, refunds.amount, sales.total/subtotal/discount/tax, sale_items.unit_price, cash_movements.amount/amount_authorized/amount_disbursed, cash_movement_lines.amount, services.unit_price, cash_sessions.opening_float (unsigned). cash_sessions.expected_cash/counted_cash/difference are signed INT(11). Only tax_rate is DECIMAL(5,2) (quotes, quote_versions, invoices, sales). Currency only at companies.currency CHAR(3) DEFAULT 'XOF' (database/schema.sql:2). Exception: stock costs are DECIMAL(14,2) (materials.avg_cost, stock_movements.unit_cost, database/020_stock.sql:15,50).

4. STATUS VALUES: no ENUMs except sales.channel ENUM('pos','quote'). All statuses are VARCHAR with French literals:
- quotes.status VARCHAR(30) DEFAULT 'Brouillon'; values in code: 'Brouillon','Devis envoyé','Accepté','Commande confirmée','En cours','Contrôle','Prête','Livrée','Terminée' (app/bootstrap.php:79) + 'Refusé' (app/reporting.php:6). Payable = index>=2 (q_accepted, app/reporting.php:13; app/finance.php:73).
- payments.status VARCHAR(10) DEFAULT 'Validé' / 'Annulé'.
- sales.status VARCHAR(10) DEFAULT 'Validée' / 'Annulée'.
- refunds.status VARCHAR(12) DEFAULT 'Demandé' / 'Approuvé' / 'Remboursé' (app/finance.php:54, app/modules/finance.php).
- cash_movements.kind 'depense'|'apport'; status VARCHAR(10) DEFAULT 'Demandée' / 'Approuvée','Refusée','Décaissée','Clôturée','Brouillon' (CASH_OUT_DONE app/finance.php:6).
- cash_sessions.status 'Ouverte'/'Clôturée' with open_flag + UNIQUE(user_id,open_flag) = one open session per cashier (database/007_caisse.sql:5-9).
Note: VARCHAR(10) on payments/sales/cash_movements status leaves little room for longer labels.

5. KEY TABLE DEFINITIONS (live SHOW CREATE TABLE)
- customers: id PK, agency_id NOT NULL FK agencies, person_id FK persons (UNIQUE person_id+agency_id), name, phone, kind VARCHAR(10) 'client'/'prospect', email, company, address, notes, owner_id FK users, created_by, created_at, updated_at. (002 + 005 + 014)
- quotes: id, agency_id FK, customer_id NOT NULL FK customers, user_id FK, status, total, number UNIQUE (DV-YYYY-NNNN, app/frontoffice.php:185-186), subtotal, discount, tax_rate, tax, version, request_id FK requests, assigned_to/approved_by FK users, approved_at, sent_at, decided_at, refusal_reason, delivered_to, delivered_at, submitted_at. Index (status,created_at).
- quote_items: quote_id FK, service_id (NO FK to services), label, qty INT, unit_price INT.
- quote_versions: quote_id FK, version (UNIQUE quote_id+version), items TEXT (JSON snapshot), subtotal/discount/total/tax/tax_rate, reason, user_id FK.
- sales: agency_id, user_id, channel, method VARCHAR(20), total, quote_id FK, customer_id FK, cash_session_id FK, subtotal, discount, tax_rate, tax, status, cancel_reason, cancelled_by FK, cancelled_at.
- sale_items: sale_id FK, service_id (no FK), label, qty, unit_price.
- invoices: number UNIQUE (FA-YYYY-NNNNNN), agency_id FK, customer_id FK NULL, sale_id FK UNIQUE, quote_id FK UNIQUE, subtotal, discount, tax_rate, tax, total, user_id, created_at. NO status / paid / due columns: "le statut payé découle uniquement des encaissements" (database/007_caisse.sql:41). One invoice per sale or per quote max.
- payments: receipt_no UNIQUE (RC-YYYY-NNNNNN), agency_id FK, cash_session_id FK NULL, user_id FK, sale_id FK NULL, quote_id FK NULL, method VARCHAR(30) (free text validated against setting), amount, reference VARCHAR(60), idem_key CHAR(32) UNIQUE (anti double-submit), status, cancel_reason, cancelled_by FK, cancelled_at, created_at, legacy_sale_id (migration backfill, database/007_caisse.sql:31-32). No customer_id, no invoice_id, no FK to cash_movements. No CHECK that exactly one of sale_id/quote_id is set.
- refunds: number UNIQUE (RB-), agency_id, payment_id NOT NULL FK payments, amount, reason, status, requested_by/at, decided_by/at, decision_note, method, reference, cash_session_id FK, disbursed_by/at. (database/021_finance.sql:5-12). Feature gated by setting finance.refunds='1' (app/finance.php:53) - that key is NOT among the 33 live settings, so refunds are disabled live.
- cash_movements: parent_id self-FK (026), number UNIQUE (BSC-), cash_session_id FK NULL, agency_id NOT NULL FK, kind, category, amount, amount_authorized, amount_disbursed, payment_method VARCHAR(20), planned_method, payee_account, payment_reference, reason, beneficiary, beneficiary_category, department_id FK, proof, status, user_id, decided_by/at, decision_note, disbursed_by/at, closed_by/at, created_at. Used only for expenses (depense) and cash contributions (apport), not for customer receipts.
- cash_movement_lines: movement_id FK, position (UNIQUE movement_id+position), label, amount.
- cash_sessions: see above; expected/counted/difference computed in session_totals (app/finance.php:102-105) from payments (method) + apports - decaissed depenses in cash.
- attachments: polymorphic nullable FKs quote_id, production_id, movement_id (cash_movements), employee_id, leave_id, correction_id; kind, name, path VARCHAR(80), size, user_id. No payment_id/invoice_id/refund_id column.
- notifications: user_id FK, message VARCHAR(255), link VARCHAR(120), read_at, created_at.
- audit_log: id BIGINT, user_id (no FK), action VARCHAR(60), details VARCHAR(255) free text, ip, created_at; indexes (action,details,created_at),(user_id,created_at). Finance actions logged: payment.record, invoice.create/pdf/view, receipt.print, cash.open/close/disburse, cash.movement_*, sale.pos, finance.export. Payment audit is free text e.g. app/finance.php:97.
- settings: k VARCHAR(60) PK, v VARCHAR(255), updated_at, updated_by. Relevant live values: payment.methods='Espèces,NITA,AMANA,Virement', tax.rate=0, tax.label=TVA, pos.max_discount=10, quotes.max_discount=10, quotes.approval_threshold=500000, quotes.validity_days=30, expense.categories (CSV). cash_exit.self_limit not set (code default 20000, app/finance.php:26).
- roles(id, code UNIQUE, name) 17 rows; permissions(id, code UNIQUE, label, module) 97 rows; role_permissions(role_id,permission_id) PK both FKs; user_roles(user_id,role_id PK, granted_by, created_at) = additional roles; users.role_id = primary role. Finance-related permission codes live: payments.view, payments.record, cash.supervise, cash.session, pos.use, pos.discount, pos.cancel, cash.expense_request, cash.expense_approve, invoices.create, finance.view, finance.export, finance.settings, refund.request, refund.approve, refund.disburse, cash_exit.view/create/validate/disburse/print/attach/adjust, fin_agent.space, orders.deliver, quotes.*, delivery.*.
- agencies(id, company_id FK, code UNIQUE, name, city); companies(id, name, currency).

6. RELATIONS (FK-backed)
customers(agency) <- requests.customer_id <- quotes.request_id; customers <- quotes.customer_id (NOT NULL)
quotes -> quote_items, quote_versions, productions.quote_id, deliveries.quote_id, attachments.quote_id, invoices.quote_id (UNIQUE), payments.quote_id, sales.quote_id
POS: sales(customer_id NULL, cash_session_id) -> sale_items, invoices.sale_id (UNIQUE), payments.sale_id
payments -> cash_sessions (cash_session_id), refunds.payment_id
refunds -> cash_sessions
cash_movements -> cash_sessions, agencies, departments, parent cash_movements; cash_movement_lines; attachments.movement_id
Gaps: payment has no direct link to invoice or customer (customer derived via sale/quote); payment amounts never produce a cash_movements row (cash balance is computed from payments + cash_movements in session_totals); paid/due computed on the fly by paid_sql/doc_due (app/finance.php:56-77). Numbering: no sequence table; next_doc_number() does SELECT MAX(...) ... FOR UPDATE inside a transaction (app/finance.php:60-64), used for RC, FA, BSC, RB, BL, etc.

7. MIGRATIONS LIVE vs FILES
No migration tracking table exists, so verification is by schema/data fingerprint. All structural changes from 002-024 checked are present live (e.g. 005 columns on quotes/customers, 007 payments/invoices/cash_sessions, 010/019/022 cash_movements columns, 012 cash_movement_lines, 014 persons/person_id, 021 refunds, 023 HR tables, 024 user_roles).
IMPORTANT CONTRADICTION to the stated premise "025 and 026 are known NOT applied live": live evidence shows both ARE applied:
- 026 (database/026_complement_sortie.sql:5-10): cash_movements.parent_id + idx_cm_parent + fk_cm_parent exist in live SHOW CREATE TABLE; permission 'cash_exit.adjust' exists. (0 rows have parent_id set.)
- 025 (database/025_departement.sql:5-12): permission 'dept.supervise' (module 'dept') and role 'resp_departement' exist live.
- 4 role_permissions rows reference cash_exit.adjust or dept.supervise.
Either they were applied after the premise was written, or the premise is wrong; caller should re-confirm. Minor drift: 007 seeded payment.methods 'Espèces,Mobile Money,Virement' (database/007_caisse.sql:57); live value is 'Espèces,NITA,AMANA,Virement' (edited via settings).

8. PROPOSED TABLES vs EXISTING
- payments: EXISTS (007). Has receipt_no, idem_key, status/cancel fields, cash_session_id. Creating a new "payments" would collide by name.
- payment_allocations: does NOT exist. Allocation is 1 payment -> 1 sale OR 1 quote via nullable FKs; no split across documents. Partial payments supported (multiple payments per doc, amount <= due check app/finance.php:92).
- receipts: does NOT exist as a table; equivalent = payments.receipt_no (receipt is the payment row; print logged as audit action receipt.print).
- receipt_sequences: does NOT exist; equivalent = next_doc_number() MAX+FOR UPDATE (app/finance.php:60-64). Year reset built into format.
- payment_refunds: equivalent EXISTS = refunds (021), FK payment_id, disabled by setting.
- cash_movements: EXISTS, but semantics = expense vouchers (BSC) and apports with approval workflow; adding customer-payment inflows here would double-count with session_totals which already sums payments (app/finance.php:102-105).
- payment_audit_logs: no dedicated table; equivalent = generic audit_log (free-text details, user_id without FK).
- receipt_share_logs: does NOT exist; searched app/ and public/ for whatsapp/wa.me/share: only CRM contact links (app/views/customer.php:12, app/views/request.php:10) and interaction/channel constants (app/frontoffice.php:6-7). No receipt sharing.
- payment_methods: no table; equivalent = settings 'payment.methods' CSV, read by pay_methods() (app/finance.php:12-16); payments.method stores the label string (VARCHAR(30)); cash_movements.payment_method VARCHAR(20), sales.method VARCHAR(20) - inconsistent widths.

9. REDUNDANCY / RISK FLAGS
- Two "money in" documents: sales.total/method and payments.amount/method both exist for POS; sales.method duplicates payments.method.
- invoices has no status; adding a paid status column would duplicate derived paid_sql logic.
- Introducing payment_methods table would require migrating free-text method strings in payments, sales, refunds, cash_movements (no FK today).
- Introducing receipt_sequences would need to seed from existing MAX(RC-2026-...) to avoid UNIQUE collisions on uq_payments_receipt.
- quote_items/sale_items.service_id have no FK to services.
- audit_log.user_id has no FK; details limited to 255 chars.
- Short VARCHAR(10) status columns (payments, sales, cash_movements) constrain new status labels.

## Annexe 3 : plateforme (routage, RBAC, CSRF, notifications, fichiers, tests)

Shared platform audit of BMS (read-only). All paths are relative to c:\xampp\htdocs\dashboard\workstation\bms. I made no edits. Against the live DB I ran only DESCRIBE/SELECT, and printed no personal data.

## 1. Router and public entry point
- `public/index.php` is the only entry point.
  - Security headers, line 3-4: `X-Frame-Options: DENY`, `nosniff`, and `Content-Security-Policy: default-src 'self'`.
  - The route is `$_GET['r']`, default `dashboard` (line 5).
  - `att_push` is dispatched before CSRF and session checks (line 6). It is the only token-based, no-session route.
  - The CSRF check covers every POST (line 7) and returns 419.
  - `session_guard` runs at line 10. `notif_feed` is a background request: it gets a JSON 401 and does not extend the session (line 9-11).
  - Without a session, only `login`, `forgot` and `reset` can be reached (line 11).
  - `$routes` maps route => module file (lines 12-15). An unknown route gives 404 (line 16). Otherwise it does `require app/modules/{module}.php` (line 17).
- Finance-related routes: `pos`, `receipt`, `register`, `transactions`, `dues`, `cash_voucher(s)`, `cash_exit`, `cash_exit_file`, `invoice` go to pos. `finance*`, `refunds`, `refund`, `fin_agent` go to finance. `cash` and `history` go to direction. `reception`, `ticket`, `deliveries`, `reception_report` go to reception (line 12-15).
- Modules are plain scripts with `if($r==='x'){...}` blocks. They call `view('name',[...])`.
  - `view()` (`app/bootstrap.php:71-75`) extracts the variables, sets `$me=user()`, buffers the view and wraps it in `app/views/layout.php`.
  - `asset()` (`bootstrap.php:77`) adds `?v=filemtime`.

## 2. Bootstrap, auth and session
- `app/bootstrap.php:3`: the config is `getenv('BMS_CONFIG') ?: config.php`. Tests use this.
- Line 4-6: cookies are httponly, SameSite=Lax, secure=config https, `use_strict_mode`.
- Line 7: PDO with exceptions, FETCH_ASSOC, no emulated prepares.
- Helpers:
  - `q()` (9), `e()` (10), `post()` / `get()` (11-12, trimmed strings).
  - `go($r)` (13) does `Location: ?r=$r` and exits.
  - `flash($m)` (14) sets `$_SESSION['flash']`. It is shown once in `layout.php:83`.
  - `int_post` (86).
- `user()` (20-26) joins `users`, `roles` and `agencies`, keeps only `active=1`, and caches the result.
- `uid()` is in `app/frontoffice.php:9`.
- Login is in `app/modules/auth.php:63-75`.
  - Lockout counts `login.failed` rows in `audit_log` (settings `security.max_fails` / `security.lock_minutes`).
  - It uses `password_verify`, then `session_regenerate_id`, then `session_track`.
- Sessions are tracked in DB table `user_sessions` (sid = sha256 of session_id):
  - `session_track` / `session_close` / `session_guard` / `end_user_sessions` at `bootstrap.php:102-124`.
  - Idle timeout setting is `security.session_idle` (default 30). Sessions can also be revoked.
- Password reset (`app/password.php:25-39`, `auth.php:36-58`):
  - One-time token, `bin2hex(random_bytes(32))`. Only its sha256 is stored in `password_resets`, with an expiry (`security.reset_minutes`).
  - The link is built with `app_url()` (`password.php:10-14`).
  - Mail is only sent if `mail.enabled`=1 (`send_mail`, `password.php:17-23`).

## 3. RBAC
- Schema:
  - `permissions(id, code UNIQUE varchar50, label, module varchar30 default 'core')`
  - `role_permissions(role_id, permission_id)` with a composite PK
  - `roles(id, code UNIQUE, name)`
  - `user_roles`: extra roles, migration 024. It has 4 rows live.
- Functions in `app/bootstrap.php`:
  - `role_perms($roleId)` (37-45) drops a permission whose module is toggled off. `module_on` (35) reads `TOGGLE_MODULES` (34): pos, quotes, services, crm, reception, production.
  - `user_role_ids` (49-53) and `user_perms` (55) give the union of the primary role and the extra roles.
  - `role_of_user_sql` (57).
  - `can($perm)` (58).
  - `need(...$perms)` (65-69) passes if ANY of the permissions is held. Otherwise it writes `audit('access.denied', "r [perms]")` and returns 403 'Accès refusé'.
  - `is_super()` (70).
  - `in_scope($col)` (81) gives agency scoping unless super_admin or `scope.all`.
  - `scope_all()` / `rep_agency()` are at `app/reporting.php:14-16`.
- Recipients by permission: `users_with($perm,$agency)` (`app/frontoffice.php:14-18`). Other money helper: `see_amounts()` (`frontoffice.php:11`).
- How roles get permissions:
  - Through migrations, with `INSERT IGNORE INTO permissions(code,label,module)` plus `INSERT IGNORE INTO role_permissions ... SELECT` that copies from an existing permission. Example: `database/026_complement_sortie.sql:7-10`. The down migration deletes `role_permissions` then `permissions` (026_down).
  - Through the UI at `app/modules/roles.php`, which needs `roles.manage` (line 2):
    - super_admin is locked (line 13).
    - A user cannot edit a role they hold (line 27).
    - A user can only grant permissions they hold (line 28).
- Live DB has 97 permissions and 17 roles: super_admin, directeur, commercial, caissier, production, graphiste, operateur, magasinier, finance, rh, editeur, accueil, resp_accueil, agent_commercial, agent_financier, agent_rh, resp_departement.

Live holders of permission codes related to cash, payments, reception, POS and finance (module in brackets):

| Permission | Holders |
|---|---|
| audit.view [core] | super_admin, directeur |
| cash.expense_approve [pos] | super_admin, finance |
| cash.expense_request [pos] | super_admin, caissier |
| cash.session [pos] | super_admin, caissier |
| cash.supervise [pos] | super_admin, directeur, finance |
| cash_exit.adjust | super_admin, finance |
| cash_exit.attach | super_admin, caissier, finance, accueil, resp_accueil, agent_financier |
| cash_exit.create | super_admin, caissier, accueil, resp_accueil, agent_financier |
| cash_exit.disburse | super_admin, caissier |
| cash_exit.print | super_admin, directeur, caissier, finance, agent_financier |
| cash_exit.validate | super_admin, finance |
| cash_exit.view | super_admin, directeur, finance, agent_financier |
| finance.export / finance.view | super_admin, directeur, finance |
| finance.settings | super_admin, finance |
| fin_agent.space | agent_financier only |
| invoices.create | super_admin, caissier, finance |
| orders.deliver [quotes] | super_admin, resp_accueil |
| payments.record | super_admin, caissier |
| payments.view | super_admin, directeur, caissier, finance, agent_financier |
| pos.cancel | super_admin, finance |
| pos.discount | super_admin |
| pos.use | super_admin, directeur, commercial, caissier |
| quotes.approve | super_admin, commercial |
| quotes.discount | super_admin, commercial, agent_commercial |
| quotes.manage | super_admin, directeur, commercial, agent_commercial |
| quotes.view_all | super_admin, directeur, commercial |
| reception.queue [reception] | super_admin, accueil, resp_accueil |
| reception.supervise | super_admin, directeur, resp_accueil |
| refund.approve / refund.request | super_admin, finance |
| refund.disburse | NO role |
| reports.view / reports.export | super_admin, directeur, commercial |
| scope.all | super_admin, directeur |
| tracking.view [crm] | super_admin, directeur, commercial, caissier, accueil, resp_accueil |

There is no permission code named `receipt.*` or `reception.pay`. The `receipt` route needs one of `pos.use`, `payments.view`, `payments.record` or `cash.supervise` (`app/modules/pos.php:11`).

## 4. What reception can collect today
Nothing.
- Live `accueil` holds: cash_exit.attach, cash_exit.create, crm.create, crm.view, delivery.view, reception.queue, requests.create, stock_exit.create, tracking.view.
- Live `resp_accueil` holds those plus: delivery.confirm, delivery.create, delivery.validate, orders.deliver, reception.supervise, requests.assign, requests.view_all.
- Neither has `payments.record`, `cash.session`, `pos.use` or `payments.view`.
- All payment entry goes through `record_payment()` (`app/finance.php:84-99`):
  - It requires an open `cash_sessions` row for the user (`open_session`, line 58). It throws 'Ouvrez votre caisse...'.
  - The method must be in `pay_methods()` (lines 12-16, setting `payment.methods`). A non-cash method needs a reference.
  - It checks `amount <= due` (`doc_due`), numbers the receipt `RC-YYYY-NNNNNN` (`next_doc_number`, line 60-64), inserts into `payments`, and audits `payment.record`.
- Callers of `record_payment`: `dues` (`pos.php:439-446`, needs `payments.record`), the POS sale (`pos.php:496`) and quote 'pay' (`app/modules/quotes.php:169-173`, needs `payments.record`).
- Idempotency: `pay_token` / `pay_token_take` (`finance.php:66-67`), a one-time token per form, kept in the session.
- Reception only sees order balances: `deliveries` (`reception.php:31-36`) shows 'Reste dû' only if `see_amounts()`, which `accueil` does not have.
- Reception can start cash-exit vouchers (BSC) via the bons tiles (`reception.php:117-118`, `cash_exit.create`). That is a cash outflow request, not a collection.

## 5. CSRF
- `csrf()` (`bootstrap.php:15`): `$_SESSION['csrf']`, 32 random bytes as hex.
- `field()` (16) prints `<input type="hidden" name="csrf">`.
- The check is global for every POST, at `public/index.php:7` (`hash_equals`, 419). Modules never check it themselves.
- `att_push` runs before this check.

## 6. Audit
- `audit($action,$details='',$uid=null)` (`bootstrap.php:17-19`) inserts into `audit_log`. Details are truncated to 255 characters. It records the IP.
- `audit_log` columns: id bigint, user_id NULL, action varchar60, details varchar255, ip varchar45, created_at. It has 798 rows live.
- Viewer: route `audit` goes to the dashboard module (`app/modules/dashboard.php:13-14`), needs `audit.view`, 50 per page.
- Personal history: `history` (`app/modules/direction.php:6-8`), gated by `can_view_history()` (`bootstrap.php:64`).

## 7. Notifications
- `notifications` table: id, user_id, message varchar255, link varchar120, read_at, created_at. It has 133 rows live.
- `notify(array $users,$msg,$link=null,$urgent=false)` (`app/notify.php:26-51`):
  - It drops self and duplicate ids, and keeps only active users (line 34).
  - The link must be an internal route matching `/^[a-z_]+(&...)?$/` (line 31).
  - Urgent notifications get the prefix `Urgent · ` (line 20).
  - Dedup: the notification is skipped if the recipient's LAST notification within `NOTIF_DEDUP_MINUTES`=10 is unread and has the same message and link (lines 22, 38-39).
  - Inside a transaction it rethrows, otherwise it only logs (44-48).
- `notify_perm($perm,$agency=0)` (63) wraps `users_with`. `notify_dept` is at lines 57-61.
- `NOTIF_CATEGORIES` maps link routes to filter categories (6-15). 'caisse' covers cash_exit, cash_voucher(s), register, cash, refund(s), fin_agent, finance, transactions, dues, receipt, invoice.
- UI: `app/modules/notifications.php` (routes notifications, notif_feed, notif_open; 30 per page, line 39-42). The bell is in `public/assets/notif.js`, loaded from `layout.php:80`.

## 8. Settings
- `settings(k varchar60 PK, v varchar255, updated_at, updated_by)`.
- `setting($k,$def)` (`bootstrap.php:28-32`) is cached for the request and returns the default if the table is missing. `setting_int($k,$def,$min,$max)` is at line 33.
- `save_setting($k,$v)` is defined only inside `app/modules/settings.php:3-8`, after `need('settings.manage','modules.manage','security.manage')` (line 2). It upserts and audits `setting.update`.
- Other modules upsert directly with the same SQL: `app/fin.php:170`, `app/modules/finance.php:149`, `app/modules/hr.php:413`.
- Live keys: company.*, expense.categories, machines.categories, mail.enabled, mail.from, module.{crm,pos,production,quotes,reception,services}, payment.methods, persons.lookup_per_minute, pos.max_discount, production.steps, production.work_types, quotes.approval_threshold/max_discount/validity_days, security.lock_minutes/max_fails/pw_min/reset_minutes/session_idle, tax.label, tax.rate.

## 9. File storage and uploads
- Storage is `storage/attachments` (`storage_dir()`, `app/production.php:17`). It sits outside the web root (`-t public`). `storage/.htaccess` contains `Require all denied`.
- `attachment_store()` (`production.php:64-82`):
  - Allowed extensions are `ATTACH_EXT` (line 15): pdf, png, jpg, jpeg, gif, svg, ai, eps, cdr, dxf, dwg, psd, tif, tiff, zip. Maximum size is 20 MB (line 16).
  - Files get a random 32-hex name. The original name is sanitised.
  - One `attachments` table holds everything (quote_id, production_id, movement_id, employee_id, leave_id, correction_id, expires_on, kind, name, path, size, user_id). Uploads are audited.
- Serving is always through an authenticated route that checks permissions, then `readfile` as octet-stream with Content-Disposition attachment, plus an audit entry:
  - `attachment` (`app/modules/production.php:8-27`, uses `attachment_allowed()` at `production.php:57-62`). It returns 404 when access is refused.
  - `cash_exit_file` (`pos.php:184-193`, scoped to cash movements the user can see).
  - `hr_file` (`app/modules/hr.php:167-176`).
- There are no signed or token download links. The only token-based access is password reset (a hashed one-time token) and `att_push`.
  - `att_push` (`app/modules/att_api.php:1-21`): POST JSON only, `X-Device-Serial` plus a Bearer / `X-Device-Token`. The token is checked against a sha256 hash in `attendance_devices`, with an optional IP pin, and failures are audited.

## 10. CSP and front-end conventions
- `default-src 'self'` (`public/index.php:4`) blocks inline script and inline style.
- A grep found 0 inline `<script>` without `src`, 0 `style="` and 0 `onclick` / `onchange` / `onsubmit` in `app/views`.
- Scripts are always loaded as `<script src="<?=e(asset('x.js'))?>" defer>`.
- `public/assets/`: app.css, stack.js, period.js, notif.js, forms.js, cash_form.js, cx_preview.js, bp_*.js, quote.js, requests.js, stock_form.js, phone.js, print.js, home_search.js, login.js, bsc_print.js.
- `stack.js` (lines 1-17) turns `table.dp-stack` into labelled cards on narrow screens (data-l attributes). It is used by cash_vouchers, delivery_notes, dept and stock_exits.
- Pages use `data-*` hooks (for example `data-bulk` in `views/requests.php:45`).

## 11. Layout and navigation
- `app/views/layout.php`: the menu array is at lines 4-13, with groups:
  - '' (dashboard, Accueil `reception`, CRM, requests, quotes, deliveries, history)
  - 'Caisse' (line 8): fin_agent, pos, register, dues (`payments.record`), refunds, cash_vouchers, transactions
  - 'Production', 'Ressources humaines'
  - 'Pilotage' (line 11): direction, finance 'Espace financier' (`module_on('pos')&&can('finance.view')`), commercial, reports, cash 'Supervision caisses' (`cash.supervise`), reception_report
  - 'Gestion', 'Administration'
- Route aliases for the active entry are at line 2. Icons are at line 50. Breadcrumbs are at line 77.
- Finance sub-navigation:
  - `fin_nav()` (`app/fin.php:177-183`): finance, finance_revenue, finance_flows, finance_receivables, finance_expenses, cash, cash_vouchers, refunds, finance_reports, finance_controls, finance_settings, each filtered by permission.
  - It is rendered by `app/views/_fin_nav.php:1-3` (`$nav` passed in; groups refund to refunds and cash_exit to cash_vouchers).
- Similar sub-navs: `hr_nav()` (`app/hr.php:193`) with `_hr_nav.php`, and `stock_nav()` (`app/stock.php:47`) with `_stock_nav.php`.

## 12. Periods, export and pagination
- `request_periods()` (`app/frontoffice.php:157-159`): today, 7d, 30d, month, lastmonth, each as [from, to, label].
  - Pattern used by modules: `if(isset($_GET['period']) && get('period')!=='custom') [$from,$to]=request_periods()[get('period')]??['',''];` (`pos.php:359`, `requests.php:181`, `stock_requests.php:130`, `delivery.php:134`).
  - Views use it together with `period.js` (`views/cash_vouchers.php:9,110`).
- `rep_period()` (`app/reporting.php:17-23`, from/to/pfrom/pto) and `fin_period()` (`app/fin.php:14-19`, prev or N-1) are used for reports.
- `export_csv($title,$sections,$filename)` (`app/hr.php:187-192`): `;` separator, UTF-8 BOM, and values starting with = + - @ are prefixed with `'` to block formula injection. Sections have the shape `['title','head','rows']`.
  - Also available: `export_xlsx` (`reporting.php:127`) and `export_pdf` (`reporting.php:186`).
  - Used at `pos.php:389,393`, `requests.php:203`, `delivery.php:151`, `stock_requests.php:167,171`, `dept.php:101`.
- Pagination is done by hand, not with a shared helper. The pattern is COUNT, then `$per`, `$page=max(1,min(get('page'),pages))`, then `LIMIT $per OFFSET ...`:
  - `dashboard.php:13-14` (audit, 50), `direction.php:6-8` (50), `notifications.php:39-42` (30), `requests.php:209-210` (param `p`).
  - Prev/next links are built in the view with `http_build_query` (`views/audit.php:9-10`, `views/notifications.php:27`).

## 13. Test harness (`tests/authz_test.php`)
- Builds `<dbname>_test` (`bms_test`): DROP and CREATE (lines 11-14).
- `run_sql` splits files on `;\n` and strips `--` comments (line 15). `ok($cond,$label)` is at line 17.
- Migrations (lines 19-69):
  - `schema.sql`, then 002, then each migration from 003 to 026 is run up, down, up. 003 is checked by table count.
  - From 018 on, the check is `$snap()`: SHOW CREATE TABLE of every table with AUTO_INCREMENT stripped (line 30). It asserts that `_down` restores the schema exactly.
  - Permission migrations also assert permission and role_permissions counts (025 at line 66-67, 026 at line 68-69).
  - A new 027 would follow the same pattern after line 69.
- Seed data (lines 71-78): a second agency, then users created per role with `$mk(email,roleCode,agency)` and password 'MotDePasse-Test-123'.
- Line 80-85: writes a temporary config.php, starts `php -S 127.0.0.1:18765 -t public` with `BMS_CONFIG`, and cleans up on shutdown (drops the DB unless `--keep`).
- `final class Client` (lines 89-113): curl with a cookie jar.
  - `req($r,$post,$csrf=true)` adds csrf automatically. `->code`, `->body`, `->loc` (the redirect route).
  - Also `login()`, `page()` and `upload()` (multipart).
- `$as[...]` holds logged-in clients (line 115). `$db($sql,$p)` and `$audited($action,$like)` are at lines 116-117.
- Case files are plain PHP included in order (lines 215-248) and reuse shared variables:
  - `$P($who,$page,$post)` (`tests/frontoffice_cases.php:7`) loads the page, then posts.
  - `$st` (`tests/cash_self_limit_cases.php:5`).
  - The header comment of each file says what it depends on (`tests/cash_adjust_cases.php:1-3`).
- The end checks `server.log` for PHP warnings and notices (the openssl warning is filtered) and prints pass/fail counts (lines 249-252).
- Count: I did not run the suite, because it creates `bms_test`. There are 1259 `ok(` calls in the source; loops add more at runtime. Memory recorded 1273 runtime checks on 2026-12-24, and I could not verify the ~1659 figure.

## 14. WhatsApp
- Only `wa.me` links: `app/views/customer.php:12-13,26` and `app/views/request.php:10,32`. They use `href="https://wa.me/<digits>"` from `phone_normalize()` without the `+`.
- WhatsApp also appears as labels in `INTERACTION_KINDS` / `CHANNELS` (`app/frontoffice.php:6-7`) and `PHONE_LABELS` (`app/phones.php:8`).
- There is no WhatsApp API integration anywhere in app, public, tests, database or docs (grep for 'wa.me' / 'whatsapp', case-insensitive).
---

# Journal d'avancement

## Phases B et C (31/12/2026) : schéma et service central d'encaissement

**Migration** `database/027_recus.sql` (retour : `027_recus_down.sql`). Elle n'est **pas appliquée sur la base réelle**.
- Elle crée trois tables :
  - `doc_sequences` : numérotation atomique ;
  - `receipts` : en-tête du reçu, avec les données figées à l'émission ;
  - `receipt_shares` : liens de partage, préparés pour la phase G.
- Elle ajoute la colonne `payments.receipt_id`.
- Elle crée deux permissions :
  - `payments.collect_limited`, accordée à `accueil` et `resp_accueil` ;
  - `receipts.share`, accordée aux rôles qui encaissent.
- `refund.disburse` est accordée aux rôles qui tiennent une caisse. L'activation des remboursements reste le réglage audité de Finance.

**Service** (dans `app/finance.php`) :
- `receipt_collect()` : contrôles côté serveur, puis écriture du reçu et d'une ligne `payments` par moyen de paiement ;
- `next_seq_number()` : numéro BMS-REC-AAAA-NNNNNN ;
- `pay_splits_post()` : lecture des lignes de paiement d'un formulaire ;
- `can_collect()` / `collect_limit()` : droit d'encaisser et plafond Accueil ;
- `audit_denied_later()` : un refus reste journalisé même après l'annulation de la transaction ;
- `doc_due()` : quand il verrouille le document, il relit les paiements par une lecture verrouillante, ce qui empêche un double paiement simultané.

**Parcours raccordés** : vente POS (plusieurs moyens, monnaie rendue figée), soldes à encaisser (`dues`), dossier client (`quote`, action `pay`).
- Sans la migration 027, l'ancien parcours RC reste utilisé tel quel.

**Accueil** :
- encaisse avec sa propre caisse ;
- le cumul des encaissements d'un dossier est plafonné. Le plafond (20 000 par défaut) se règle dans Paramètres, et sa modification est journalisée ;
- ne consulte que les reçus qu'il a émis.

**Reçu** (`app/views/receipt.php`) :
- les lignes par moyen de paiement ;
- le montant déjà payé avant le reçu et le reste dû ;
- la somme en toutes lettres ;
- les mentions DUPLICATA et annulation partielle.

**Fichiers modifiés** :
- `app/finance.php`, `app/modules/pos.php`, `app/modules/quotes.php`, `app/modules/settings.php` ;
- vues `receipt.php`, `dues.php`, `register.php`, `layout.php`, `quote.php`, `settings.php` ;
- tests : `tests/receipts_cases.php` (nouveau), `authz_test.php`, `cash_cases.php`, `finance_cases.php`, `frontoffice_cases.php`.

**Tests** : 1699 réussis, 0 échec. Ils couvrent :
- la migration aller, retour et réapplication ;
- l'encaissement intégral, l'acompte, plusieurs moyens et la monnaie rendue ;
- le double envoi, la numérotation simultanée et le plafond Accueil ;
- la caisse clôturée et la permission refusée ;
- l'annulation partielle, le rapprochement avec la caisse et le fonctionnement sans 027.

**Restent** :
- D/E : écrans du module, impression A4 sur le modèle du carnet papier, saisie multi-moyens dans les formulaires ;
- F : annulation et remboursement depuis le reçu ;
- G : partage WhatsApp ;
- H : tableau de bord, rapports et notifications ;
- I : correction des montants « payé » calculés sans déduire les remboursements.

## Phases D et E (31/12/2026) : écrans, ticket 80 mm et feuille A4

Écrans livrés (actifs seulement quand la migration 027 est appliquée ; sinon « mise à jour de la base requise ») :
- **Reçus et encaissements** (`?r=receipts`) :
  - synthèse : encaissé aujourd'hui et ce mois, dossiers non soldés, remboursements du mois ;
  - recherche par n° de reçu, client, téléphone, dossier ou référence ;
  - filtres par moyen, caissier, période et statut ; pagination côté serveur ;
  - export CSV journalisé, réservé à la supervision (`cash.supervise`, `finance.view`). Les autres utilisateurs ne voient que leurs propres reçus.
- **Nouvel encaissement** (`?r=receipt_new`), en trois étapes :
  1. recherche du client (nom ou téléphone ; un n° DV mène directement au dossier) ;
  2. choix d'un dossier accepté ou d'une vente validée ;
  3. montants et saisie : jusqu'à 3 moyens, références, espèces remises, monnaie rendue calculée en direct, observation. Le formulaire est protégé contre le double envoi.
- **Reçu** (`?r=receipt`) : choix « Ticket 80 mm | Feuille A4 ».
  - La feuille A4 reprend le carnet papier : en-tête de l'agence, n° en rouge, Quantités / Désignations / Prix unitaire / Montant, TOTAL, « Arrêté le présent reçu à la somme de… », signature.
  - Elle ajoute le tableau des moyens, le déjà payé, l'encaissé et le reste dû.
  - Le PDF s'obtient par « Imprimer », puis « Enregistrer au format PDF ». Chaque format tient sur une seule page (vérifié en PDF).

Corrections issues de la revue indépendante (8 constats confirmés, tous corrigés et revérifiés) :
- **Lignes annulées** : « Total payé » et « Reste dû » excluent désormais les lignes annulées. La feuille A4 indique « Dont annulé ». « Encaisser le solde » dépend du solde actuel du document.
- **« Dossiers non soldés »** (filtre et synthèse) : ils utilisent le solde actuel du document, comptent chaque document une seule fois et ne reprennent plus le reste dû figé au moment du reçu. Le CSV donne les deux soldes : après le reçu et actuel.
- **DUPLICATA** : seule l'impression (« Imprimer », `&print=1`) est comptée et journalisée. L'aperçu (redirection après encaissement, changement de format, rechargement) n'est pas compté et ne s'imprime pas : seule une note s'imprime. Limite connue : recharger une page `&print=1` ou annuler la boîte d'impression compte quand même une impression, comme pour les bons de sortie de caisse.
- **Droits** :
  - la consultation d'un reçu est ouverte à `finance.view` ;
  - nouvelle fonction `receipt_own_only()`, partagée par la route du reçu et la liste « Reçus précédents » ;
  - le lien « Tous les reçus » n'apparaît qu'aux profils autorisés.
- **Saisie** : la ligne 1 n'est plus obligatoire côté navigateur (paiement entièrement par Mobile Money). Le serveur refuse toujours une saisie vide.
- **Feuille A4** : une référence longue passe à la ligne.
- **Moteur financier** : les alias internes de `refunded_sql()` sont renommés (`rfx`, `rpx`). La fonction peut ainsi s'insérer dans une requête dont l'alias extérieur est `r`, sans changement pour les autres appels.

**Tests** : 1725 réussis, 0 échec. Nouveaux cas :
- aperçu non compté, puis première impression originale, puis DUPLICATA ;
- soldes d'un reçu partiellement annulé ;
- dossier soldé par un second reçu, synthèse comptée par dossier.

**Base réelle `bms`** (vérifiée le 31/12/2026 à 15 h 30, après accord du propriétaire) : la migration 027 y était **déjà appliquée**, depuis 13 h 01 (tables créées à 13:01:31), sans passer par cette procédure ni par une sauvegarde préalable. Elle a vraisemblablement été importée à la main. Contrôle effectué :
- tables, colonne `payments.receipt_id`, index et clés étrangères conformes à `027_recus.sql` ;
- droits des rôles identiques à ce que la migration produit : `payments.collect_limited` pour accueil et resp_accueil, `receipts.share` pour accueil, caissier, resp_accueil et super_admin, `refund.disburse` pour caissier et super_admin ;
- libellés correctement encodés en UTF-8 ; aucun reçu encore émis ; application en ligne sans erreur PHP.

Aucune modification n'a été nécessaire. Sauvegarde prise après contrôle : `C:\xampp\bms_backups\bms-apres-027-20261231-152957.sql`.

## Phase G : partage WhatsApp d'un reçu (31/12/2026)

**Principe.** Le reçu n'est pas envoyé par BMS. BMS crée un **lien de consultation à durée limitée**, puis ouvre WhatsApp (application ou WhatsApp Web) avec un message prérempli. C'est l'utilisateur qui choisit d'envoyer ce message. BMS ne sait ni si le message est parti, ni s'il a été lu, et l'écran comme le journal le disent.

**Sur la page du reçu** (`?r=receipt&rid=…`), le panneau « Partager avec le client » est réservé à la permission `receipts.share` (RBAC existant, aucun nom de rôle) :
- « Créer un lien de partage » : refusé pour un encaissement entièrement annulé ;
- « Ouvrir WhatsApp » : le destinataire est le numéro de la fiche client. Sans numéro valide, WhatsApp demande de le choisir ;
- « Copier le lien » (`share.js`, sans script en ligne) ;
- liste des liens : créé par, expiration, nombre de consultations, état (Actif, Expiré, Révoqué), et « Révoquer » pour un lien actif.

**Sécurité.**
- Le jeton compte 64 caractères hexadécimaux (`random_bytes(32)`).
- Seule son empreinte SHA-256 est enregistrée (`receipt_shares.token_hash`). Le jeton en clair n'existe que dans la session de l'utilisateur qui l'a créé, pour afficher le lien.
- Durée de validité réglable dans Paramètres (`receipts.share_hours`, de 1 à 720 h, 72 h par défaut).
- La création et la révocation appliquent le périmètre d'agence et, pour un profil limité à ses propres reçus, l'auteur du reçu. Elles exigent une requête POST avec le jeton CSRF.

**Page publique** (`?r=receipt_public&t=…`) :
- sans session, en lecture seule et en GET uniquement ;
- même feuille A4 que le reçu interne, avec le téléphone du client masqué, et « Imprimer ou enregistrer en PDF » par le navigateur ;
- en-têtes `Cache-Control: no-store`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex` ;
- un jeton inconnu, expiré ou révoqué reçoit la même réponse 404 « Lien invalide ou expiré » ;
- au-delà de 20 refus en 15 minutes depuis une même adresse, les jetons invalides sont bloqués (429) ;
- un bandeau signale un encaissement annulé ou partiellement annulé.

**Journal :**
- `receipt.share` : « lien créé ; envoi non confirmé » ;
- `receipt.share_revoke` ;
- `receipt.public_view` : chaque consultation, également comptée dans `views` et `last_view_at` (sauf les aperçus automatiques, marqués « aperçu automatique ») ;
- `receipt.public_denied` : refus, avec l'adresse IP ;
- `setting.update` pour la durée de validité.

Une consultation est enregistrée comme une consultation, jamais comme une confirmation de réception.

**Code** :
- `finance.php` : `receipt_pay_row()` et `receipt_sheet_data()`, partagés entre la page interne et la page publique (aucune duplication du calcul des soldes), plus `receipt_share_create()`, `receipt_share_find()`, `share_hours()`, `phone_mask()` et `wa_link()` ;
- route `receipt_share` (module receipts) ;
- `modules/receipt_public.php` et `views/receipt_public.php`, appelés dans `public/index.php` avant le contrôle de session.

Aucune nouvelle table : `receipt_shares` existe depuis la migration 027.

**Revue indépendante** (2 relecteurs : sécurité, exactitude). Corrections apportées :
- la page publique n’ouvre plus de session et ne dépose aucun cookie ;
- la limite de 20 refus ne bloque que les jetons invalides : un lien valable reste servi, même derrière une adresse partagée par un opérateur mobile ;
- les robots d’aperçu (WhatsApp, réseaux sociaux) ne sont plus comptés comme des ouvertures. La colonne s’appelle « Ouvertures du lien », avec une note : une ouverture ne prouve pas la lecture ;
- un reçu annulé n’affiche plus le message WhatsApp prérempli, même si un lien était actif ; ce lien reste révocable ;
- les jetons en clair gardés en session sont purgés dès que leur lien expire ou est révoqué ;
- correction du libellé du bouton « Copier le lien ».

**Tests** : 1742 réussis, 0 échec. Nouveaux cas :
- création et journalisation du lien ;
- jeton jamais stocké en clair ;
- page publique sans menu ni formulaire ;
- en-têtes de la page publique, sans cookie ;
- aperçu automatique non compté ;
- reçu annulé ayant un lien actif ;
- consultations comptées ;
- jeton inconnu, lien expiré, lien révoqué ;
- permission et méthode ;
- blocage après des refus répétés ;
- réglage de la validité ;
- avant 027, aucun lien public.

Contrôle visuel sur une base d'essai, à 1280 et 390 px. À l'impression, la page publique tient sur une seule page A4.

## Phase F : annulation et remboursement depuis le reçu (01/01/2027)

**Sur la page du reçu**, le panneau « Annulation et remboursement » est visible avec `pos.cancel` ou une permission `refund.*` (RBAC existant, aucun nom de rôle, aucune permission nouvelle). Il affiche :
- chaque ligne de paiement, avec son montant, le remboursement déjà engagé, l'état de sa session de caisse et son état (Validé, ou Annulé avec le motif, la personne et la date) ;
- les remboursements liés au reçu, avec leur lien vers la fiche du remboursement.

**Annuler** (`?r=receipt_cancel`, POST, permission `pos.cancel`) :
- on choisit une ou plusieurs lignes du reçu et on donne un motif obligatoire ;
- l'annulation est faite par une autre personne que l'auteur, sauf le super-administrateur ;
- la session de caisse doit être ouverte ;
- une ligne qui porte un remboursement demandé, validé ou versé ne peut plus être annulée ;
- pour un reçu de vente comptoir, l'annulation se fait sur la vente (historique des transactions), qui annule aussi ses encaissements. C'est la règle qui existait déjà.

Les lignes passent à « Annulé ». Rien n'est supprimé et le reçu reste consultable, marqué annulé ou partiellement annulé. Lorsqu'un reçu n'a plus aucune ligne valide, ses liens de partage sont révoqués dans la même transaction (journal `receipt.share_revoke`). L'annulation est journalisée sous `payment.cancel`, l'action déjà suivie par la Direction, et l'auteur ainsi que la supervision de caisse sont prévenus.

**Rembourser** (`?r=receipt_refund`, POST, permission `refund.request`) :
- les remboursements doivent être activés (paramètre financier existant) ;
- on choisit la ligne, le montant (au plus le reste remboursable) et un motif ;
- la demande suit le circuit existant : validation par une autre personne, puis versement par un caissier depuis une caisse ouverte, avec une pièce RB.

Une annulation n'est possible que tant que la session de caisse est ouverte. Après la clôture, rendre de l'argent au client passe par un remboursement.

**Moteur unique**, dans `app/finance.php` :
- `payments_cancel()` est désormais utilisé aussi par l'historique des transactions. Ses contrôles sont relus sous verrou dans la transaction ;
- `refund_request()` et `refundable()` sont utilisés aussi par la page des remboursements. La demande verrouille la ligne, si bien que deux demandes simultanées ne peuvent pas dépasser le montant encaissé.

Les messages et règles existants sont inchangés. S'y ajoute un refus nouveau : on ne peut plus annuler un encaissement qui porte un remboursement engagé. Auparavant, le client pouvait être remboursé deux fois.

**Base réelle** : aucune modification. Les remboursements y sont **désactivés** (`finance.refunds` absent). Ils s'activent par Finance dans les paramètres financiers, et cette activation est journalisée.

**Tests** : nouveaux cas dans `tests/receipts_cases.php` :
- permission et méthode contrôlées ;
- motif obligatoire ;
- ligne étrangère au reçu refusée ;
- annulation partielle, avec le solde du dossier recalculé ;
- remboursements désactivés ;
- montant excessif, ligne annulée et motif manquant refusés ;
- demande, validation puis versement, avec le solde du dossier diminué ;
- annulation refusée sur une ligne portant un remboursement ;
- séparation des tâches ;
- annulation totale avec révocation des liens ;
- reçu de vente comptoir renvoyé à l'annulation de la vente.

**Revue indépendante de la phase F** (2 relecteurs : intégrité des montants et concurrence, autorisations et écrans). Corrections apportées :
- l'annulation d'une vente relit ses encaissements sous le verrou de la vente : un encaissement enregistré entre-temps n'est plus laissé valide sur une vente annulée ;
- les sessions de caisse sont verrouillées en une seule requête, par identifiant croissant, ce qui évite l'interblocage entre deux annulations ;
- la clôture de caisse calcule l'attendu sous le verrou de la session : une annulation simultanée ne fausse plus l'écart enregistré ;
- la création d'un lien de partage se fait sous le verrou des lignes du reçu : aucun lien ne peut être créé sur un reçu annulé au même moment ;
- sur le reçu :
  - les remboursements ne sont des liens que pour ceux qui peuvent ouvrir la fiche ;
  - l'invitation « Utilisez le remboursement » n'apparaît plus quand les remboursements sont désactivés ;
  - le montant maximal suit la ligne choisie ;
- dans l'historique des transactions, le formulaire « Annuler » n'est plus proposé quand le serveur le refuserait. La raison s'affiche à la place : votre propre opération, caisse clôturée ou remboursement engagé.

**Tests** : 1758 réussis, 0 échec.

## Gestion de caisse (`?r=register`) : remboursements, annulations et supervision (01/01/2027)

Écran mis à jour sans nouvelle table, sans nouvelle route et sans deuxième circuit : il réutilise `session_totals()`, la route `refund` (`action=disburse`) et les permissions existantes.

**Ma caisse (caissier avec une session ouverte)**
- 4 indicateurs :
  - Encaissé ;
  - Espèces attendues, avec seulement les termes non nuls du calcul ;
  - Sorties décaissées ;
  - Remboursements : montant versé, part en espèces, nombre à verser.
- « Remboursements à verser » : les remboursements validés (`Approuvé`) de l'agence de la session, affichés seulement si les remboursements existent, sont activés et que l'utilisateur a `refund.disburse`.
  - Le formulaire « Verser » envoie à la route existante. Elle reste seule juge : séparation des tâches, session ouverte, montant encore remboursable.
  - Quand l'utilisateur a demandé ou validé le remboursement lui-même, aucun formulaire n'est proposé ; l'écran l'explique.
  - Le lien vers le reçu n'apparaît que si la route `receipt` l'ouvrirait pour cet utilisateur (`receipt_own_only()`).
- « Annulations et remboursements » : les encaissements annulés de la session, avec leur auteur, et les remboursements versés depuis cette caisse.
- Reçus de la caisse, sorties et apports, raccourcis : affichés en cartes pleine largeur, pour que les tableaux ne passent pas en cartes sur un écran d'ordinateur.

**Fiche de session (`?r=register&id=N`)**
- Le journal inclut les remboursements versés depuis la session (montant négatif, pièce RB).
- Le rapport de clôture (PDF) ajoute la ligne « Remboursements en espèces » quand elle n'est pas nulle.

**Supervision (`cash.supervise` ou `cash.expense_approve`)**
- Indicateurs : caisses ouvertes, sorties à approuver, remboursements à verser, clôtures du jour (avec le nombre d'écarts).
- Tableau « Caisses ouvertes » en direct : encaissé, espèces attendues, annulations, sorties en attente. Il suit le périmètre d'agence (`in_scope`).
- « Sessions des caissiers » devient « Historique des sessions ».

**Revue indépendante** : 3 remarques mineures, toutes corrigées.
- Lien de reçu mort pour un profil à encaissement limité : le lien est maintenant conditionné.
- Indicateur « Remboursements » affiché quand le module est absent ou désactivé : il est maintenant masqué, sauf s'il reste un historique.
- Test de supervision trop faible : il vérifie maintenant la carte « Caisses ouvertes » elle-même et son compteur.

**Tests** : 1762 réussis, 0 échec.

## Vente comptoir (`?r=pos`) : nouvelle présentation (01/01/2027)

L'écran est repris dans le style d'un terminal de caisse : un espace sombre aux couleurs BMS (marine et rouge), sans bordure colorée.

**Ce qui ne change pas**
- Les formulaires, leurs champs et leurs actions (add, customer, dec/set/inc, discount, pay, clear).
- Les permissions.
- Les calculs : le serveur recalcule tout.

**Ce qui change**
- **En-tête** : agence, numéro et heure d'ouverture de la caisse, horloge (`public/assets/pos.js`, affichage seulement), état « Caisse ouverte » ou « Caisse fermée », raccourcis vers Ma caisse, Historique et Soldes.
- **Catalogue** :
  - recherche avec un bouton pour l'effacer ;
  - catégories : ce sont les activités des services trouvés ; le filtre `cat` est appliqué côté serveur, une valeur inconnue est ignorée, et le filtre est conservé après chaque action ;
  - tuiles avec les initiales du service, son prix, son activité et la quantité déjà dans le panier.
- **Panier** :
  - client, lignes avec le bouton « − quantité + », et une corbeille qui envoie l'action existante `set` avec la quantité 0 ;
  - totaux, remise, encaissement, avec un grand bouton « Encaisser · montant » ;
  - sur grand écran, le panier reste visible et le bas (totaux et encaissement) reste à l'écran ;
  - sur mobile, une barre « Voir le panier » mène au panier.

**Revue indépendante (deux passes)** : 6 remarques, toutes corrigées.
- Bas du panier collant hors de l'écran.
- Prix non lu par les lecteurs d'écran.
- Recherche écrasée sur un petit téléphone.
- Couleur de l'icône client.
- Deux erreurs dans le nouveau test.

**Tests** : 1765 réussis, 0 échec.
