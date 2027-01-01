# CAHIER DES CHARGES FONCTIONNEL ET TECHNIQUE
# BMS MANAGEMENT SYSTEM

**Version :** 2.0  
**Entreprise :** Busy Multi Services (BMS)  
**Localisation :** Niger  
**Devise :** Franc CFA (XOF)  
**Type de solution :** ERP de gestion multiservices avec site web institutionnel  
**Architecture :** Application web modulaire  
**Statut :** Cahier des charges consolidé – Base de référence du projet

---

# 1. PRÉSENTATION GÉNÉRALE DU PROJET

## 1.1. Contexte

Busy Multi Services (BMS) est une entreprise multiservices intervenant dans plusieurs domaines d'activités.

Afin d'améliorer son organisation administrative, commerciale, financière et opérationnelle, BMS souhaite mettre en place un système informatique centralisé permettant de gérer ses différentes activités depuis une seule plateforme.

Le projet consiste à développer le **BMS Management System**, un ERP web intégré à un site institutionnel public.

La solution doit permettre de centraliser les informations, automatiser les opérations, améliorer le suivi des clients et des commandes, contrôler les mouvements financiers et matériels et faciliter la production de documents administratifs.

## 1.2. Objectifs généraux

Le système devra permettre de :

- Centraliser les opérations de BMS.
- Digitaliser les processus administratifs.
- Gérer les visiteurs et les clients.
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

## 2.1. Organisation des établissements

Au lancement, le système sera utilisé par un seul établissement.

Cependant, l'architecture devra permettre l'ajout de plusieurs agences ou établissements ultérieurement.

Chaque opération importante devra être associée à un établissement et, lorsque cela est pertinent, à un service ou une unité d'activité.

---

# 3. ARCHITECTURE TECHNIQUE

## 3.1. Technologies recommandées

- Backend : PHP 8.x.
- Base de données : MySQL 8.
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
│   │   ├── Reception/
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

## 4.2. Gestion des permissions

Les permissions devront être granulaires.

Exemples :

```text
reception.visit.create
reception.visit.view
reception.request.create
reception.request.assign
reception.request.close
reception.payment.collect
reception.payment.partial
reception.receipt.print
reception.cash_session.open
reception.cash_session.close

sales.quote.create
sales.quote.approve
sales.order.create
sales.order.update

production.order.create
production.order.assign
production.order.update
production.quality.validate

inventory.stock.view
inventory.stock.issue
inventory.stock.receive

finance.expense.create
finance.expense.approve
finance.payment.view
finance.refund.approve

documents.create
documents.print
documents.archive
```

Les permissions devront être vérifiées côté serveur, et pas uniquement dans l'interface.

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
- Demandes reçues à l'accueil.

Les indicateurs devront être calculés à partir des opérations validées.

Les informations visibles dépendront du rôle de l'utilisateur.

---

# 6. MODULE ACCUEIL ET RÉCEPTION

## 6.1. Objectif

L'accueil constitue le point d'entrée physique centralisé de BMS.

Il devra permettre de recevoir les visiteurs, identifier les clients, enregistrer leurs besoins, les orienter vers les services compétents et suivre leurs demandes.

## 6.2. Fonctionnalités

- Enregistrement des visiteurs.
- Recherche d'un client existant.
- Création d'une fiche client autorisée.
- Enregistrement des visites.
- Identification du motif de visite.
- Création d'une demande.
- Affectation à un service ou un employé.
- Gestion des rendez-vous.
- Suivi des réclamations.
- Suivi des commandes.
- Orientation vers les services.
- Historique des visites.
- Notifications.
- Consultation des demandes en attente.

## 6.3. Catégories de demandes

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

## 6.4. Statuts des demandes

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

Une demande de réception ne doit pas automatiquement devenir une vente ou une commande. Elle devra être qualifiée et transmise au module approprié.

## 6.5. Gestion des paiements à l'accueil

Un réceptionniste pourra collecter certains paiements si les permissions nécessaires lui sont attribuées.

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

---

# 7. MODULE CRM – CLIENTS ET RELATIONS COMMERCIALES

Le CRM centralisera les informations des clients particuliers et professionnels.

## 7.1. Fiche client

- Nom ou raison sociale.
- Téléphone.
- E-mail.
- Adresse.
- Type de client.
- Contacts associés.
- Historique des visites.
- Devis.
- Commandes.
- Factures.
- Paiements.
- Créances.
- Notes internes.
- Documents associés.

## 7.2. Gestion des doublons

Le système devra rechercher les clients existants avant la création d'une nouvelle fiche.

Les demandes reçues par l'accueil et sur le site public devront pouvoir être reliées à une fiche CRM existante.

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

- Création d'un devis.
- Sélection du client.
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
- Identification du client.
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

Le système devra générer un bon de production imprimable contenant au minimum :

**En-tête :**
- Logo BMS.
- Dénomination de l'entreprise.
- Coordonnées.
- Numéro du bon.
- Date d'émission.

**Informations générales :**
- Client.
- Référence de commande.
- Désignation du travail.
- Quantité.
- Spécifications.
- Observations.
- Délai prévu.

**Informations opérationnelles :**
- Service concerné.
- Responsable de production.
- Employé ou opérateur affecté.
- Machine utilisée, si applicable.
- Matières nécessaires.
- Instructions particulières.

**Zone de suivi :**
- Date de début.
- Progression.
- Date de fin.
- Résultat du contrôle qualité.
- Observations.

**Signatures :**
- Responsable commercial ou administratif.
- Responsable de production.
- Opérateur.
- Contrôle qualité, si applicable.

Le modèle devra être configurable pour correspondre au document papier officiel de BMS.

## 11.4. Workflow de production

```text
Commande confirmée
       ↓
Création du bon de production
       ↓
Validation du responsable
       ↓
Affectation des opérateurs et machines
       ↓
Démarrage de la production
       ↓
Suivi de l'exécution
       ↓
Contrôle qualité
       ↓
Validation ou reprise
       ↓
Production terminée
       ↓
Commande prête pour livraison
```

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
- Transferts.
- Inventaires.
- Ajustements contrôlés.
- Lots.
- Alertes de stock faible.
- Historique des mouvements.
- Réservations de matières pour la production.

Le stock négatif sera interdit par défaut.

Les mouvements validés ne seront pas supprimés : les corrections devront être effectuées par des mouvements compensatoires autorisés.

---

# 14. MODULE DOCUMENTS ADMINISTRATIFS ET OPÉRATIONNELS

Ce module est une composante centrale du BMS Management System.

Il devra permettre de créer, numéroter, imprimer, signer, archiver et retrouver les documents utilisés par BMS.

## 14.1. Documents obligatoires à intégrer

### A. Bon de sortie de caisse

Le système devra reproduire le modèle de bon de sortie de caisse présenté par BMS.

Champs :

- Numéro automatique.
- Date.
- Nature de l'opération.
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
- Bénéficiaire.
- Désignation.
- Quantités.
- Motif de sortie.
- Responsable.
- Signatures des personnes autorisées.

Le document devra être associé à un mouvement de stock lorsqu'il concerne une sortie de matériel ou de marchandises.

### C. Bon de production

Le document sera généré depuis le module Production.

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
- Recherche par client.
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
- Validateur.
- Justificatif.
- Statut.
- Bon de sortie de caisse associé.

Workflow :

```text
Demande de sortie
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

- Fiches employés.
- Postes.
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

Le site public devra présenter BMS et permettre aux visiteurs de découvrir ses activités et de soumettre des demandes commerciales.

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

- Nom.
- Téléphone.
- E-mail.
- Service demandé.
- Description.
- Quantité.
- Dimensions, si nécessaires.
- Date souhaitée.
- Pièces jointes.

Les demandes seront enregistrées pour traitement par le personnel.

Le site public ne devra pas proposer de paiement en ligne ni de commande e-commerce dans la première version.

Les demandes publiques ne devront jamais déclencher automatiquement une vente ou un ordre de production sans validation interne.

---

# 20. NOTIFICATIONS ET COMMUNICATION INTERNE

Le système devra proposer :

- Notifications de nouvelles demandes.
- Affectations de tâches.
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
- Clients.
- Activité des employés.
- Demandes de réception.

Les rapports devront être filtrables par période, établissement, service, catégorie et utilisateur selon les autorisations.

Les exports PDF et Excel pourront être proposés.

---

# 22. SÉCURITÉ ET PROTECTION DES DONNÉES

Exigences :

- Authentification sécurisée.
- Hachage des mots de passe.
- Protection CSRF.
- Protection XSS.
- Requêtes SQL préparées.
- Contrôle des permissions côté serveur.
- Gestion sécurisée des sessions.
- Déconnexion après inactivité.
- Protection contre les tentatives de connexion abusives.
- Journalisation des actions sensibles.
- Validation des fichiers téléversés.
- Stockage des documents privés hors du répertoire public.
- HTTPS obligatoire en production.
- Sauvegardes régulières.

Les sauvegardes devront couvrir la base de données et les documents, avec une procédure de restauration testée.

---

# 23. EXIGENCES NON FONCTIONNELLES

## 23.1. Ergonomie

- Interface professionnelle.
- Navigation claire.
- Tableau de bord adapté au rôle.
- Formulaires cohérents.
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

---

# 24. STRUCTURE INDICATIVE DE LA BASE DE DONNÉES

Les tables définitives seront établies après modélisation relationnelle.

## Organisation
- companies
- branches
- departments
- business_units

## Utilisateurs
- users
- employees
- roles
- permissions
- user_roles
- role_permissions
- audit_logs

## Accueil
- visitors
- reception_visits
- reception_requests
- reception_request_assignments
- reception_request_history
- appointments
- complaints
- reception_notes

## CRM
- customers
- customer_contacts
- customer_addresses
- customer_notes

## Catalogue
- services
- service_categories
- service_prices
- inventory_items
- units_of_measure

## Commercial
- quotations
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

## Finance
- cash_registers
- cash_sessions
- payments
- payment_allocations
- refunds
- expenses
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

Les relations entre documents, commandes, paiements et mouvements de stock devront être conçues avec des contraintes d'intégrité. Les références polymorphes non contrôlées ne devront pas remplacer les relations fortes lorsque celles-ci sont nécessaires.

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

## Phase 2 – Accueil et CRM

- Gestion des visiteurs.
- Gestion des visites.
- Demandes.
- Réclamations.
- Rendez-vous.
- Affectations.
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
- Bons de production.
- Affectations.
- Suivi.
- Contrôle qualité.
- Machines.
- Maintenance.

## Phase 6 – Stock et achats

- Magasins.
- Entrées et sorties.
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
- L'accueil peut enregistrer et suivre les visiteurs.
- Les clients existants peuvent être retrouvés sans doublons.
- Les demandes peuvent être affectées et clôturées.
- Les paiements à l'accueil sont soumis à des permissions spécifiques.
- Les ventes POS sont opérationnelles.
- Les devis peuvent être transformés en commandes.
- Les paiements et les caisses sont rapprochables.
- Les sorties de caisse sont enregistrées et justifiées.
- Les bons de sortie peuvent être générés et archivés.
- Les sorties de stock correspondent aux mouvements réels.
- Les bons de production peuvent être créés, imprimés et suivis.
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

L'accueil et la réception constitueront le point d'entrée des visiteurs et des demandes. Les modules commerciaux, financiers, de stock et de production assureront le traitement opérationnel des activités.

La gestion documentaire sera transversale et permettra notamment de dématérialiser les bons de sortie, les bons de sortie de caisse et les bons de production actuellement utilisés sur papier.

Le système devra préserver la traçabilité, les responsabilités, les validations et les documents justificatifs de chaque opération.

**Ce cahier des charges Version 2.0 constitue la base de référence pour la conception détaillée, la réalisation, les tests et le déploiement du BMS Management System.**
