# Espace Responsable financier (migration 021)

Suivi financier centralisé, **sans comptabilité générale** : l'espace lit le moteur financier partagé (`sales`, `quotes`, `payments`, `cash_movements`, `cash_sessions`). Aucune transaction POS n'est recréée ni dupliquée.

## Migration

| Fichier | Contenu |
|---|---|
| `database/021_finance.sql` | Table `refunds` (seule table ajoutée) et 6 permissions |
| `database/021_finance_down.sql` | Retire les permissions, le paramètre `finance.refunds` et la table `refunds` |

Permissions créées (attribuées à partir des permissions existantes, jamais selon le nom des rôles) :

| Permission | Accordée aux rôles qui ont | Usage |
|---|---|---|
| `finance.view` | `cash.supervise` | Consulter l'espace financier |
| `finance.export` | `cash.supervise` | Exports PDF et Excel |
| `finance.settings` | `cash.expense_approve` | Motifs de dépenses, activation des remboursements |
| `refund.request` | `pos.cancel` | Demander un remboursement |
| `refund.approve` | `cash.expense_approve` | Valider ou refuser |
| `refund.disburse` | **aucun rôle** | Verser le remboursement. Permission spécifique, à attribuer explicitement dans Rôles et permissions |

Sans la migration, les pages renvoient au tableau de bord avec le message « migration 021 » ; le reste de l'application fonctionne comme avant.

## Écrans (`?r=…`)

| Route | Contenu |
|---|---|
| `finance` | Tableau de bord : indicateurs de la période et comparaison, caisses ouvertes et espèces attendues, sorties de caisse en attente, créances, anomalies |
| `finance_revenue` | Recettes : ventes comptoir validées et dossiers passés en commande, avec montant encaissé net et reste dû |
| `finance_flows` | Mouvements de trésorerie : encaissements (RC), remboursements (RB), dépenses (BSC), apports, filtrables par type |
| `finance_receivables` | Créances clients et paiements partiels, ancienneté par tranches |
| `finance_expenses` | Demandes de sortie de caisse en cours, dépenses par motif, bons |
| `finance_reports` | Rapport par sections, comparé à la période précédente ou à N-1, en PDF ou Excel |
| `finance_controls` | Contrôles de cohérence |
| `finance_settings` | Motifs de dépenses et activation des remboursements |
| `refunds`, `refund` | Circuit des remboursements, pièce imprimable |

## Définitions (séparées, jamais mélangées)

- **Recettes** : activité facturable. Ventes comptoir validées, plus les dossiers passés en commande, datés de leur premier passage en statut de commande dans le journal `quote.status`. Encaissées ou non.
- **Encaissements** : paiements validés (les annulés sont exclus et comptés à part).
- **Remboursements** : remboursements versés (statut Remboursé).
- **Dépenses** : sorties de caisse décaissées ou clôturées, au montant décaissé.
- **Solde de trésorerie** : encaissements − remboursements − dépenses. Les apports de caisse sont affichés à part (hors recettes).

## Remboursements (désactivés par défaut)

1. **Activation** : `finance_settings` par un détenteur de `finance.settings`. Paramètre `finance.refunds`, journalisé `finance.refunds_on/off`.
2. **Demande** (`refund.request`) sur un reçu validé. Motif obligatoire ; le cumul des demandes ne dépasse jamais le montant encaissé.
3. **Validation ou refus** (`refund.approve`), jamais par le demandeur. Le refus doit être motivé.
4. **Versement** (`refund.disburse`) :
   - caisse ouverte, même agence ;
   - par une personne différente du demandeur et du valideur ;
   - référence obligatoire hors espèces, espèces disponibles vérifiées ;
   - numéro RB attribué dans une transaction ; non rejouable.
5. **Annulation motivée** possible tant que le remboursement n'est pas versé.

L'encaissement d'origine n'est **jamais modifié**. Le moteur calcule désormais « net des remboursements » :
- le payé d'un document (`paid_sql`, `doc_due`) ;
- les créances ;
- les espèces attendues d'une caisse (`session_totals`).

Un document remboursé redevient donc une créance, et la clôture de caisse en tient compte.

Toutes les étapes sont journalisées (`refund.request/approve/reject/disburse/cancel/print/refused`).

## Motifs de dépenses

Même stockage qu'avant : le paramètre `expense.categories`. On peut ajouter, renommer, désactiver ou réactiver un motif ; au moins un motif reste actif. Les sorties déjà enregistrées gardent leur libellé d'origine. Chaque changement est journalisé (`finance.expense_category`).

## Contrôles de cohérence

- Documents encaissés au-delà de leur total
- Encaissements validés sur une vente annulée
- Encaissements sans session de caisse
- Paiements hors espèces sans référence
- Écarts de caisse non expliqués
- Caisses ouvertes depuis plus de 24 heures
- Sorties décaissées sans numéro BSC
- Montants décaissés supérieurs au montant autorisé
- Remboursements supérieurs à l'encaissement

Les anomalies se corrigent par les procédures prévues (annulation motivée, déclaration d'écart), jamais par modification directe.

## Tests

`tests/finance_cases.php` couvre :
- l'accès selon les permissions ;
- chaque indicateur recalculé depuis les tables ;
- la comparaison des périodes ;
- les références dans les mouvements et les créances ;
- les exports journalisés ;
- les motifs de dépenses ;
- le circuit complet des remboursements :
  - désactivé par défaut ;
  - plafonds ;
  - séparation des tâches ;
  - permission spécifique ;
  - non-rejeu ;
  - effet sur la caisse et les créances ;
  - pièce imprimable ;
  - clôture de caisse.

La suite complète passe : 1085 réussis, 0 échec (dont `021_down restaure exactement le schéma`).

## Limites connues

- Pas de plan comptable, de grand livre ni de rapprochement bancaire (hors périmètre demandé).
- Un remboursement s'appuie toujours sur un encaissement existant (pas d'avoir libre).
- Les recettes « commandes » dépendent du journal des statuts : un dossier dont le passage en commande n'est pas journalisé n'y figure pas.
