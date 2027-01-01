# Espace stock et magasin (migration 020) – rapport de réalisation, 2026-12-23

## Décisions validées

| Sujet | Décision |
|---|---|
| Valorisation | Coût moyen pondéré (CMP), recalculé à chaque réception valorisée. Les sorties, les ajustements et les écarts sont valorisés au CMP du moment. |
| Lots | N° de lot et date de péremption facultatifs, saisis à la réception et conservés dans les mouvements. Le stock reste suivi par article. |
| Sortie directe | Supprimée. Toute sortie part d'une demande validée par un autre utilisateur habilité (étape « bon de sortie », migration 017). |
| Corrections de stock | Proposées avec un motif, puis approuvées par un autre utilisateur qui détient `stock.adjust_approve`. Même règle pour la validation d'un inventaire. |

Avant cette migration, BMS n'avait ni lots ni méthode de valorisation. Il n'y avait donc rien à préserver ; les quantités et les mouvements existants sont conservés tels quels.

## Ce qui a été réalisé

| Fonctionnalité | Où |
|---|---|
| Tableau de bord des stocks | `stock` : valeur au CMP, ruptures, articles sous le seuil, tâches selon les droits, alertes, demandes de la production, derniers mouvements et bons. |
| Catalogue (produits, matières premières, consommables, fournitures) | `materials` (filtres, création), `material` (fiche, modification, désactivation, lots, historique). |
| Catégories et unités | `stock_settings`. Une unité est verrouillée dès qu'un mouvement existe. Une unité utilisée par un article actif ne peut pas être désactivée. |
| Entrées et réceptions fournisseurs | `stock_receipts`, `stock_receipt` : bon BR en brouillon, puis validation définitive (stock et CMP mis à jour), annulation motivée, impression. Le coût d'acquisition est obligatoire pour un fournisseur ; un motif est obligatoire pour toute autre origine. |
| Fournisseurs | `stock_settings#suppliers`. |
| Ajustements autorisés | `stock_adjustments` : bon AJ proposé, puis approuvé ou refusé (motif obligatoire). Un seul ajustement en attente par article. |
| Inventaires | `inventories`, `inventory` : ouverture (photo du stock), comptage à l'aveugle, soumission, refus (retour au comptage) ou validation (écarts appliqués), feuille imprimable. Un seul inventaire ouvert à la fois. |
| Seuils minimum et alertes | Seuil par article. Au franchissement du seuil ou en cas de rupture : notification aux détenteurs de `stock.manage` ou `stock.receive`, et entrée au journal (`stock.alert`). Les alertes apparaissent au tableau de bord du stock, à l'accueil, en Direction et dans les rapports. |
| Historique des mouvements | `stock_moves` : grand livre unique (type, pièce, quantité, solde, coût, lot, motif, auteur), filtres, export PDF. |
| Demandes de sortie et vérification des bons | `stock_exits`, `stock_request`, `stock_exit` (étape 017) : la demande est validée par un autre utilisateur habilité, la quantité autorisée peut être inférieure à la quantité demandée, la sortie est exécutée par le magasin et le bon BS est imprimable. |
| Sorties liées à la production | Demandes de matières des bons de production, servies ou refusées depuis le tableau de bord du stock. |
| Autres usages autorisés | Demande de sortie hors production, avec catégorie du bénéficiaire (Agent, Particulier ou Institution). |
| Rapports | `stock_reports` : valorisation par catégorie, consommations, réceptions par fournisseur, écarts, alertes, articles sans sortie depuis 90 jours, export PDF. |

Toute variation de quantité passe par `stock_move()` dans `app/stock.php`, à l'intérieur d'une transaction. Cette fonction :
- verrouille l'article ;
- refuse un stock négatif ;
- recalcule le CMP lors d'une entrée ;
- trace le solde et le coût unitaire ;
- déclenche les alertes.

## Permissions

Les permissions sont attribuées par correspondance avec les droits existants, jamais d'après le nom des rôles.

| Permission | Accordée aux rôles qui ont |
|---|---|
| `stock.receive` : réceptions et fournisseurs | `stock.manage` |
| `stock.adjust` : proposer des ajustements, compter un inventaire | `stock.manage` |
| `stock.adjust_approve` : approuver les ajustements, valider un inventaire | `production.manage` |

Les permissions déjà existantes restent valables : `stock.view`, `stock.manage` (catalogue, catégories, unités), `stock.issue`, `stock.request` et `stock_exit.*`.

## Fichiers

**Créés.**
- Migrations : `database/020_stock.sql` et `020_stock_down.sql`.
- Moteur de stock : `app/stock.php`.
- Module : `app/modules/stock.php`.
- Vues : `_stock_nav`, `stock` (réécrite), `materials`, `material`, `stock_moves`, `stock_receipts`, `stock_receipt`, `stock_adjustments`, `inventories`, `inventory`, `stock_reports` et `stock_settings`.
- Tests : `tests/stock_cases.php`.

**Modifiés.**
- `app/bootstrap.php`.
- `app/production.php` : `sr_execute` passe par `stock_move()`.
- Modules : `production` (la route `stock` en est retirée), `stock_requests` (plus de lien de sortie directe) et `dashboard` (tâches de stock).
- Vues : `stock_exits` et `layout` (menu).
- `public/index.php` (routes) et `public/assets/app.css` (sous-navigation, liens secondaires).
- Tests existants : `production_cases`, `forms_cases`, `dashboard_cases` et `authz_test`.

## Tests

La commande `php tests/authz_test.php` donne **989 réussis, 0 échec**, dont 62 nouveaux tests de stock. Ils couvrent :
- la migration 020 en montée, descente et montée ;
- les refus RBAC ;
- la séparation des tâches ;
- le calcul du CMP ;
- les lots ;
- le refus d'un stock négatif ;
- l'impossibilité de rejouer une validation ;
- les alertes et notifications ;
- le comptage à l'aveugle ;
- la cohérence du grand livre (stock = somme des mouvements = dernier solde) ;
- les exports PDF.

## Points ouverts

- **Base réelle `bms`.** Elle est toujours au niveau 008. L'espace stock y affiche « mise à jour requise (migration 020) » tant que les migrations 009 à 020 ne sont pas appliquées.
- **Stock unique.** Le stock reste commun à toutes les agences, comme avant. Une gestion multi-magasins serait une évolution distincte.
- **Mouvements pendant un inventaire.** L'écart appliqué à la validation est « compté − stock photographié à l'ouverture ». Un mouvement survenu pendant le comptage n'est pas neutralisé ; mieux vaut éviter les sorties pendant un inventaire.
- **Bons de commande.** Il n'y a pas de bon de commande fournisseur : la réception est le premier document d'achat.
