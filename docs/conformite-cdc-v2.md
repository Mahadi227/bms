# Conformité au cahier des charges v2.0 – état au 22/12/2026

Ce document compare le cahier des charges consolidé v2.0 avec ce qui est réellement livré (migrations 003 à 015, 808 tests automatisés).

Légende :
- ✅ livré et testé ;
- 🟡 partiel (le détail précise ce qui manque) ;
- ❌ absent.

L'architecture existante (MVC PHP 8 et PDO, sans framework) est conservée, comme le cahier le prévoit au §3.2 (« tenir compte de l'architecture existante »). Les noms des tables et des permissions diffèrent de la structure indicative du §24 et des exemples du §4.2. Le cahier les présente lui-même comme indicatifs.

## Synthèse par phase (§26)

| Phase | Contenu | État |
|---|---|---|
| 1 – Socle et sécurité | authentification, utilisateurs, rôles et permissions, agences, paramètres, journal d'audit | ✅ (un seul rôle par utilisateur, voir §4) |
| 2 – Accueil et CRM | visiteurs, file d'attente, demandes, affectations, fiches clients, historique | 🟡 (pas de rendez-vous ni de réclamations dédiés) |
| 3 – Catalogue et commercial | services, tarifs, devis versionnés, commandes, factures | 🟡 (pas d'historique des prix catalogue ni d'unités de mesure gérées) |
| 4 – POS et finance | POS, caisses, sessions, paiements, sorties de caisse, **bons de sortie de caisse**, reçus, rapports | 🟡 (pas de remboursements, de comptes bancaires ni de transferts de fonds) |
| 5 – Production et machines | ordres et bons de production, affectations d'opérateurs et de machines, suivi, contrôle qualité, parc machines, maintenance | ✅ |
| 6 – Stock et achats | matières, entrées et sorties, bons de sortie, inventaire | 🟡 (pas de magasins multiples, de transferts, de lots ni de réservations ; **achats et fournisseurs absents**) |
| 7 – Documents | modèles imprimables, numérotation, PDF, archives par type | 🟡 (pas de registre documentaire central ni de séquences configurables) |
| 8 – Site public et CMS | | ❌ |
| 9 – RH et rapports avancés | rapports, indicateurs | 🟡 (rapports livrés ; RH absente) |
| 10 – Tests et déploiement | 669 tests HTTP réels, migrations réversibles testées | 🟡 (procédure de sauvegarde et de restauration à intégrer) |

## Détail par section

### §4 Utilisateurs, rôles et autorisations
- ✅ 14 rôles configurables. Les permissions sont granulaires et vérifiées côté serveur ; masquer un menu n'est jamais la seule protection.
- ✅ Anti-escalade : on ne peut attribuer que des droits que l'on possède.
- ✅ Désactivation au lieu de suppression, et suppression refusée pour un utilisateur qui a un historique.
- ✅ L'audit enregistre l'auteur, la date, l'agence, l'action et la référence. Les anciennes et nouvelles valeurs sont gardées pour les paramètres et les modifications tracées.
- 🟡 Rôles absents : Assistant de direction, Responsable administratif et commercial, Comptable. Ils peuvent être créés depuis l'interface (Rôles et permissions).
- ❌ **Plusieurs rôles par utilisateur** (§4.1, règle 10) : `users.role_id` est unique. Il faut une table `user_roles`, et `can()` doit faire l'union des droits.

### §5 Tableau de bord
- ✅ Tableau de bord par rôle : chiffre d'affaires encaissé, devis, commandes, créances, dépenses, caisses, alertes de stock, production, demandes de l'accueil.
- ✅ État des machines : en panne, en maintenance, maintenances à prévoir (direction et production).
- 🟡 Activité des employés : seulement via le journal et les historiques.

### §6 Accueil et réception
- ✅ Visiteurs, tickets, file d'attente, demandes, affectations, orientation, historique, notifications et retraits.
- ✅ Paiements à l'accueil soumis à permissions, avec le même moteur financier.
- 🟡 Statuts : le cycle livré (Nouvelle, Affectée, En étude, Devis élaboré, Gagnée, Perdue, Annulée) est orienté commercial. Il ne contient ni « En attente », ni « Résolue », ni « Clôturée » pour les demandes non commerciales.
- ❌ Rendez-vous, réclamations, catégories de demandes du §6.3 (information, administrative, direction…).

### §7 CRM
- ✅ Fiches clients, interactions, historique des devis, des commandes et des paiements, créances.
- ✅ Contrôle des doublons par téléphone : il renvoie vers la fiche existante.
- ❌ Contacts et adresses multiples, documents joints à la fiche client.

### §8 Catalogue
- ✅ Services, activités, prix et taxe, activation et désactivation.
- ❌ Historique des prix, unités de mesure, coûts, ressources nécessaires.
- La liste définitive des prestations reste **à valider par la direction**.

### §9 Devis et commandes
- ✅ Devis multi-lignes, remises plafonnées avec approbation, taxe configurable, validité, PDF, versions, acceptation et refus, transformation en commande sans ressaisie, acompte et solde.
- ✅ Les prix historiques sont figés dans les lignes du devis.

### §10 POS
- ✅ Recherche, totaux, remise contrôlée, client, paiement intégral ou partiel, modes de paiement configurables, reçu et duplicata, historique, annulation contrôlée (caisse ouverte, avec motif).
- ❌ Remboursements (« interdits par défaut ») : aucun circuit de demande et d'approbation n'existe encore.

### §11 Production
- ✅ Ordres liés à une commande autorisée, numérotation `BP`, priorité, échéance, affectations, étapes, progression, fichiers, contrôle qualité, reprise motivée, fin, transmission et livraison, bon imprimable et PDF, espace opérateur.
- 🟡 Statuts : pas de « En attente de validation » ni de « En pause » distincts.
- ✅ Bon de production aligné sur le modèle papier BMS « Fiche de transmission de travaux » (migration 012) : en cours / terminé, machiniste, date de soumission, délai, rubriques 1 à 5, travaux cochés, signatures service commercial / assistante de direction / responsable technique.
- ✅ Machine par étape, affichée sur le bon, à l'écran et à l'impression.

### §12 Machines et équipements – ✅ (migration 011)
- ✅ Enregistrement : code unique, catégorie paramétrable, marque, modèle, n° de série, date d'acquisition, atelier, agence, observations.
- ✅ États : Disponible, En service, En maintenance, En panne, Hors service. Chaque changement d'état demande un motif ; une machine peut être retirée du parc et son historique est conservé.
- ✅ Compteurs, avec une unité libre (heures, impressions…). Un relevé ne peut jamais revenir en arrière.
- ✅ Maintenance préventive : périodicité en jours, échéance, alerte à 7 jours sur le parc et les tableaux de bord, replanification à la clôture.
- ✅ Maintenance corrective et pannes : fiches numérotées `FM`, intervenant, coût estimé puis final, compte rendu obligatoire à la clôture. La remise en service est bloquée tant qu'une intervention est ouverte.
- ✅ Pannes signalées par l'opérateur depuis son espace, uniquement sur une machine affectée à l'une de ses tâches en cours. Les responsables de maintenance sont notifiés.
- ✅ Historique d'utilisation (étapes de production qui ont utilisé la machine) et coûts de maintenance (année, total).
- ✅ **Règle du §12** : une machine indisponible ou retirée n'est pas affectable à une étape. Une dérogation demande la permission `machines.override` (accordée par défaut au seul super administrateur) et un motif. Elle est tracée sur la machine, sur le bon et dans l'audit.
- ✅ Fiche de maintenance imprimable (§14.2) et machine utilisée sur le bon de production imprimé et en PDF (§11.3).
- 🟡 Pas d'interface avec les compteurs physiques des machines : les relevés sont saisis à la main.

### §13 Stock
- ✅ Matières, seuils d'alerte, stock négatif interdit, demandes de matières, bons de sortie `BS` justifiés et liés à une production, mouvements jamais supprimés, inventaire.
- ❌ Magasins, transferts, lots, réservations pour la production, mouvements compensatoires dédiés.

### §14 Documents
- ✅ **A. Bon de sortie de caisse** (livré avec la migration 010) :
  - numéro `BSC-AAAA-NNNNNN` attribué dans une transaction ;
  - date, nature, catégorie, montant, total, montant en lettres ;
  - service demandeur, bénéficiaire, pièce justificative ;
  - zones de signature : service demandeur, Direction générale, Comptabilité, bénéficiaire ;
  - traçabilité (demande, approbation, décaissement) ;
  - duplicata journalisé et archives filtrables. Chaque bon est lié à une seule opération de caisse.
- ✅ B. Bon de sortie `BS` (stock), lié aux mouvements, imprimable et en PDF.
- ✅ C. Bon de production `BP`.
- ✅ Devis, factures `FA`, reçus `RC`, rapports de clôture de caisse.
- ✅ Sortie de caisse (BSC) et bon de sortie (BS) alignés sur les modèles papier BMS (migration 012) : en-tête AGENCE BMS SAS, N° d’ordre / nature / montant et total, « Doit » / désignation / quantités, signatures du modèle, pied e-mail · RCCM · NIF (modifiables dans Paramètres).
- ❌ Séquences configurables (préfixes et format) : les préfixes sont fixés dans le code. Il n'y a ni registre documentaire unique avec recherche transversale, ni bons de livraison, de réception ou de transfert, ni fiches de maintenance.
- ✅ La validation électronique interne est datée, attribuée à son auteur, et explicitement présentée comme non qualifiée (§14.5).

### §15 Finance et trésorerie
- ✅ Sessions de caisse : fond, encaissements, sorties, solde théorique, compté, écart déclaré, clôture verrouillée.
- ✅ Paiements partiels et acomptes, avec un jeton anti-double paiement.
- ✅ Sorties de caisse selon le workflow du §15.3 : demande, approbation par un tiers habilité, décaissement par le caissier titulaire, enregistrement, bon, archivage.
- ✅ Catégories de dépenses paramétrables ; rapports journaliers et mensuels, journal des transactions.
- ❌ Remboursements référencés, comptes bancaires et Mobile Money en tant que comptes, transferts de fonds, dettes fournisseurs.
- 🟡 Justificatif : il est saisi comme référence (n° de facture ou de reçu). Le dépôt du fichier justificatif n'est pas encore possible.

### §16 Achats et fournisseurs – ❌

### §17 Ressources humaines – 🟡
- ✅ Départements et terminaux de pointage configurables.
- ❌ Fiches employés indépendantes des comptes, contrats, présences, congés, horaires (aucun pointage n'est reçu).

### §18 Livraison
- ✅ Retrait au comptoir confirmé : remis à, date, utilisateur.
- ❌ Planification des livraisons, bon de livraison, adresse, livreur, preuve de remise signée.

### §19 Site public et CMS – ❌
Le formulaire de devis en ligne devra créer une demande « Nouvelle » dans l'ERP, sans vente ni production automatique (règle 15).

### §20 Notifications
- ✅ Notifications internes filtrées par droits : production, affectations, demandes.
- 🟡 Alertes de stock, de paiement et de commande prête : partielles.
- ❌ SMS, e-mail et WhatsApp (prévus de façon progressive).

### §21 Rapports
- ✅ Ventes, devis, commandes, encaissements, dépenses, créances, caisses, stock, production, accueil. Filtres par période et par agence, exports PDF et Excel.

### §22 Sécurité
- ✅ Mots de passe hachés, CSRF, échappement XSS, requêtes préparées, permissions côté serveur.
- ✅ Sessions suivies et révocables, expiration après inactivité, blocage après plusieurs échecs, CSP stricte.
- ✅ Fichiers validés et stockés hors du dossier public.
- 🟡 HTTPS : prévu dans la configuration, à activer en production.
- ❌ Sauvegardes automatiques avec restauration testée : seule la commande est indiquée dans la page Système.

## Ordre de réalisation proposé (suite des phases)
1. **Achats et fournisseurs, magasins et réceptions** (phase 6) : les réceptions alimentent le stock.
2. **Remboursements et trésorerie** (phase 4, complément) : remboursement référencé au paiement initial, comptes et transferts.
3. **Documents** (phase 7) : séquences configurables, registre et recherche transversale, bons de livraison.
4. **Plusieurs rôles par utilisateur** (§4) et rôles manquants.
5. **Site public, CMS et devis en ligne** (phase 8).
6. **RH** (phase 9).
7. **Sauvegardes et restauration intégrées**, déploiement sur VPS (phase 10).

## Éléments attendus de BMS
- La liste validée des activités et prestations (§8).
- Les formats de numérotation définitifs (§14.3) : les préfixes actuels sont `BSC`, `BS`, `BP`, `FM`, `FA`, `RC`, `DM` et `DV`.
