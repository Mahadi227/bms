# Espace Agent financier (migration 022)

L'agent financier **enregistre** les dépenses, les **justifie**, **suit** ses demandes et **consulte** les opérations autorisées de son agence. Il ne valide pas, ne paie pas, ne rembourse pas et ne touche pas aux paramètres.

Choix retenus :
- Toute dépense passe par le bon de sortie de caisse (BSC) : demande, validation par un responsable, paiement par un caissier en caisse ouverte, quel que soit le moyen de paiement.
- Consultation : les bons et les encaissements de l'agence, en lecture seule.

## Migration

| Fichier | Contenu |
|---|---|
| `database/022_fin_agent.sql` | Justificatifs dans la table `attachments` existante (`movement_id`, `quote_id` devient facultatif) ; informations de paiement dans `cash_movements` ; rôle `agent_financier` ; 2 permissions |
| `database/022_fin_agent_down.sql` | Retour arrière exact. Les justificatifs de sorties de caisse sont retirés de la base, mais leurs fichiers restent dans `storage/attachments`. Réaffectez d'abord les utilisateurs du rôle. |

Colonnes ajoutées à `cash_movements` :
- `planned_method` : moyen de paiement prévu ;
- `payee_account` : coordonnées du bénéficiaire (numéro Mobile Money, compte) ;
- `payment_reference` : référence de transaction saisie au paiement.

Aucune table n'est ajoutée.

| Permission | Attribuée à | Usage |
|---|---|---|
| `fin_agent.space` | Agent financier | Espace « Mon espace financier » |
| `cash_exit.attach` | Agent financier, et les rôles qui demandent (`cash_exit.create`) ou valident (`cash_exit.validate`) des sorties | Ajouter un justificatif ; jamais de suppression |

Le rôle Agent financier reçoit : `fin_agent.space`, `cash_exit.attach`, `cash_exit.create`, `cash_exit.view`, `cash_exit.print`, `payments.view`.

Il ne reçoit **ni** `cash_exit.validate`, **ni** `cash_exit.disburse`, **ni** `refund.*`, **ni** `finance.*`, **ni** `settings.manage`.

## Écrans

**`fin_agent`** (menu Caisse → Mon espace financier) :
- Compteurs : brouillons, en attente, autorisées à payer, refusées, payées.
- Onglet **Mes demandes** : suivi, montants demandé / autorisé / payé, moyen et référence de paiement, nombre de justificatifs, motif de refus, lien vers le bon.
- Onglet **Bons de sortie de l'agence** : bons payés sur la période.
- Onglet **Encaissements de l'agence** : reçus, en lecture seule.
- Onglet **Mon historique financier** : ses propres actions journalisées.
- Bouton d'impression de la liste.

**`cash_vouchers`** (formulaire de demande) : en plus des champs existants, le moyen de paiement prévu, les coordonnées du bénéficiaire (obligatoires hors espèces) et un justificatif joint.

**`cash_exit`** (fiche d'une demande) :
- Bloc **Justificatifs** : liste et ajout. Un ajout reste possible après validation ou paiement, mais pas sur une demande refusée.
- Le formulaire de paiement propose le moyen prévu par défaut ; la référence de transaction est obligatoire hors espèces.

**`cash_exit_file`** : téléchargement d'un justificatif, journalisé (`cash.attachment_download`). Il n'est servi qu'à ceux qui voient la demande ; la route des fichiers de dossier ne le sert jamais.

Le tableau de bord d'accueil affiche deux tâches : « Mes dépenses en brouillon à soumettre » et « Mes dépenses refusées » (sur 30 jours).

## Restrictions et où elles sont garanties

| Restriction | Mécanisme |
|---|---|
| Ne pas modifier une transaction validée | Aucune action de modification ; l'ajout d'un justificatif ne change ni le statut ni les montants |
| Ne pas supprimer une opération | Aucune action de suppression, ni pour les demandes ni pour les justificatifs |
| Ne pas valider sa propre demande | Permission de validation non attribuée ; contrôle « demandeur ≠ valideur » existant (019) |
| Pas de remboursement sans permission spécifique | `refund.request` et `refund.disburse` non attribuées (403) |
| Ne pas modifier les paramètres financiers | `finance.settings` et `settings.manage` non attribuées (403) |

## Tests

`tests/fin_agent_cases.php` : 46 vérifications. Elles couvrent :
- l'accès selon les permissions et les refus 403 ;
- les coordonnées obligatoires hors espèces ;
- le justificatif à la création et après validation ;
- le type de fichier contrôlé ;
- le périmètre de téléchargement ;
- la séparation des fonctions, l'absence de suppression et de paiement par l'agent ;
- la référence de paiement obligatoire et journalisée ;
- le suivi, la consultation, l'historique et l'impression ;
- le brouillon signalé et la demande refusée.

Suite complète : 1131 réussis, 0 échec.
