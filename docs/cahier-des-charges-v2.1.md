# CAHIER DES CHARGES FONCTIONNEL ET TECHNIQUE
# BMS MANAGEMENT SYSTEM

**Version :** 2.1  
**Entreprise :** Busy Multi Services (BMS)  
**Localisation :** Niger  
**Devise :** Franc CFA (XOF)  
**Type de solution :** ERP de gestion multiservices avec site web institutionnel  
**Architecture :** Application web modulaire  
**Statut :** Cahier des charges consolidé – Base de référence du projet (remplace la version 2.0)

---

## Historique des versions

| Version | Date | Objet |
|---|---|---|
| 2.0 | 2026-12 | Cahier des charges consolidé : périmètre ERP, modules, documents, base de données indicative. |
| 2.1 | 2026-12-23 | Refonte du module Accueil : suppression de la gestion des visiteurs physiques, remplacement par la gestion des dossiers et demandes de trois catégories (Agent, Particulier, Institution). Intégration des décisions déjà validées : identité centrale et unicité des numéros de téléphone, bon de production initié par l'accueil et consultable depuis l'accueil, responsabilité des modules sur les documents. Mise à jour des rôles, permissions, workflows, tables, phasage et critères de recette. |

---

## Glossaire

| Terme | Définition dans ce document |
|---|---|
| **Accueil** | Module de prise en charge administrative, commerciale et opérationnelle des demandes adressées à BMS. Ce n'est pas un registre des entrées et sorties physiques. |
| **Catégorie du demandeur** | Agent, Particulier ou Institution. Toute demande enregistrée à l'accueil porte une catégorie. |
| **Agent** | Agent ou employé de BMS, identifié par sa fiche employé. Une catégorie de demandeur, à ne pas confondre avec un rôle ou un compte utilisateur ERP. |
| **Particulier** | Client individuel (personne physique). |
| **Institution** | Organisation ou personne morale : entreprise, administration publique, établissement, association ou autre organisation cliente ou partenaire. |
| **Tiers** | Toute personne physique ou organisation connue du système. Le référentiel des tiers est unique pour tout l'ERP. |
| **Fiche** | Dossier d'un tiers dans le système (fiche employé, fiche client particulier, fiche institution). |
| **Demande** | Besoin, requête ou opération enregistrée à l'accueil, rattachée à une fiche, suivie jusqu'à sa clôture. |
| **Agent d'accueil** | Utilisateur ERP qui travaille à l'accueil (rôle « Agent d'accueil / Réceptionniste »). |
| **Module responsable** | Module métier qui valide et exécute une opération (Commercial, Finance, Stock, Production, RH…). |

---

# 1. PRÉSENTATION GÉNÉRALE DU PROJET

## 1.1. Contexte

Busy Multi Services (BMS) est une entreprise multiservices intervenant dans plusieurs domaines d'activités.

Afin d'améliorer son organisation administrative, commerciale, financière et opérationnelle, BMS souhaite mettre en place un système informatique centralisé permettant de gérer ses différentes activités depuis une seule plateforme.

Le projet consiste à développer le **BMS Management System**, un ERP web intégré à un site institutionnel public.

La solution doit permettre de centraliser les informations, automatiser les opérations, améliorer le suivi des clients, des agents, des institutions et des commandes, contrôler les mouvements financiers et matériels et faciliter la production de documents administratifs.

## 1.2. Objectifs généraux

Le système devra permettre de :

- Centraliser les opérations de BMS.
- Digitaliser les processus administratifs.
- Gérer les dossiers et les demandes des agents, des particuliers et des institutions pris en charge par BMS.
- Organiser les activités commerciales.
- Gérer les devis, commandes et ventes.
- Administrer les opérations de caisse.
- Suivre les dépenses et les recettes.
- Gérer les stocks et les équipements.
- Planifier et suivre la production.
- Assurer le suivi des machines.
- Gérer les employés et les responsabilités.
- Générer automatiquement les documents professionnels.
- Améliorer la traçabilité des opérations.
- Produire des rapports de gestion.
- Permettre une évolution future vers plusieurs établissements.

## 1.3. Périmètre général

Le projet comprend deux espaces complémentaires :

**A. Site web public**

Présentation de l'entreprise, de ses activités, de ses services et réception des demandes de devis.

**B. ERP interne**

Gestion administrative, commerciale, financière, logistique, de production et des ressources humaines.

Les deux espaces partageront les services métier nécessaires, mais auront des interfaces, des autorisations et des niveaux d'accès distincts.

## 1.4. Hors périmètre

- Registre des visiteurs physiques : enregistrement des entrées et sorties dans les locaux, badges, contrôle d'accès physique.
- Comptabilité générale complète (voir section 15.1 et 28).
- Paiement en ligne et e-commerce sur le site public dans la première version (voir section 19.4).

---

# 2. PRINCIPES DE CONCEPTION ET D'ORGANISATION

Le système reposera sur les principes suivants :

1. Une seule plateforme pour les activités de BMS.
2. Une base de données centrale.
3. Une gestion des droits par utilisateur et par rôle.
4. Une séparation entre les opérations commerciales, financières et de production.
5. Une traçabilité des opérations importantes.
6. Une numérotation automatique des documents.
7. Une conservation de l'historique des transactions.
8. Une architecture évolutive.
9. Une interface responsive.
10. Une gestion centralisée des paramètres de l'entreprise.
11. Un référentiel unique des tiers (personnes et organisations) partagé par l'Accueil, le CRM, les RH et les autres modules : pas de systèmes de fiches indépendants par module.
12. Chaque opération est validée et exécutée par son module responsable ; l'accueil peut l'initier, la transmettre et la consulter selon ses permissions.

## 2.1. Organisation des établissements

Au lancement, le système sera utilisé par un seul établissement.

Cependant, l'architecture devra permettre l'ajout de plusieurs agences ou établissements ultérieurement.

Chaque opération importante devra être associée à un établissement et, lorsque cela est pertinent, à un service ou une unité d'activité.

---

# 3. ARCHITECTURE TECHNIQUE

## 3.1. Technologies recommandées

- Backend : PHP 8.x.
- Base de données : MySQL 8 (ou MariaDB compatible).
- Accès aux données : PDO.
- Frontend : HTML5, CSS3 et JavaScript.
- Architecture : MVC modulaire.
- Hébergement : VPS Linux.
- Serveur web : Apache ou Nginx.
- Versionnement : Git.
- Génération des documents : PDF et formats imprimables HTML.
- Interface : responsive desktop, tablette et mobile.

Le projet ne nécessite pas obligatoirement Laravel ou un autre framework lourd. Les dépendances externes devront être justifiées par un besoin fonctionnel ou technique.

## 3.2. Architecture applicative

Le système devra être organisé en modules indépendants partageant les mêmes services centraux.

Structure indicative :

```text
bms-management/
├── app/
│   ├── Core/
│   ├── Middleware/
│   ├── Shared/
│   ├── Modules/
│   │   ├── Dashboard/
│   │   ├── Organization/
│   │   ├── Parties/          (référentiel des tiers : personnes, organisations, téléphones)
│   │   ├── Reception/        (Accueil : catégories, demandes, suivi)
│   │   ├── CRM/
│   │   ├── Services/
│   │   ├── Sales/
│   │   ├── POS/
│   │   ├── Orders/
│   │   ├── Production/
│   │   ├── Machines/
│   │   ├── Inventory/
│   │   ├── Procurement/
│   │   ├── Finance/
│   │   ├── HR/
│   │   ├── Documents/
│   │   ├── Reports/
│   │   ├── Website/
│   │   └── Administration/
│   └── Views/
├── config/
├── database/
│   ├── migrations/
│   ├── seeders/
│   └── schema/
├── public/
│   ├── index.php
│   └── assets/
├── routes/
├── storage/
│   ├── documents/
│   ├── uploads/
│   ├── invoices/
│   ├── logs/
│   └── backups/
├── tests/
├── scripts/
├── .env.example
└── README.md
```

Cette structure est indicative. L'implémentation devra tenir compte de l'architecture existante si le projet est déjà commencé.

---

# 4. GESTION DES UTILISATEURS, RÔLES ET AUTORISATIONS

Le système devra proposer une gestion centralisée des comptes et des permissions.

## 4.1. Rôles principaux

- Super Administrateur.
- Directeur général.
- Assistant de direction.
- Responsable administratif et commercial.
- Responsable Accueil et Réception.
- Agent d'accueil / Réceptionniste.
- Responsable commercial.
- Caissier.
- Responsable de production.
- Graphiste.
- Opérateur machine.
- Magasinier.
- Responsable financier.
- Comptable.
- Responsable RH.
- Éditeur du site web.

Les rôles seront configurables et pourront être combinés selon les besoins de l'entreprise.

**Distinction obligatoire :** un rôle ERP détermine ce qu'un utilisateur connecté peut faire. La catégorie « Agent » de l'accueil désigne un employé de BMS en tant que demandeur. Un agent peut être enregistré dans le système sans compte de connexion ; un utilisateur ERP peut aussi être un agent demandeur, sa fiche employé et son compte restant alors reliés à la même personne.

### Rôles du module Accueil

| Rôle | Responsabilités |
|---|---|
| **Agent d'accueil / Réceptionniste** | Identifier la catégorie du demandeur, rechercher la fiche, créer une fiche dans les limites autorisées, enregistrer la demande, choisir le service, proposer ou effectuer l'affectation si autorisé, suivre l'évolution, informer le demandeur, générer les documents autorisés, effectuer les encaissements autorisés. |
| **Responsable Accueil et Réception** | Mêmes fonctions, plus : supervision de toutes les demandes de l'accueil, affectation et réaffectation, clôture, consultation des historiques et indicateurs de l'accueil. |
| **Responsable de service** (commercial, production, magasin, finance, RH, administration) | Traitement des demandes affectées à son service, transformation en opération dans son module, mise à jour du statut. |

## 4.2. Gestion des permissions

Les permissions devront être granulaires.

Exemples :

```text
reception.request.create
reception.request.view
reception.request.view_all
reception.request.assign
reception.request.update
reception.request.close
reception.party.search
reception.particulier.create
reception.institution.create
reception.agent.view
reception.history.view
reception.documents.view
reception.payment.collect
reception.payment.partial
reception.receipt.print
reception.cash_session.open
reception.cash_session.close

parties.person.update
parties.phone.manage
parties.merge.review

crm.customer.view
crm.customer.manage

sales.quote.create
sales.quote.approve
sales.order.create
sales.order.update

production.order.create
production.order.assign
production.order.update
production.order.view_readonly
production.quality.validate

inventory.stock.view
inventory.stock.request
inventory.stock.issue
inventory.stock.receive

finance.expense.request
finance.expense.create
finance.expense.approve
finance.payment.view
finance.refund.approve

hr.employee.view
hr.employee.manage

documents.create
documents.print
documents.archive
```

Les permissions devront être vérifiées côté serveur, et pas uniquement dans l'interface. Le masquage d'un menu ne constitue jamais une protection suffisante.

## 4.3. Traçabilité des utilisateurs

Chaque opération sensible devra enregistrer :

- Utilisateur responsable.
- Date et heure.
- Établissement.
- Action effectuée.
- Ancienne et nouvelle valeur lorsque nécessaire.
- Référence de l'opération concernée.

---

# 5. TABLEAU DE BORD ET INDICATEURS

Le tableau de bord général devra présenter :

- Chiffre d'affaires.
- Ventes de caisse.
- Devis en attente.
- Commandes en cours.
- Commandes terminées.
- Paiements reçus.
- Créances clients.
- Dépenses.
- Situation des caisses.
- Alertes de stock.
- État des machines.
- Production en cours.
- Activité des employés.
- Demandes reçues à l'accueil, par catégorie (Agent, Particulier, Institution) et par statut.

Les indicateurs devront être calculés à partir des opérations validées.

Les informations visibles dépendront du rôle de l'utilisateur.

---

# 6. MODULE ACCUEIL ET RÉCEPTION

## 6.1. Objectif

L'accueil est le point d'entrée centralisé des demandes adressées à BMS.

Il assure la gestion administrative, commerciale et opérationnelle des personnes et organisations prises en charge par BMS, réparties en trois catégories : **Agent**, **Particulier** et **Institution**.

Le module Accueil n'est pas un système de gestion des visiteurs : il n'enregistre ni les entrées et sorties physiques dans les locaux, ni un registre de présence des visiteurs.

Il permet de :

- Identifier la catégorie du demandeur.
- Rechercher un dossier ou une fiche existante.
- Enregistrer une nouvelle demande.
- Créer ou retrouver la fiche correspondante.
- Identifier le service concerné.
- Affecter la demande à un responsable.
- Suivre le traitement de la demande.
- Enregistrer les opérations réalisées.
- Consulter l'historique.
- Générer les documents nécessaires.
- Effectuer certaines opérations d'encaissement selon les permissions.

## 6.2. Les trois catégories de demandeurs

Les trois catégories reposent sur le référentiel unique des tiers (section 7.3). Elles ne constituent pas trois CRM indépendants : une même personne est identifiée une seule fois, et chaque catégorie ajoute les informations qui lui sont propres.

### A. Agent

Agents et employés de BMS. La fiche de référence est la fiche employé du module Ressources humaines (section 17). L'accueil n'en consulte que les informations d'identification nécessaires.

Informations :

- Identification de l'agent (nom, prénom, téléphone).
- Matricule ou identifiant interne, si applicable.
- Service ou département.
- Fonction.

Demandes et suivi :

- Demande administrative.
- Demande interne.
- Demande de matériel ou de fourniture.
- Demande de sortie de caisse, selon autorisation.
- Suivi du traitement.
- Historique des opérations.

Un agent peut être enregistré dans le système sans disposer d'un compte de connexion ERP.

L'accueil n'a pas accès aux données RH confidentielles de l'agent (contrat, salaire, évaluations, documents RH), sauf permission explicite.

### B. Particulier

Clients individuels.

Informations :

- Nom et prénom.
- Numéro de téléphone.
- Adresse.
- E-mail.
- Demande ou prestation souhaitée.
- Devis associés.
- Commandes associées.
- Paiements.
- Documents.
- Historique des opérations.

Le système devra rechercher une fiche existante avant d'en créer une nouvelle (section 7.2).

### C. Institution

Organisations et personnes morales : entreprises, administrations publiques, établissements, associations et autres organisations clientes ou partenaires.

Informations :

- Dénomination de l'institution.
- Type d'organisation.
- Numéro d'identification, si applicable.
- Adresse.
- Téléphone.
- E-mail.
- Nom du représentant ou contact principal.
- Fonction du représentant.
- Demandes.
- Devis.
- Commandes.
- Factures.
- Paiements.
- Documents contractuels.
- Historique des opérations.

Une institution peut disposer de plusieurs contacts associés. Chaque contact est une personne du référentiel des tiers, reliée à l'institution avec sa fonction. Une demande d'institution indique, lorsque c'est connu, le contact qui l'a transmise.

## 6.3. Fonctionnalités

- Sélection de la catégorie du demandeur.
- Recherche globale : nom, dénomination, numéro de téléphone, e-mail, matricule, numéro de dossier ou de document.
- Ouverture de la fiche existante.
- Création d'une fiche selon les champs obligatoires de la catégorie, si l'utilisateur y est autorisé.
- Enregistrement d'une demande ou d'une opération.
- Sélection du service concerné.
- Affectation à un responsable ou à un employé.
- Gestion des rendez-vous liés à une demande.
- Suivi des réclamations.
- Suivi des commandes.
- Consultation des demandes en attente, affectées, en cours et clôturées.
- Historique par fiche et par demande.
- Génération et consultation des documents autorisés.
- Encaissements autorisés (section 6.9).
- Notifications.

## 6.4. Types de demandes

Types communs :

- Demande d'information.
- Demande de devis.
- Demande de prestation.
- Réclamation.
- Rendez-vous.
- Suivi de commande.
- Retrait de commande.
- Demande administrative.
- Demande à la direction.
- Autre.

Types propres à la catégorie Agent :

- Demande interne.
- Demande de matériel ou de fourniture.
- Demande de sortie de caisse, selon autorisation.

La liste des types et leur disponibilité par catégorie seront paramétrables par l'administration.

## 6.5. Statuts des demandes

```text
Nouvelle
   ↓
Affectée
   ↓
En cours
   ↓
En attente
   ↓
Résolue
   ↓
Clôturée
```

Une demande peut également être **Annulée**, avec un motif obligatoire. Une demande n'est jamais supprimée.

Chaque changement de statut est historisé (utilisateur, date, ancien et nouveau statut, commentaire).

## 6.6. Workflow du module Accueil

```text
1. L'agent d'accueil ouvre le module Accueil.
        ↓
2. Il sélectionne la catégorie : Agent, Particulier ou Institution.
        ↓
3. Il recherche la personne ou l'organisation dans la base.
        ↓
4. Fiche trouvée → il ouvre la fiche.
5. Fiche absente → il crée une nouvelle fiche selon les champs obligatoires.
        ↓
6. Il enregistre la demande ou l'opération.
        ↓
7. Il sélectionne le service concerné.
        ↓
8. Il affecte la demande au responsable compétent.
        ↓
9. Le responsable traite la demande dans son module.
        ↓
10. L'accueil consulte son évolution et informe le demandeur.
        ↓
11. La demande est clôturée après traitement.
```

Les demandes ne deviennent jamais automatiquement des ventes, des commandes ou des dépenses. Une validation et une transformation explicite dans le module métier concerné sont nécessaires.

## 6.7. Transmission vers les modules responsables

| Situation | Initiée par l'accueil | Module responsable | Résultat après validation |
|---|---|---|---|
| Un particulier ou une institution demande une prestation ou un devis | Demande de devis / de prestation | Commercial | Devis, puis commande après acceptation |
| Une institution transmet une commande | Demande avec pièces jointes | Commercial | Commande après validation |
| Une demande concerne une commande à produire | Bon de production saisi avec le client (section 11.3) | Production | Bon de production créé par le responsable de production |
| Un agent demande du matériel ou des fournitures | Demande de matériel | Stock | Bon de sortie après validation du magasin |
| Un agent demande une sortie de caisse | Demande de sortie de caisse | Finance | Sortie de caisse approuvée, puis décaissée, avec bon de sortie de caisse |
| Un agent dépose une demande administrative interne | Demande administrative | Administration / RH | Traitement et réponse tracés |
| Un client règle un montant | Encaissement autorisé | Finance | Paiement et reçu |
| Un client retire sa commande | Retrait de commande | Commandes / Livraison | Preuve de remise |

Chaque opération créée dans un module responsable conserve la référence de la demande d'origine.

## 6.8. Interface utilisateur

L'interface doit être simple, professionnelle, rapide à utiliser et adaptée au travail quotidien d'un agent d'accueil.

La page d'accueil du module propose trois accès clairement identifiés :

- **Agents**
- **Particuliers**
- **Institutions**

Elle propose également :

- Nouvelle demande.
- Demandes en attente.
- Demandes affectées.
- Demandes en cours.
- Demandes clôturées.
- Recherche globale.
- Historique.
- Documents.
- Encaissements autorisés.
- Notifications.

Principes d'ergonomie :

- La recherche précède toujours la création : la saisie d'un numéro de téléphone retrouve la fiche existante et remplit automatiquement les informations autorisées.
- Les formulaires n'affichent que les champs de la catégorie choisie.
- Les documents papier de BMS sont reproduits à l'écran sous une forme proche du modèle officiel.

## 6.9. Encaissements à l'accueil

Un agent d'accueil pourra collecter certains paiements si les permissions nécessaires lui sont attribuées.

Fonctionnalités autorisables :

- Consultation des montants autorisés.
- Encaissement d'un paiement.
- Encaissement partiel.
- Encaissement d'un acompte.
- Impression d'un reçu.
- Consultation de ses propres transactions.
- Ouverture et clôture d'une caisse si autorisées.
- Soumission d'une demande de remboursement.

Restrictions par défaut :

- Pas de suppression de paiement validé.
- Pas de modification libre d'une transaction validée.
- Pas de remboursement sans autorisation.
- Pas d'accès automatique à la trésorerie globale.
- Pas de modification libre des tarifs.

Les paiements de l'accueil devront utiliser le même moteur financier que les autres modules.

## 6.10. Sécurité et permissions de l'accueil

Un agent d'accueil ne peut effectuer que les opérations autorisées. Il n'a pas automatiquement accès :

- À toutes les données financières.
- Aux salaires.
- Aux dossiers confidentiels.
- Aux validations de dépenses.
- Aux remboursements.
- Aux modifications de transactions validées.
- Aux opérations techniques de production.

Il peut consulter le bon de production d'un client ou d'une commande de son établissement, en lecture seule, sans modifier les informations techniques sans autorisation.

Ces règles sont appliquées côté serveur.

---

# 7. MODULE CRM – CLIENTS ET RELATIONS COMMERCIALES

Le CRM centralisera les informations commerciales des clients particuliers et des institutions. Il s'appuie sur le référentiel unique des tiers (section 7.3) et partage les fiches de l'accueil.

## 7.1. Fiche client

- Nom ou dénomination.
- Catégorie : Particulier ou Institution.
- Téléphone(s).
- E-mail.
- Adresse.
- Type de client (prospect, client).
- Contacts associés (institutions).
- Historique des demandes et des opérations.
- Devis.
- Commandes.
- Factures.
- Paiements.
- Créances.
- Notes internes.
- Documents associés.

## 7.2. Gestion des doublons

Le système devra rechercher les fiches existantes avant toute création.

Les demandes reçues par l'accueil et sur le site public devront pouvoir être reliées à une fiche existante.

Deux personnes ou deux fiches ne sont jamais fusionnées automatiquement : un rapprochement est proposé, puis validé par un utilisateur autorisé, avec trace.

## 7.3. Référentiel des tiers et identité centrale

Décision validée (décembre 2026) :

- Chaque personne physique est identifiée une seule fois dans le système, qu'elle soit agent, client particulier, contact d'une institution ou utilisateur ERP.
- Chaque organisation (institution) est identifiée une seule fois.
- Un numéro de téléphone appartient à une seule personne dans tout le système (unicité garantie par la base de données). Il est enregistré sous une forme normalisée internationale ; les indicatifs étrangers sont conservés, les formats ambigus sont refusés.
- Une personne peut avoir plusieurs numéros (un principal, des secondaires). Les changements de numéro sont historisés avec leur motif.
- Une même personne peut avoir une fiche client dans chaque établissement ; elle n'en a qu'une par établissement.
- La recherche par téléphone retrouve la fiche et préremplit uniquement les informations autorisées pour l'utilisateur et le contexte.
- Les conflits hérités (doublons, formats invalides) sont résolus manuellement ; aucune donnée n'est supprimée automatiquement.
- Le nom enregistré doit être un nom réel : un numéro saisi à la place du nom est refusé.

---

# 8. MODULE SERVICES ET CATALOGUE

Le catalogue centralisera les prestations, produits et services proposés par BMS.

Fonctionnalités :

- Gestion des catégories.
- Gestion des activités.
- Gestion des prestations.
- Gestion des produits.
- Tarification.
- Unités de mesure.
- Gestion des coûts.
- Gestion des ressources nécessaires.
- Activation et désactivation des prestations.
- Historique des prix.

Le catalogue devra être configurable pour permettre l'ajout de nouvelles activités sans refonte de l'application.

**Important :** la liste définitive des activités et prestations réelles de BMS devra être validée par la direction avant le paramétrage final.

---

# 9. MODULE COMMERCIAL – DEVIS ET COMMANDES

## 9.1. Gestion des devis

- Création d'un devis, éventuellement depuis une demande de l'accueil.
- Sélection du client (particulier ou institution).
- Ajout de plusieurs prestations ou produits.
- Quantités.
- Prix unitaires.
- Remises autorisées.
- Taxes configurables.
- Délais.
- Conditions de paiement.
- Validité du devis.
- Génération PDF.
- Impression.
- Envoi au client.
- Acceptation ou refus.

Statuts :

```text
Brouillon
Envoyé
En attente
Accepté
Refusé
Expiré
Annulé
```

## 9.2. Gestion des commandes

Un devis accepté pourra être transformé en commande sans ressaisie inutile.

Fonctionnalités :

- Création de commande.
- Référence automatique.
- Association au client.
- Référence de la demande d'origine, le cas échéant.
- Lignes de commande.
- Acompte.
- Solde restant.
- Dates prévues.
- Affectation à la production.
- Suivi de livraison.
- Historique.

Les prix enregistrés sur un devis ou une commande devront rester historiques, même si les tarifs du catalogue changent.

---

# 10. MODULE POS – POINT DE VENTE

Le POS permettra d'effectuer directement des ventes au comptoir.

Fonctionnalités :

- Recherche de produits et prestations.
- Sélection des quantités.
- Calcul automatique des totaux.
- Remises contrôlées.
- Identification du client, notamment par son numéro de téléphone.
- Paiement intégral ou partiel si autorisé.
- Gestion des modes de paiement.
- Impression du reçu.
- Historique des ventes.
- Annulation contrôlée.
- Demande et traitement des remboursements selon permissions.

Les ventes POS et les ventes issues des devis devront partager les mêmes règles commerciales et financières.

---

# 11. MODULE PRODUCTION ET BONS DE PRODUCTION

## 11.1. Objectif

Ce module assurera la planification, l'exécution et le suivi des travaux confiés aux équipes de production.

Il sera notamment utilisé pour les prestations nécessitant une intervention d'un opérateur, d'un graphiste ou d'une machine.

## 11.2. Gestion des ordres de production

Fonctionnalités :

- Création d'un ordre de production.
- Association à une commande.
- Identification du client.
- Désignation du produit ou travail.
- Quantité demandée.
- Spécifications techniques.
- Fichiers et pièces jointes.
- Priorité.
- Responsable.
- Employés affectés.
- Machine concernée.
- Date de lancement.
- Date prévue de fin.
- Consommation des matières.
- Suivi de progression.
- Contrôle qualité.
- Validation finale.

## 11.3. Bon de production numérique

Le bon de production est créé et suivi dans le module Production. Il reprend le modèle papier officiel de BMS (« Bon de production – Fiche de transmission de travaux »).

Contenu minimal :

**En-tête :**
- Logo BMS.
- Dénomination de l'entreprise.
- Coordonnées.
- Numéro du bon.
- Date d'émission.

**Informations générales :**
- Client – numéro (téléphone).
- Référence de commande.
- Tâches à exécuter.
- Travaux (types de travaux à cocher, paramétrables).
- Informations et détails à respecter.
- Dimensions et nombre de pièces.
- Délai de livraison.
- Date de soumission du dossier.

**Informations opérationnelles :**
- Service concerné.
- Responsable de production.
- Machiniste, employé ou opérateur affecté.
- Machine utilisée, si applicable.
- Matières nécessaires.
- Instructions particulières.

**Zone de suivi :**
- État : en cours / terminé.
- Date de début.
- Progression.
- Date de fin.
- Résultat et contrôle qualité.
- Observations.

**Signatures :**
- Responsable commercial ou administratif.
- Responsable de production.
- Opérateur.
- Contrôle qualité, si applicable.

Le modèle devra être configurable pour correspondre au document papier officiel de BMS.

**Initiation par l'accueil :** l'accueil ou le commercial peut saisir, avec le client, les rubriques du bon (tâches, travaux, détails, dimensions, nombre, délai souhaité). Cette saisie est enregistrée avec la demande. Elle est reprise par le responsable de production lors de la création du bon, qui la vérifie et la complète. Le numéro de bon est attribué par la Production.

**Consultation par l'accueil :** le bon de production peut être consulté depuis l'accueil lorsqu'il concerne une commande ou un client de son établissement. L'accueil ne peut pas modifier les informations techniques de production sans autorisation.

## 11.4. Workflow de production

```text
Accueil / Commercial : enregistrement de la demande ou de la commande
       ↓
Commande confirmée
       ↓
Responsable de production : validation et création du bon de production
       ↓
Affectation des opérateurs et machines
       ↓
Atelier / Opérateur : démarrage et exécution des travaux
       ↓
Suivi de l'exécution
       ↓
Contrôle qualité : vérification, validation ou reprise
       ↓
Production terminée
       ↓
Accueil / Livraison : information du client et remise de la commande
```

Les modifications d'un bon validé sont tracées. Toute reprise de production doit avoir un motif.

## 11.5. Statuts de production

- Brouillon.
- En attente de validation.
- Validé.
- Planifié.
- En production.
- En pause.
- En contrôle qualité.
- À reprendre.
- Terminé.
- Annulé.

Le statut financier d'une commande devra rester distinct de son statut de production.

---

# 12. MODULE MACHINES ET ÉQUIPEMENTS

Fonctionnalités :

- Enregistrement des machines.
- Catégorie.
- Marque.
- Modèle.
- Numéro de série.
- Date d'acquisition.
- État.
- Affectation.
- Disponibilité.
- Historique d'utilisation.
- Compteurs.
- Maintenance préventive.
- Maintenance corrective.
- Pannes.
- Coûts de maintenance.

Une machine indisponible ne devra pas pouvoir être affectée à un nouvel ordre de production sans autorisation.

---

# 13. MODULE STOCK ET MAGASIN

## 13.1. Gestion des articles

- Produits.
- Matières premières.
- Consommables.
- Fournitures.
- Pièces de rechange.
- Équipements.

## 13.2. Fonctionnalités

- Entrées de stock.
- Sorties de stock.
- Demandes de matériel ou de fournitures (production, agents via l'accueil).
- Transferts.
- Inventaires.
- Ajustements contrôlés.
- Lots.
- Alertes de stock faible.
- Historique des mouvements.
- Réservations de matières pour la production.

Le stock négatif sera interdit par défaut.

Les mouvements validés ne seront pas supprimés : les corrections devront être effectuées par des mouvements compensatoires autorisés.

Une demande de matériel transmise par l'accueil ne produit aucun mouvement de stock avant validation par le magasin.

---

# 14. MODULE DOCUMENTS ADMINISTRATIFS ET OPÉRATIONNELS

Ce module est une composante centrale du BMS Management System.

Il devra permettre de créer, numéroter, imprimer, signer, archiver et retrouver les documents utilisés par BMS, en remplacement des documents papier actuels.

Chaque document dispose d'une numérotation automatique, d'un historique, de droits d'accès, d'un statut et d'une traçabilité des validations.

## 14.1. Documents obligatoires à intégrer

### Responsabilité des modules

| Document | Module responsable | Rôle de l'accueil |
|---|---|---|
| Bon de sortie | Stock (et Administration) | Initier la demande, consulter, transmettre selon permissions |
| Bon de sortie de caisse | Finance | Initier la demande de sortie, consulter selon permissions |
| Bon de production | Production | Saisir la demande avec le client, consulter en lecture seule |
| Impression et archivage | Documents | Imprimer les documents autorisés |

L'accueil peut initier, consulter ou transmettre ces opérations selon ses permissions, mais ne remplace pas les modules responsables.

### A. Bon de sortie de caisse

Le système devra reproduire le modèle de bon de sortie de caisse présenté par BMS.

Champs :

- Numéro automatique.
- Date.
- Nature de l'opération (lignes numérotées).
- Montant.
- Total de sortie de caisse.
- Service demandeur.
- Direction générale.
- Comptabilité.
- Bénéficiaire.
- Signatures.

Le document devra être associé à une opération financière enregistrée dans le module Finance.

### B. Bon de sortie

Le système devra reproduire le modèle de bon de sortie présenté par BMS.

Champs :

- Numéro automatique.
- Date.
- Bénéficiaire (« Doit »).
- Désignation.
- Quantités.
- Motif de sortie.
- Responsable.
- Signatures des personnes autorisées.

Le document devra être associé à un mouvement de stock lorsqu'il concerne une sortie de matériel ou de marchandises.

### C. Bon de production

Le document sera généré depuis le module Production (section 11.3).

Il devra inclure les informations du client, de la commande, du travail à réaliser, des quantités, des spécifications techniques, des responsables, des dates et des validations.

## 14.2. Autres documents à gérer

- Devis.
- Commandes.
- Factures.
- Reçus.
- Bons de livraison.
- Bons de réception.
- Bons de transfert.
- Fiches de stock.
- Rapports de production.
- Fiches de maintenance.
- Documents administratifs.
- Documents RH.
- Documents fournisseurs.
- Documents contractuels des institutions.

## 14.3. Numérotation automatique

Chaque catégorie de document devra disposer d'une séquence indépendante et configurable.

Exemples indicatifs :

```text
BS-2026-000001
BSC-2026-000001
BP-2026-000001
DEV-2026-000001
CMD-2026-000001
FAC-2026-000001
REC-2026-000001
BL-2026-000001
```

Les préfixes et formats définitifs seront configurables par l'administration.

La numérotation devra être unique, sécurisée contre les doublons et gérée de manière transactionnelle.

## 14.4. Impression et archivage

Le système devra proposer :

- Aperçu avant impression.
- Impression A4.
- Impression selon les formats configurés.
- Export PDF.
- Téléchargement autorisé.
- Archivage numérique.
- Recherche par numéro.
- Recherche par client, agent ou institution.
- Recherche par date.
- Recherche par utilisateur.
- Historique des validations.
- Gestion des versions lorsque le document peut être modifié avant validation.

Les documents validés ne devront pas être modifiés silencieusement. Une correction devra laisser une trace et, lorsque nécessaire, produire une nouvelle version ou un document rectificatif.

## 14.5. Gestion des signatures

Le système devra permettre :

- Signature manuscrite sur document imprimé.
- Identification des signataires.
- Enregistrement de la validation électronique par utilisateur.
- Date et heure de validation.
- Conservation de la preuve de validation.

Une validation électronique interne ne devra pas être présentée automatiquement comme une signature électronique juridiquement qualifiée.

---

# 15. MODULE FINANCE ET TRÉSORERIE

## 15.1. Objectif

La première version couvrira la gestion financière et la trésorerie opérationnelle.

Elle ne devra pas être présentée comme un logiciel de comptabilité générale complète.

## 15.2. Fonctionnalités

- Caisses.
- Sessions de caisse.
- Encaissements.
- Paiements partiels.
- Acomptes.
- Dépenses.
- Catégories de dépenses.
- Remboursements.
- Transferts de fonds.
- Comptes bancaires.
- Mobile Money.
- Créances clients.
- Dettes fournisseurs.
- Rapports journaliers.
- Rapports mensuels.
- Journal des transactions.

## 15.3. Gestion des sorties de caisse

Une sortie de caisse devra comporter :

- Référence.
- Date.
- Caisse concernée.
- Montant.
- Motif.
- Catégorie.
- Bénéficiaire.
- Demandeur.
- Demande d'accueil d'origine, le cas échéant.
- Validateur.
- Justificatif.
- Statut.
- Bon de sortie de caisse associé.

Workflow :

```text
Demande de sortie (Finance, ou accueil pour un agent, selon autorisation)
       ↓
Vérification
       ↓
Approbation selon les permissions
       ↓
Décaissement
       ↓
Enregistrement financier
       ↓
Génération du bon de sortie de caisse
       ↓
Archivage
```

Une sortie de caisse validée devra être liée à une seule opération financière correspondante afin d'éviter les doubles enregistrements.

## 15.4. Gestion des sessions de caisse

- Utilisateur.
- Caisse.
- Établissement.
- Heure d'ouverture.
- Fonds initial.
- Encaissements.
- Décaissements autorisés.
- Solde théorique.
- Montant compté.
- Écart.
- Heure de clôture.

Les sessions clôturées ne devront pas être modifiées sans procédure d'ajustement autorisée.

## 15.5. Règles financières

- Chaque paiement doit être traçable.
- Chaque remboursement doit référencer le paiement initial.
- Les allocations ne doivent pas dépasser le montant disponible.
- Les transactions validées doivent être conservées.
- Les opérations sensibles doivent être enregistrées dans une transaction de base de données.
- Les mouvements de caisse doivent être rapprochables.
- Aucune opération financière ne doit être modifiée silencieusement.

---

# 16. MODULE ACHATS ET FOURNISSEURS

Fonctionnalités :

- Fiches fournisseurs.
- Demandes d'achat.
- Bons de commande fournisseur.
- Réception des marchandises.
- Contrôle des quantités.
- Factures fournisseurs.
- Suivi des paiements.
- Dettes fournisseurs.
- Historique des achats.

Les réceptions de marchandises devront alimenter le stock après validation.

---

# 17. MODULE RESSOURCES HUMAINES

Fonctionnalités :

- Fiches employés (référence de la catégorie Agent de l'accueil).
- Matricule ou identifiant interne.
- Postes et fonctions.
- Départements.
- Contrats.
- Affectations.
- Présences.
- Absences.
- Congés.
- Horaires.
- Documents RH.
- Suivi des performances.

La gestion de la paie pourra être prévue dans une phase ultérieure selon les besoins et les obligations applicables.

Un employé ne devra pas nécessairement disposer d'un compte utilisateur ERP.

Les données RH confidentielles (contrats, salaires, évaluations, documents RH) ne sont visibles que par les utilisateurs autorisés ; l'accueil ne voit que les informations d'identification de l'agent.

---

# 18. MODULE LIVRAISON ET REMISE DES COMMANDES

Fonctionnalités :

- Planification des livraisons.
- Bons de livraison.
- Adresse.
- Responsable de livraison.
- Date prévue.
- Date effective.
- Confirmation de réception.
- Nom du réceptionnaire.
- Signature ou preuve de remise.
- Historique.

Le retrait d'une commande au comptoir devra également être enregistré afin d'assurer la traçabilité de la remise au client.

---

# 19. SITE WEB PUBLIC BMS

## 19.1. Objectif

Le site public devra présenter BMS et permettre aux internautes de découvrir ses activités et de soumettre des demandes commerciales.

## 19.2. Pages

- Accueil.
- À propos.
- Services.
- Détails des prestations.
- Équipements publiables.
- Portfolio.
- Actualités.
- FAQ.
- Contact.
- Demande de devis.
- Mentions légales.
- Politique de confidentialité.

## 19.3. Gestion des contenus

Le CMS interne devra permettre :

- Création de pages.
- Modification.
- Publication.
- Dépublication.
- Gestion des images.
- Gestion des actualités.
- Gestion des services publiés.
- Gestion du portfolio.
- Gestion des menus.
- Gestion SEO.

## 19.4. Demande de devis en ligne

Le formulaire devra recueillir :

- Catégorie : particulier ou institution.
- Nom ou dénomination.
- Téléphone.
- E-mail.
- Service demandé.
- Description.
- Quantité.
- Dimensions, si nécessaires.
- Date souhaitée.
- Pièces jointes.

Les demandes seront enregistrées comme demandes à traiter par le personnel, puis rapprochées d'une fiche existante ou rattachées à une nouvelle fiche après vérification.

Le site public ne devra pas proposer de paiement en ligne ni de commande e-commerce dans la première version.

Les demandes publiques ne devront jamais déclencher automatiquement une vente ou un ordre de production sans validation interne.

---

# 20. NOTIFICATIONS ET COMMUNICATION INTERNE

Le système devra proposer :

- Notifications de nouvelles demandes.
- Affectations de demandes et de tâches.
- Changements de statut des demandes suivies par l'accueil.
- Alertes de production.
- Alertes de stock.
- Notifications de paiements.
- Rappels de rendez-vous.
- Alertes de maintenance.
- Notifications de validation.
- Alertes de commandes prêtes.

Les notifications devront respecter les droits d'accès et être consultables depuis l'interface.

Les canaux externes comme SMS, e-mail ou WhatsApp pourront être intégrés progressivement.

---

# 21. RAPPORTS ET STATISTIQUES

Le système devra générer des rapports sur :

- Ventes.
- Devis.
- Commandes.
- Encaissements.
- Décaissements.
- Dépenses.
- Créances.
- Caisse.
- Stock.
- Production.
- Machines.
- Achats.
- Clients (particuliers et institutions).
- Activité des employés.
- Demandes de l'accueil : par catégorie, type, service, statut et délai de traitement.

Les rapports devront être filtrables par période, établissement, service, catégorie et utilisateur selon les autorisations.

Les exports PDF et Excel pourront être proposés.

---

# 22. SÉCURITÉ ET PROTECTION DES DONNÉES

Exigences :

- Authentification sécurisée.
- Hachage des mots de passe.
- Réinitialisation sécurisée du mot de passe (lien à usage unique et à durée limitée).
- Protection CSRF.
- Protection XSS.
- Requêtes SQL préparées.
- Contrôle des permissions côté serveur.
- Gestion sécurisée des sessions.
- Déconnexion après inactivité.
- Protection contre les tentatives de connexion abusives.
- Limitation des recherches automatisées (par exemple la recherche par téléphone) pour éviter l'énumération des fiches.
- Minimisation des données affichées selon le rôle et le contexte : les données RH et privées ne sont jamais exposées à un utilisateur non autorisé.
- Journalisation des actions sensibles.
- Validation des fichiers téléversés.
- Stockage des documents privés hors du répertoire public.
- HTTPS obligatoire en production.
- Sauvegardes régulières.

Les sauvegardes devront couvrir la base de données et les documents, avec une procédure de restauration testée.

Un utilisateur ayant des opérations historiques ne doit pas être supprimé : il est désactivé.

---

# 23. EXIGENCES NON FONCTIONNELLES

## 23.1. Ergonomie

- Interface professionnelle.
- Navigation claire.
- Tableau de bord adapté au rôle.
- Formulaires cohérents, limités aux champs utiles.
- Recherche avant création, avec remplissage automatique.
- Messages de confirmation et d'erreur.
- Interfaces desktop, tablette et mobile.
- Impression optimisée des documents.

## 23.2. Performance

- Pagination des listes.
- Indexation de la base.
- Optimisation des requêtes.
- Chargement progressif des données volumineuses.
- Optimisation des images.
- Gestion des fichiers lourds.

## 23.3. Fiabilité

- Transactions SQL pour les opérations financières et de stock.
- Prévention des doubles soumissions.
- Historique des changements.
- Gestion des erreurs.
- Tests automatisés.
- Sauvegardes et restauration.
- Migrations de base de données réversibles et sans perte de données.

---

# 24. STRUCTURE INDICATIVE DE LA BASE DE DONNÉES

Les tables définitives seront établies après modélisation relationnelle. Les noms ci-dessous sont indicatifs ; une implémentation existante peut utiliser d'autres noms si la structure est équivalente.

## Organisation
- companies
- branches
- departments
- business_units

## Utilisateurs
- users (compte de connexion, relié à une personne du référentiel)
- roles
- permissions
- user_roles
- role_permissions
- audit_logs

## Référentiel des tiers (nouveau en 2.1)
- parties : référentiel unique ; chaque tiers est soit une personne, soit une organisation (type contrôlé).
- persons : personnes physiques (un enregistrement par personne, lié 1–1 à parties).
- person_phones : numéros normalisés, principal et secondaires ; contrainte d'unicité globale sur le numéro.
- person_phone_history : historique des numéros (ancien, nouveau, motif, auteur).
- organizations : institutions (dénomination, type d'organisation, numéro d'identification ; lié 1–1 à parties).
- organization_types : types d'organisation paramétrables.
- organization_contacts : contacts d'une institution (organisation, personne, fonction, contact principal).
- party_addresses : adresses des tiers.

## Accueil (révisé en 2.1)
- reception_requests : demande (numéro, établissement, catégorie du demandeur, tiers demandeur, contact de l'institution le cas échéant, type, objet, détails, service concerné, responsable, statut, dates).
- reception_request_types : types de demandes et catégories pour lesquelles ils sont disponibles.
- reception_request_assignments : historique des affectations (service, responsable, auteur, date).
- reception_request_history : journal chronologique de la demande (changements de statut, notes, opérations réalisées, auteur, date).
- appointments : rendez-vous, rattachés à une demande.
- reception_request_attachments : pièces jointes d'une demande.

Tables retirées par rapport à la version 2.0 :

| Table v2.0 | Décision | Justification |
|---|---|---|
| visitors | Supprimée | La gestion des visiteurs physiques est hors périmètre ; les demandeurs sont des tiers du référentiel unique. |
| reception_visits | Supprimée | Pas de registre des entrées et sorties ; l'historique utile est celui des demandes. |
| complaints | Fusionnée dans reception_requests | Une réclamation est un type de demande, avec le même cycle de vie ; la fonction « suivi des réclamations » est conservée. |
| reception_notes | Fusionnée dans reception_request_history | Un seul journal chronologique par demande évite deux historiques concurrents ; les notes sont conservées comme entrées de ce journal. |
| customer_contacts | Remplacée par organization_contacts | Les contacts sont des personnes du référentiel, rattachées à l'institution avec leur fonction. |
| customer_addresses | Remplacée par party_addresses | Adresses communes à tous les tiers. |
| reception_request_assignments, reception_request_history | Conservées | Revues pour référencer le tiers et la catégorie de la demande. |

## CRM
- customers : profil client d'un tiers (particulier ou institution) dans un établissement ; une fiche par tiers et par établissement.
- customer_notes

## Ressources humaines
- employees : fiche employé (personne, matricule, département, fonction) ; référence de la catégorie Agent.
- employee_contracts
- employee_documents
- attendances
- leaves

## Catalogue
- services
- service_categories
- service_prices
- inventory_items
- units_of_measure

## Commercial
- quotations (référence de la demande d'origine, facultative)
- quotation_items
- orders
- order_items
- sales_invoices
- sales_invoice_items

## POS
- pos_sales
- pos_sale_items
- pos_registers

## Production
- work_orders
- work_order_items
- work_order_steps
- production_logs
- production_assignments
- production_materials
- quality_checks

## Machines
- machines
- machine_counters
- machine_assignments
- machine_maintenance

## Stock
- warehouses
- inventory_lots
- stock_movements
- stock_reservations
- stock_counts
- material_requests (référence de la demande d'origine, facultative)
- material_request_items

## Finance
- cash_registers
- cash_sessions
- payments
- payment_allocations
- refunds
- expenses (référence de la demande d'origine, facultative)
- expense_categories
- bank_accounts
- financial_transfers

## Achats
- suppliers
- purchase_orders
- purchase_order_items
- goods_receipts
- supplier_invoices

## Documents
- documents
- document_versions
- document_templates
- document_sequences
- document_signatures
- document_approvals

## Site public
- website_pages
- website_services
- website_articles
- website_media
- website_portfolio
- quote_requests
- quote_request_items
- quote_request_files

## Système
- notifications
- system_settings
- system_logs
- backup_logs

### Règles de modélisation

- La catégorie d'une demande est cohérente avec le tiers demandeur : Agent → personne disposant d'une fiche employé ; Particulier → personne ; Institution → organisation. Cette cohérence est garantie par des contraintes (clé étrangère vers parties portant le type du tiers) et non par le seul code applicatif.
- Les opérations créées dans les modules métier (devis, commandes, demandes de matériel, sorties de caisse, bons de production) référencent la demande d'origine par une clé étrangère facultative. Aucune référence polymorphe non contrôlée (couple « type / identifiant » libre) ne remplace ces relations.
- Les relations entre documents, commandes, paiements et mouvements de stock devront être conçues avec des contraintes d'intégrité.

---

# 25. RÈGLES DE GESTION TRANSVERSALES

1. Une commande doit avoir une référence unique.
2. Un document validé doit conserver son historique.
3. Un paiement ne peut pas être supprimé librement.
4. Une sortie de caisse doit être liée à un mouvement financier.
5. Un bon de sortie de matériel doit être lié à un mouvement de stock lorsqu'il concerne le stock.
6. Un bon de production doit pouvoir être relié à une commande.
7. Une production terminée ne signifie pas automatiquement que la commande est payée.
8. Une commande livrée doit conserver sa preuve de remise.
9. Un utilisateur ne peut effectuer que les opérations autorisées.
10. Un employé peut avoir plusieurs rôles.
11. Les opérations doivent être rattachées à un établissement.
12. Les documents doivent être consultables selon les permissions.
13. Les prix historiques des documents commerciaux doivent être conservés.
14. Les corrections financières et de stock doivent être traçables.
15. Les demandes du site public doivent être validées avant de devenir des opérations internes.
16. Toute demande de l'accueil porte une catégorie (Agent, Particulier, Institution) et est rattachée à une fiche.
17. Une demande de l'accueil ne devient une vente, une commande, une dépense ou une sortie de stock qu'après validation dans le module responsable.
18. Une personne ou une organisation n'est enregistrée qu'une seule fois ; deux fiches ne sont jamais fusionnées automatiquement.
19. Un numéro de téléphone appartient à une seule personne.
20. Une demande n'est jamais supprimée : elle est clôturée ou annulée avec motif.

---

# 26. PHASAGE DU DÉVELOPPEMENT

## Phase 0 – Analyse et conception

- Validation du cahier des charges.
- Inventaire des processus existants.
- Identification des utilisateurs.
- Cartographie des workflows.
- Architecture technique.
- Modèle conceptuel de données.
- Maquettes UI/UX.
- Modèles des documents BMS.

## Phase 1 – Socle technique et sécurité

- Architecture MVC.
- Authentification.
- Gestion des utilisateurs.
- Rôles et permissions.
- Organisation et établissements.
- Paramètres.
- Journal d'audit.

## Phase 2 – Accueil, référentiel des tiers et CRM

- Référentiel des tiers : personnes, organisations, téléphones.
- Catégories Agent, Particulier, Institution.
- Fiches et contacts des institutions.
- Demandes, types et statuts.
- Affectations et suivi.
- Réclamations et rendez-vous (comme types de demandes).
- Fiches clients.
- Historique.

## Phase 3 – Catalogue et commercial

- Services.
- Tarification.
- Devis.
- Commandes.
- Facturation.

## Phase 4 – POS et Finance

- Point de vente.
- Caisses.
- Sessions.
- Paiements.
- Dépenses.
- Sorties de caisse.
- Bons de sortie de caisse.
- Reçus.
- Rapports de trésorerie.

## Phase 5 – Production et machines

- Ordres de production.
- Bons de production (y compris la saisie à l'accueil et la consultation par l'accueil).
- Affectations.
- Suivi.
- Contrôle qualité.
- Machines.
- Maintenance.

## Phase 6 – Stock et achats

- Magasins.
- Entrées et sorties.
- Demandes de matériel.
- Bons de sortie.
- Inventaires.
- Fournisseurs.
- Achats.
- Réceptions.

## Phase 7 – Documents

- Modèles imprimables.
- Numérotation.
- Génération PDF.
- Archivage.
- Validation.
- Signatures.
- Recherche documentaire.

## Phase 8 – Site public et CMS

- Site institutionnel.
- Pages.
- Services.
- Portfolio.
- Actualités.
- Formulaire de devis.
- Intégration des demandes dans l'ERP.

## Phase 9 – RH et rapports avancés

- Employés.
- Présences.
- Congés.
- Rapports.
- Indicateurs de gestion.

## Phase 10 – Tests et déploiement

- Tests fonctionnels.
- Tests de sécurité.
- Tests d'intégration.
- Tests de charge adaptés.
- Vérification des documents.
- Vérification des droits.
- Sauvegarde et restauration.
- Déploiement VPS.
- Formation des utilisateurs.

---

# 27. CRITÈRES DE VALIDATION ET DE RECETTE

Le système sera considéré fonctionnel lorsque :

- Les utilisateurs peuvent se connecter selon leurs rôles.
- L'accueil peut sélectionner la catégorie du demandeur (Agent, Particulier, Institution), retrouver ou créer sa fiche, enregistrer une demande, l'affecter à un service et suivre son traitement jusqu'à la clôture.
- Une même personne ou organisation n'est pas enregistrée deux fois ; un numéro de téléphone n'est attribué qu'à une seule personne.
- Une institution peut avoir plusieurs contacts.
- Un agent peut être enregistré sans compte de connexion.
- L'accueil n'accède pas aux données RH, financières ou techniques non autorisées (vérifié côté serveur).
- Les demandes peuvent être affectées et clôturées.
- Les demandes transmises deviennent des opérations métier uniquement après validation du module responsable.
- Les paiements à l'accueil sont soumis à des permissions spécifiques.
- Les ventes POS sont opérationnelles.
- Les devis peuvent être transformés en commandes.
- Les paiements et les caisses sont rapprochables.
- Les sorties de caisse sont enregistrées et justifiées.
- Les bons de sortie peuvent être générés et archivés.
- Les sorties de stock correspondent aux mouvements réels.
- Les bons de production peuvent être créés, imprimés et suivis, et consultés en lecture seule par l'accueil.
- Les responsables peuvent affecter des opérateurs et des machines.
- Les contrôles qualité sont enregistrés.
- Les commandes peuvent être livrées avec une preuve de remise.
- Les documents disposent de références uniques.
- Les permissions sont appliquées côté serveur.
- Les sauvegardes peuvent être restaurées.
- Le site public transmet correctement les demandes à l'ERP.

---

# 28. ÉVOLUTIONS FUTURES

L'architecture devra permettre l'ajout progressif de :

- Plusieurs établissements.
- Portail client.
- Paiements en ligne.
- Notifications WhatsApp avancées.
- Application mobile.
- Comptabilité générale en partie double.
- Gestion avancée des contrats.
- Gestion avancée des ressources humaines.
- Tableaux de bord analytiques avancés.
- Intégrations externes.

La comptabilité générale devra être développée dans une phase dédiée, avec validation des exigences comptables et fiscales applicables au Niger par un professionnel compétent.

---

# 29. CONCLUSION

Le BMS Management System devra constituer la plateforme centrale de gestion de Busy Multi Services.

Il réunira les opérations administratives, commerciales, financières, logistiques et de production dans un environnement unique.

L'accueil constituera le point d'entrée des demandes des agents, des particuliers et des institutions. Il identifie le demandeur, retrouve ou crée sa fiche dans un référentiel unique, enregistre et oriente la demande, puis en suit le traitement. Les modules commerciaux, financiers, de stock, de production et RH assureront la validation et le traitement opérationnel des activités.

La gestion documentaire sera transversale et permettra notamment de dématérialiser les bons de sortie, les bons de sortie de caisse et les bons de production actuellement utilisés sur papier.

Le système devra préserver la traçabilité, les responsabilités, les validations et les documents justificatifs de chaque opération.

**Ce cahier des charges Version 2.1 constitue la base de référence pour la conception détaillée, la réalisation, les tests et le déploiement du BMS Management System. Il remplace la version 2.0.**
