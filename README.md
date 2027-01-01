# BMS Management System : phase 1

Prérequis : PHP 8.1+ (pdo_mysql, mbstring), MySQL 8.

1. `CREATE DATABASE bms CHARACTER SET utf8mb4;` et créer un utilisateur MySQL dédié.
2. `mysql bms < database/schema.sql`
3. `cp config.example.php config.php`, puis le remplir (`https => false` en local).
4. `php bin/create_admin.php "Votre nom" vous@exemple.ne`
5. Local : `php -S localhost:8000 -t public`
6. VPS : la racine web doit être `public/`, avec HTTPS.

Inclus : connexion, rôles, permissions, utilisateurs, agences, journal d'audit, CSRF.

À venir : CRM et catalogue (phase 2), POS, devis, factures (3), trésorerie (4),
production (5), stocks et achats (6), site public (7-8), RH et rapports (9), tests et déploiement (10).

## Phase 2-3 (catalogue, caisse, devis)
Importer `database/002_phase2_3.sql` (phpMyAdmin > Importer). Puis, dans « Services et prix », saisir les vrais tarifs :
les 5 prestations de départ sont créées à 0 FCFA, et la caisse n'accepte une vente que si le ticket n'est pas vide.

## Espaces Super Admin, Direction, Commercial, Agent commercial, Accueil, Caisse, Production, Opérateur, Sorties de caisse, Machines, Formulaires officiels, Mot de passe oublié, Bon de production à l'accueil, Identité centrale et téléphones (migrations 003 à 014)
Importer dans l'ordre, après une sauvegarde : `database/003_super_admin.sql`, `004_direction.sql`, `005_front_office.sql`, `006_agent_commercial.sql`, `007_caisse.sql`, `008_production.sql`, `009_operateur.sql`, `010_sortie_caisse.sql`, `011_machines.sql`, `012_formulaires.sql`, `013_mot_de_passe_oublie.sql`, `014_personnes_telephones.sql`, `015_demande_production.sql`.
Ne jamais importer les fichiers `*_down.sql` lors d'une installation : ils annulent les migrations.
> **Attention : les scripts `*_down.sql` ne s'utilisent qu'en cas de retour arrière volontaire, après une sauvegarde.** Ils suppriment des tables et des colonnes avec leurs données (notifications, machines, stocks, personnes…) et l'application ne fonctionne plus tant que les migrations correspondantes ne sont pas réappliquées. Pour mettre à jour la base, n'importez que les scripts sans `_down`.

Chaque migration a son script d'annulation `*_down.sql` (à jouer en ordre inverse : 015, 014, 013, 012, 011, 010, 009, 008, 007, 006, 005, 004, 003).
Après la migration 003, chaque utilisateur doit se reconnecter une fois (suivi des sessions en base).

Nouveaux rôles : `accueil`, `resp_accueil`, `agent_commercial`. Les droits se règlent dans Administration > Rôles et permissions.

Tests d'autorisation (base jetable `<base>_test`, la base réelle n'est pas touchée) :
`php tests/authz_test.php` (option `--keep` pour conserver la base de test).

Détails, fichiers modifiés et anomalies restantes : `docs/rapport-integration.md`.
Taxes : le taux est à 0 % après migration. Le régler dans Paramètres > Paramètres généraux, puis marquer les prestations non taxables dans Services et prix.
Caisse : chaque caissier ouvre sa caisse (Caisse > Ma caisse) avant de vendre ou d'encaisser. Les moyens de paiement et la remise maximale se règlent dans Paramètres généraux. Les annulations et l'approbation des sorties sont réservées au responsable financier (et au super admin).
Production : les ateliers sont les départements (Administration > Départements). Les étapes par défaut se règlent dans le paramètre `production.steps`. Les fichiers déposés sont dans `storage/attachments` (hors racine web, à inclure dans les sauvegardes).
