# BMS : rapport d'intégration des espaces Super Admin, Direction, Commercial, Agent commercial, Accueil, Caisse, Production et Opérateur

Date : 21/12/2026. Environnement de test : PHP 8.0.30, MariaDB 10.4.32 (XAMPP). Le code reste compatible avec PHP 8.1+ et MySQL 8.

## 1. Démarche

- Architecture conservée : un fichier module par route (`app/modules`), des vues PHP (`app/views`), des fonctions partagées (`app/bootstrap.php`).
- Deux fichiers de règles partagées ont été ajoutés : `app/reporting.php` (indicateurs, rapports, exports) et `app/frontoffice.php` (règles CRM, demandes, devis).
- Toutes les routes sont protégées côté serveur par `need()`. Le menu n'est qu'un reflet des permissions, jamais la protection.
- Chaque refus d'accès est journalisé (`access.denied`).
- Une permission appartient à un module. Couper un module (CRM, accueil, caisse, devis, services) retire ses permissions à tous les rôles, côté serveur, sans effacer de données.
- Il n'y a aucune table redondante. La table `customers` devient la fiche unique client/prospect, `sales` porte aussi les paiements sur dossier (`quote_id`) et `audit_log` reste le journal unique.

## 2. Migrations (toutes réversibles)

| Fichier | Contenu | Annulation |
|---|---|---|
| `003_super_admin.sql` | départements, activités, paramètres, sessions, terminaux IoT, libellés et modules des permissions, 8 permissions d'administration | `003_super_admin_down.sql` |
| `004_direction.sql` | 6 permissions de pilotage (lecture seule), index | `004_direction_down.sql` |
| `005_front_office.sql` | CRM, demandes, visites et numéros de passage, interactions, versions de devis, numérotation, remise, approbation, paiements sur dossier, 3 rôles, 17 permissions | `005_front_office_down.sql` |
| `006_agent_commercial.sql` | taxe (taux à 0 % par défaut, figée par devis et par version), prestations rattachées aux activités et marquées taxables ou non, date de soumission pour validation, durée de validité des devis | `006_agent_commercial_down.sql` |
| `007_caisse.sql` | moteur financier : sessions de caisse (une seule ouverte par caissier), table `payments` des encaissements séparée des ventes (reçu unique, jeton anti-doublon, statut Validé/Annulé), sorties et apports de caisse soumis à approbation, factures numérotées, statut et annulation tracée des ventes ; reprise des ventes existantes (numéros de reçu conservés) ; 6 permissions ; moyens de paiement et remise maximale en paramètres | `007_caisse_down.sql` (les sessions, mouvements, factures et annulations sont perdus : sauvegarder avant) |
| `008_production.sql` | bons de production liés aux commandes, étapes et opérateurs, historique (`production_events`), articles de stock et grand livre des mouvements, demandes de matières, bons de sortie, fichiers joints, notifications ; 9 permissions ; module « Production et stocks » ; étapes par défaut en paramètre | `008_production_down.sql` (supprime bons, historique, stocks et notifications ; les fichiers de `storage/` restent) |
| `009_operateur.sql` | étapes : acceptation, progression, note, dernier auteur et horodatage ; signalements des opérateurs (`task_reports` : difficulté, besoin de matériel) | `009_operateur_down.sql` (signalements et progression perdus ; les étapes « Acceptée » redeviennent « À faire ») |
| `010_sortie_caisse.sql` | sorties de caisse : catégorie, bénéficiaire, service demandeur, pièce justificative, décaissement (auteur, horodatage) et numéro `BSC-AAAA-NNNNNN` unique ; catégories de dépenses paramétrables. Les sorties déjà approuvées deviennent « Décaissée » et reçoivent un numéro | `010_sortie_caisse_down.sql` (les sorties décaissées redeviennent « Approuvée », statut compté avant 010 ; les nouveaux champs sont perdus) |
| `011_machines.sql` | parc machines (`machines` : identification, atelier, état, compteur, périodicité et échéance de maintenance préventive) ; journal unique `machine_events` (maintenances préventives et correctives et pannes numérotées `FM-AAAA-NNNNNN`, relevés de compteur, changements d'état, modifications, affectations dérogatoires) ; machine par étape de production (`production_steps.machine_id`) ; 5 permissions `machines.*` (module production) ; catégories paramétrables | `011_machines_down.sql` (parc, interventions et affectations machines perdus) |
| `012_formulaires.sql` | formulaires au format des modèles papier BMS : fiche de transmission de travaux sur `productions` (tâches, travaux cochés, largeur/hauteur avec unité, autres dimensions, nombre à produire, résultat), bon de sortie direct hors production (`stock_exits` : production et demande facultatives, « Doit » = `beneficiary`), lignes numérotées des sorties de caisse (`cash_movement_lines`, chaque mouvement existant reçoit sa ligne n° 1), en-tête et pied légaux (raison sociale, activités, slogan, e-mail, RCCM, NIF) et types de travaux dans `settings`. Retour arrière : les sorties directes sont annulées et leur stock restitué avant de rétablir les contraintes. |
| `013_mot_de_passe_oublie.sql` | mot de passe oublié : `password_resets` (demandes en attente et liens à usage unique, seule l’empreinte SHA-256 du jeton est stockée, expiration paramétrable), réglages `security.reset_minutes`, `mail.enabled`, `mail.from`. Sans serveur d’envoi, la demande est notifiée aux gestionnaires des utilisateurs, qui génèrent le lien depuis la fiche ; la réponse publique est identique que le compte existe ou non, les demandes sont limitées (3 par adresse, 10 par IP, sur 15 minutes) et la réinitialisation ferme toutes les sessions du compte. |
| `014_personnes_telephones.sql` | identité centrale : `persons`, `person_phones` (numéros E.164 principaux et secondaires, `UNIQUE(normalized)` : unicité globale garantie par la base), `person_phone_history` (ancien / nouveau numéro, auteur, date, motif) ; `customers.person_id` (une fiche par personne et par agence) et `users.person_id` (un compte par personne). Reprise : une personne par fiche et par compte, numéro normalisé attribué à la fiche la plus ancienne, doublons et formats invalides laissés en l’état et listés dans `?r=phone_conflicts` (aucune fusion automatique). Voir `docs/analyse-telephones.md`. |
| `015_demande_production.sql` | bon de production saisi à l'accueil (Clients#new, modèle papier) : rubriques de fiche sur `requests` (tâches, travaux, dimensions, nombre, délai ; détails = `details`), reprises à la création du bon par la production ; consultation seule du bon imprimable par l'accueil. Aucune nouvelle table. Annulation : `015_demande_production_down.sql` |

La réversibilité est vérifiée par les tests : montée, descente, puis remontée, avec un schéma identique à l'octet près (hors compteurs AUTO_INCREMENT).

## 3. Fonctionnalités par espace

**Super administrateur** : vue d'ensemble, utilisateurs (création, modification, activation, suppression uniquement sans historique), rôles et matrice de permissions, départements et activités, modules, paramètres généraux, sécurité (expiration, blocage, longueur des mots de passe), sessions actives et révocation, journal d'audit filtrable, terminaux de pointage (jeton affiché une seule fois, seule son empreinte est stockée), informations système.

**Directeur général** : vue consolidée toutes agences (`scope.all`) et chiffre d'affaires jour, semaine et mois comparé à la période précédente. Le tableau de bord affiche aussi :
- les encaissements par mode ;
- les créances clients ;
- les devis en attente, acceptés et refusés ;
- les commandes en cours ;
- les productions en retard et terminées ;
- la performance par département ;
- les alertes ;
- les dernières validations.

Le directeur dispose aussi des rapports PDF et Excel (comparaison de périodes, activités, départements, agences, commerciaux, caisses, validations), de la supervision des caisses en lecture seule et des dossiers clients. Ses droits de validation, d'encaissement et d'administration ne sont pas attribués par défaut : ils s'accordent explicitement dans la matrice.

**Responsable commercial** : le tableau de bord présente le pipeline, les devis à approuver, les demandes à affecter, la performance par commercial et les relances. L'espace comprend :
- le CRM : clients et prospects, interactions, responsable de compte ;
- les demandes et opportunités ;
- le workflow complet du devis :
  1. réception de la demande ;
  2. affectation à un commercial ;
  3. étude du besoin ;
  4. élaboration du devis ;
  5. approbation au-delà du seuil ou de la remise autorisée ;
  6. transmission au client ;
  7. acceptation ou refus motivé ;
  8. conversion en commande.

Contrôles :
- numérotation unique `DV-AAAA-NNNN` ;
- historique des versions, avec un motif obligatoire pour chaque révision ;
- verrouillage après décision du client ;
- séparation des tâches : l'auteur d'un devis ne peut pas l'approuver ;
- statut financier calculé, séparé du statut commercial.

**Agent commercial** : l'espace « Mon espace commercial » regroupe ses prospects, ses clients, ses devis en cours, ses commandes, ses demandes et ses tâches de suivi. Les tâches sont calculées à partir de l'état réel des dossiers : étude à démarrer, devis à élaborer, à soumettre ou à transmettre, relance après 7 jours sans réponse, conversion en commande, client à prévenir, prospect sans échange depuis 30 jours.

L'agent dispose aussi :
- de la création de prospects et de la recherche de clients ;
- de l'enregistrement des besoins ;
- du choix des prestations groupées par activité ;
- du calcul automatique du sous-total HT, de la remise répartie au prorata, de la taxe sur la seule part taxable et du total TTC. Un aperçu s'affiche en direct, mais le serveur recalcule tout à l'enregistrement ;
- du PDF et de la version imprimable du devis, avec la mention « brouillon » tant qu'il n'est pas transmis ;
- de la soumission au responsable quand la validation est requise ;
- de l'enregistrement des retours client sans décision.

Contrôles :
- l'agent ne peut pas valider son propre devis ;
- un devis accepté ne se modifie pas : toute évolution passe par la procédure de révision ;
- l'agent ne peut pas encaisser ;
- aucun mouvement de stock n'existe dans BMS ;
- aucun statut « payé » ne se pose à la main : il ne découle que des paiements réels ;
- un changement de taux de taxe ne modifie pas les devis existants.

**Responsable accueil** : supervision des agents du jour, file d'attente, affectation des demandes, visiteurs confiés à un agent, retraits et livraisons, rapport journalier en PDF et Excel. Il n'a aucun droit financier ni commercial par défaut.

**Agent d'accueil** : tableau de bord épuré avec ses actions principales :
- enregistrer un visiteur et lui attribuer un numéro de passage ;
- rechercher un client, ou créer une fiche limitée au nom, au téléphone et à l'e-mail (sans doublon de téléphone) ;
- saisir le motif et l'activité concernée, orienter vers un département ;
- créer une demande et en suivre l'état ;
- imprimer un ticket ;
- consulter son historique personnel.

L'agent d'accueil ne voit jamais de montant. Il ne peut ni modifier un devis, ni valider une production, ni encaisser, ni supprimer.

**Caissier / POS** (migration 007, moteur `app/finance.php` partagé par la caisse et les dossiers) :
- ouverture de caisse avec fond, une seule caisse ouverte par caissier ; aucune vente ni aucun encaissement sans caisse ouverte ;
- vente comptoir : recherche de produits et services, panier, quantités modifiables, prix du catalogue uniquement, remise seulement avec `pos.discount` et dans la limite paramétrée, taxe calculée comme sur les devis ;
- choix du client ; paiement total ou partiel (partiel = client identifié obligatoire) ; espèces avec monnaie rendue ; Mobile Money, virement ou tout moyen configuré, avec référence obligatoire et sans dépassement du montant dû ;
- double paiement empêché : jeton à usage unique par formulaire (double clic, renvoi) et plafond au reste dû, verrouillé en transaction ;
- reçu au format ticket thermique 80 mm (n° `RC-AAAA-NNNNNN`, « DUPLICATA » à la réimpression) ; factures `FA-AAAA-NNNNNN` (une par vente ou commande, HTML imprimable et PDF), dont le statut payé est toujours calculé depuis les encaissements ;
- soldes à encaisser : commandes acceptées et ventes partiellement payées ;
- historique des transactions (le caissier ne voit que les siennes) ; journal de caisse ; demandes de sortie et d'apport, approuvées par une autre personne (`cash.expense_approve`) ;
- clôture : espèces attendues (fond + espèces + apports − sorties), compté, écart ; déclaration d'écart obligatoire si l'écart n'est pas nul ; rapport de clôture en PDF ;
- annulation (`pos.cancel`, accordée au super admin et au responsable financier) : motif obligatoire, faite par une autre personne que l'auteur, uniquement tant que la caisse est ouverte ; rien n'est supprimé, l'opération passe au statut « Annulée » et reste visible. Aucun remboursement n'existe.
- Le caissier n'a accès ni aux paramètres, ni aux rôles, ni aux rapports et tableaux de direction, ni à la supervision des caisses.

**Responsable production** (migration 008, `app/production.php` + module `production`) :
- tableau de bord : commandes acceptées à planifier, bons en cours, en reprise, en retard, échéances sous 2 jours, contrôle qualité, demandes de matières, charge par atelier et par opérateur ;
- bon de production créé uniquement depuis une commande confirmée (devis accepté et converti), un seul bon actif par commande, numéro `BP-AAAA-NNNNNN`, étapes par défaut paramétrables ;
- dossier technique sans prix : articles, client, instructions techniques, fichiers du client et fichiers techniques (stockés hors de la racine web dans `storage/attachments`, 20 Mo maximum, liste d'extensions autorisées, téléchargement contrôlé) ;
- affectation à un atelier (les ateliers sont les départements existants), priorité, échéance, affectation d'un opérateur par étape ;
- cycle : Brouillon → Planifiée (atelier, échéance et opérateurs obligatoires) → En cours → Contrôle qualité → Terminée (contrôle conforme obligatoire) → Transmise à l'accueil (commande « Prête ») → Livrée, une fois le retrait ou la livraison confirmé par l'accueil ;
- la commande suit la production automatiquement ; l'avancement manuel par le commercial est bloqué tant qu'un bon est actif ;
- reprise (non-conformité ou décision du responsable) : motif obligatoire, étapes rouvertes, compteur de reprises ;
- toute modification d'un bon validé exige un motif et garde l'ancienne valeur dans l'historique ; un bon n'est jamais supprimé (annulation motivée, archives consultables) ;
- matières : demande justifiée (`DM-…`), puis bon de sortie (`BS-…`) généré par une personne habilitée (`stock.issue`), refusé si le stock est insuffisant ; le magasin gère les articles, les entrées et l'inventaire, et chaque mouvement est tracé ;
- bons de production et bons de sortie imprimables et en PDF ;
- notifications internes : opérateurs (affectation, reprise), contrôle qualité, responsable (étapes terminées), magasin (demandes), accueil et commercial (commande prête).
**Opérateur / Technicien** (route `operator`, page d'accueil des rôles `operateur` et `graphiste`) :
- tableau de bord : tâches à accepter, acceptées, en cours, terminées aujourd'hui, nouvelles notifications ;
- pour chaque tâche affectée : bon, atelier, priorité, échéance, instructions et fichiers du dossier (jamais de prix) ;
- cycle de la tâche : accepter → signaler le démarrage → mettre à jour la progression (avec commentaire) → déclarer terminée ; puis soumettre le travail au contrôle qualité quand toutes les étapes du bon sont terminées ;
- signaler une difficulté ou un besoin de matériel : le responsable est notifié, traite le signalement et répond. Aucune demande de matières ni sortie de stock officielle n'est créée par l'opérateur ;
- tâches terminées, signalements, historique personnel de production et journal personnel ;
- chaque changement de statut enregistre l'auteur, la date et l'heure : sur l'étape (dernier auteur), dans l'historique du bon et dans le journal d'audit ;
- refusés côté serveur : créer ou modifier un bon (atelier, échéance, priorité, étapes, affectations), valider, annuler, reprendre, contrôle qualité, fin de production, transmission, demande de matières, sortie de stock, modification des prix, accès aux devis, à la caisse et aux bons non affectés.

La direction voit les caisses ouvertes, les espèces attendues, les sorties à approuver et les écarts de clôture. Les rapports distinguent désormais **ventes** (ventes comptoir validées), **encaissements** (table `payments`) et **dépenses** (sorties approuvées).

## 4. Fichiers

Créés :
- `app/reporting.php`, `app/frontoffice.php` ;
- modules : `admin`, `roles`, `departments`, `settings`, `sessions`, `devices`, `direction`, `crm`, `requests`, `reception`, `sales` ;
- opérateur : vue `operator`, `tests/operator_cases.php`, `database/009_operateur.sql` et `_down` ;
- production : `app/production.php`, module `production`, vues `productions`, `production`, `production_new`, `production_print`, `stock`, `stock_exit`, `notifications`, `tests/production_cases.php`, `database/008_production.sql` et `_down`, `storage/.htaccess` ;
- caisse : `app/finance.php`, vues `register`, `transactions`, `dues`, `invoice`, `tests/cash_cases.php`, `database/007_caisse.sql` et `_down` ; `pos` (module et vue) et `receipt` réécrits ;
- vues : `admin`, `system`, `roles`, `departments`, `settings`, `sessions`, `devices`, `user`, `direction`, `commercial`, `cash`, `report`, `history`, `customers`, `customer`, `requests`, `request`, `reception`, `ticket`, `deliveries`, `quote_form`, `quote_print`, `receipt`, `my_sales` ;
- autres : `public/assets/print.js`, `public/assets/quote.js`, `database/003` à `006` avec leurs scripts `_down`, `tests/authz_test.php`, `tests/frontoffice_cases.php`, `tests/agent_cases.php`, ce document.

Modifiés :
- `app/bootstrap.php` : paramètres, cache des permissions, modules, sessions suivies, `BMS_CONFIG` pour les tests ;
- `public/index.php` : routes et contrôle de session ;
- modules `auth`, `users`, `quotes` (réécrit, puis taxes, PDF, impression, soumission, retours client), `services` (activité et taxe), `settings` (taxe, validité des devis) et `dashboard` (journal filtrable, accueil par rôle, montants masqués sans droit financier) ;
- vues `layout` (menu groupé par permission, correctif de l'élément actif qui ne s'allumait jamais), `users`, `audit`, `quotes`, `quote`, `services`, `dashboard` ;
- `public/assets/app.css` et `README.md`.

## 5. Tests

`php tests/authz_test.php` : **808 vérifications, 0 échec**. Ce sont de vraies requêtes HTTP, sur une base jetable, avec un utilisateur par rôle. Les tests couvrent :
- les migrations : montée, descente et remontée ;
- la matrice des accès GET et les POST directs sans passer par le menu ;
- l'absence d'erreur PHP sur chaque page ;
- le CSRF ;
- l'anti-escalade de privilèges ;
- la suppression refusée avec historique ;
- la désactivation, qui ferme les sessions ;
- la révocation, l'expiration et le blocage des connexions ;
- la coupure des modules ;
- le parcours complet : visiteur, ticket, demande, affectation, étude, devis avec remise, approbation, révision, acceptation, verrouillage, commande, paiement partiel, reçu, production, retrait ;
- les exports PDF et Excel, dont la validité du fichier Excel ;
- l'espace agent commercial : portefeuille, calcul de la TVA et de la remise, PDF, soumission et validation, retour client, tâches de relance et de conversion, interdiction d'encaisser ou de marquer « payé » ;
- la caisse : reprise des données par la migration 007 et retour arrière, ouverture et unicité de la caisse, vente, double validation, moyens de paiement, paiement partiel et solde, monnaie rendue, reçu et duplicata, factures, remise refusée sans droit, sorties approuvées par un tiers, annulation tracée, clôture avec écart déclaré, blocage après clôture, cloisonnement entre caissiers, refus d'accès aux espaces de direction ;
- la production : migration 008 et retour arrière, commande non autorisée refusée, numérotation, planification, affectations, validation, cloisonnement des opérateurs, modification tracée avec motif, synchronisation de la commande, contrôle qualité, reprise motivée, fin et transmission, livraison confirmée, demandes de matières, bons de sortie, stock insuffisant, inventaire, fichiers (type refusé, accès hors périmètre), PDF, annulation et archives, coupure du module ;
- l’identité centrale et les téléphones : migration 014 et retour arrière, normalisation (Niger, international, formats refusés), API de recherche (droits, contextes, données minimales, anti-énumération), doublons client/client, utilisateur/utilisateur, utilisateur/client et client/employé, même personne dans deux agences et avec plusieurs rôles, modification avec motif et historique, numéros secondaires, accueil, caisse, préremplissage des formulaires, concurrence (contrainte UNIQUE), résolution manuelle des doublons hérités ;
- le mot de passe oublié : migration 013 et retour arrière, réponse sans divulgation des comptes, demande notifiée, lien affiché une seule fois et révoqué par un nouveau, empreinte seule en base, règles du nouveau mot de passe, lien à usage unique et expiré refusé, sessions fermées, compte désactivé ignoré, paramètres ;
- les formulaires officiels : migration 012 et retour arrière, fiche de transmission enregistrée (travaux limités au paramétrage, unités), modification tracée avec motif sur bon validé, aucune rubrique effacée par une modification partielle, impression au modèle papier, bon de sortie direct (« Doit » obligatoire, stock insuffisant refusé, numéro BS, mouvements, PDF), sortie de caisse à lignes (total recalculé par le serveur, ligne incomplète refusée, montant en lettres, quatre signatures), paramètres légaux tracés ;
- les machines : migration 011 et retour arrière, matrice d'accès, code unique, catégories, modification tracée, affectation aux étapes, panne signalée par l'opérateur affecté seulement, notification, machine indisponible refusée sans `machines.override`, dérogation motivée et tracée, maintenance corrective et préventive, remise en service bloquée tant qu'une intervention est ouverte, coût final, replanification de la préventive, fiche de maintenance imprimable, compteur jamais en arrière, retrait du parc, tableaux de bord ;
- les bons de sortie de caisse : migration 010 et retour arrière, bénéficiaire et catégorie obligatoires, approbation par un tiers puis décaissement par le seul caissier titulaire, numérotation BSC, double décaissement impossible, montant en lettres, duplicata journalisé, cloisonnement entre caissiers, archives filtrables, expiration à la clôture ;
- l'espace opérateur : matrice RBAC, cloisonnement des bons, absence de prix, refus de chaque action réservée, acceptation, démarrage, progression, signalements, fin, soumission au contrôle, reprise, traçabilité auteur et horodatage, historique strictement personnel.

## 6. Anomalies et limites restantes

1. **Sources absentes de BMS**, affichées comme « source indisponible » et non inventées : situation de trésorerie (phase 4 ; les dépenses et sorties de caisse sont désormais suivies), présences et rapports RH (phase 9). Les terminaux IoT sont configurables, mais aucun point d'API ne reçoit encore de pointage.
2. **Productions en retard** : un bon est en retard quand son échéance est dépassée. Les commandes sans bon restent signalées après 7 jours sans changement de statut.
3. **Factures** : elles sont établies à la demande (bouton « Facture ») et ne sont pas générées automatiquement à chaque vente. Une facture n'est jamais modifiée : si la vente est annulée, la facture affiche « vente annulée ». Il n'y a pas encore d'avoir.
4. **Remboursements** : il n'existe aucune fonction de remboursement (« interdits par défaut »). Une annulation n'est possible que tant que la caisse est ouverte ; après clôture, une régularisation devra passer par le futur module de trésorerie. L'impression thermique passe par le navigateur (format 80 mm) : il n'y a pas de pilote ESC/POS direct ni d'ouverture automatique du tiroir-caisse.
5. **Sauvegardes** : il n'y a pas de mécanisme intégré. La page Système indique la commande `mysqldump` à planifier.
6. **Effet de bord voulu** : un directeur ne peut plus créer de caissier, car ce rôle détient `payments.record`, que le directeur n'a pas (règle anti-escalade). Le super administrateur peut le faire, ou accorder ce droit.
7. **Devis existants** : ils reçoivent un numéro `DV-AAAA-<id>` et une version 1 reconstituée. Les devis créés avant la migration n'ont pas de date d'envoi ni de date de décision.
8. **Environnement** : le `php.ini` de XAMPP charge deux fois `openssl`, ce qui produit un avertissement au démarrage de PHP. Il faut supprimer la ligne `extension=openssl` en double. Il ne s'agit pas d'un problème de l'application.
9. **Taxes** : le taux est à 0 % après la migration 006, donc rien ne change tant qu'il n'est pas réglé (Paramètres généraux). Il n'existe qu'un taux unique ; les taux multiples ou les exonérations par client ne sont pas gérés. Les devis antérieurs restent sans taxe.
10. **PDF du devis** : il est produit par le générateur intégré (sans bibliothèque externe), avec une mise en page simple en tableau. Le logo n'y figure pas.
11. **Production** : il faut activer `https => true`, désactiver `display_errors` et vérifier que seul `public/` est exposé. Sous XAMPP, `app/`, `bin/`, `database/`, `docs/` et `tests/` sont bloqués par un `.htaccess` (Require all denied) ; en production, faire pointer la racine web sur `public/`.
12. **Caisse** : le directeur garde `pos.use` (migration 002) mais n'a pas `cash.session`, il ne peut donc pas vendre. Aucune annulation n'est accordée au directeur par défaut. La migration 007 retire les paiements de dossiers de la table `sales` (ils deviennent des encaissements) ; `007_caisse_down.sql` les y remet avec leur identifiant d'origine.
13. **Production** : le directeur ne peut plus créer de comptes `operateur` ni `graphiste`, car ces rôles détiennent `production.work` (même règle anti-escalade que pour le caissier). Le contrôle qualité est accordé au responsable de production : pour séparer production et contrôle, créer un rôle contrôleur avec `production.quality`. Le stock est suivi en quantités, sans valorisation ni gestion fournisseurs. Les notifications sont internes à BMS (pas d'e-mail ni de SMS).
14. **Incident du 21/12/2026 sur la base réelle** : entre 22 h 42 et 22 h 47, les scripts `003` à `007_*_down.sql` ont été exécutés contre `bms`, dans l'ordre des noms de fichier. Chacun s'est arrêté à sa première erreur. Ont été retirés : tables `settings`, `user_sessions`, `attendance_devices`, colonne `users.department_id`, permissions des migrations 003, 004 et 007 et leurs attributions, deux index. La tâche ne lançait pas ces scripts contre `bms` (les tests utilisent `bms_test`) et l'origine reste inconnue. Réparation additive à partir de la sauvegarde de 22 h 42 : schéma, permissions, attributions et clés de paramètres vérifiés identiques à une installation neuve de 003 à 008. Les données n'avaient pas été touchées : aucun encaissement n'existait encore. **Ne jamais importer de fichier `*_down.sql` sauf pour annuler volontairement une migration.**
