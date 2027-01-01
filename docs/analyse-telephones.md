# Unicité des téléphones et identité centrale – diagnostic et plan

Phase 1 (inspection) puis développement, le 22/12/2026. Décisions validées : une personne unique peut avoir **une fiche client par agence** ; le **téléphone est obligatoire** pour les comptes utilisateurs (exigé à la création et à la prochaine modification). Migration 014 appliquée à la base réelle après sauvegarde (`C:/xampp/bms_backups/bms-avant-014-20261222-124246.sql`).

## 1. État actuel

### 1.1 Où sont les téléphones

| Table | Colonne | Contrainte | Rôle |
|---|---|---|---|
| `customers` | `phone VARCHAR(30) NULL` | index simple `idx_customers_phone`, **pas d'unicité** | téléphone du client ou du prospect |
| `visits` | `phone VARCHAR(30) NULL` | aucune | copie figée du téléphone du visiteur (historique de l'accueil) |
| `users` | **aucune** | — | les employés et utilisateurs n'ont pas de téléphone |
| `settings` | `company.phone` | — | téléphone de l'entreprise (en-têtes de documents), hors périmètre |

Il n'existe **ni table `employees` ni module RH** : l'employé est représenté par `users` (rôle, agence, département). Il n'y a pas non plus d'identité centrale : une personne cliente et utilisatrice existe deux fois, sans lien.

### 1.2 Points de création d'une personne

| Module | Fichier | Création | Contrôle de doublon actuel |
|---|---|---|---|
| CRM | `app/modules/crm.php` (création, modification) | `customer_create()` | comparaison **brute** `phone=?`, **limitée à l'agence** |
| Accueil | `app/modules/reception.php` | visiteur → fiche client si besoin | idem (brute, agence) |
| Devis | `app/modules/quotes.php` | nouveau client à la volée | **aucun** |
| Demandes | `app/modules/requests.php` | nouveau client à la volée | **aucun** |
| Utilisateurs | `app/modules/users.php` | compte | e-mail unique, pas de téléphone |
| POS | `app/modules/pos.php` | sélection d'un client (recherche GET nom/téléphone) | — |
| Commandes, facturation, livraison | `quotes`, `invoices`, `quotes.delivered_to` | reprennent `customer_id` | — |

Fonction commune déjà existante : `customer_create()` dans `app/frontoffice.php`. C'est le point unique à faire évoluer, sans créer de deuxième logique.

### 1.3 Défauts constatés

1. `+227 90 00 00 00`, `0022790000000` et `90000000` sont aujourd'hui trois numéros différents : il n'y a aucune normalisation.
2. Le contrôle de doublon se fait par agence et seulement en CRM et à l'accueil. Les devis et les demandes peuvent créer des doublons librement.
3. Rien n'est garanti en base : deux enregistrements simultanés passent tous les deux.
4. Il n'existe aucun historique des changements de numéro, hormis la ligne de journal `customer.update`.
5. Il n'y a pas de recherche par téléphone sans rechargement de page. Le JavaScript du projet n'utilise pas encore `fetch`, mais la politique CSP `default-src 'self'` l'autorise vers le même serveur.

### 1.4 Données existantes (base réelle `bms`)

| | Lignes | Avec téléphone | Doublons après normalisation |
|---|---|---|---|
| `customers` | 0 | 0 | 0 |
| `visits` | 0 | 0 | 0 |
| `users` | 2 | — (pas de colonne) | — |

**Aucun conflit à résoudre aujourd'hui.** La migration inclura quand même la procédure complète : analyse, rapport des conflits, puis contrainte UNIQUE activée seulement s'il n'y a aucun conflit. Elle reste ainsi sûre si des données arrivent avant le déploiement.

## 2. Architecture proposée

### 2.1 Tables (migration 014, réversible)

```
persons          id, full_name, first_name NULL, last_name NULL, email NULL, status (active/archived),
                 created_by, created_at, updated_at
person_phones    id, person_id → persons, normalized VARCHAR(16) UNIQUE, raw VARCHAR(30),
                 is_primary TINYINT, label (mobile/fixe/whatsapp), created_by, created_at
person_phone_history  id, person_id, old_normalized NULL, new_normalized NULL, action (ajout/modification/retrait),
                 user_id, reason NULL, created_at
customers.person_id   INT NULL → persons   (profil client d'une personne)
users.person_id       INT NULL → persons   (profil utilisateur / employé d'une personne)
```

- L'**unicité globale** repose sur `UNIQUE(person_phones.normalized)`. Elle couvre le numéro principal et les numéros secondaires, quel que soit le module, et garantit le refus d'un doublon même en cas d'enregistrements simultanés (erreur 1062 interceptée).
- **Une personne, plusieurs profils** : la même ligne `persons` est référencée par son compte utilisateur et par sa ou ses fiches clients. Aucun module ne crée de personne en double.
- `customers.phone` est conservé et synchronisé : il garde le numéro principal au format international lisible. Les rapports, PDF, recherches et écrans existants continuent donc de fonctionner sans réécriture.
- `visits.phone` reste une copie figée (historique de l'accueil) mais est normalisé, et la visite est rattachée au client trouvé.

### 2.2 Services PHP (fichier `app/phones.php`, fonctions comme le reste du projet)

Le projet n'utilise pas de classes de service : ce sont des fonctions par domaine (`finance.php`, `production.php`…). Je respecte cette convention.

- **PhoneNumberService**
  - `phone_normalize(string $raw): ?string` → format E.164 (`+22790000000`) ou `null` si le numéro est invalide.
    - Niger par défaut : 8 chiffres nationaux, `+227` et `00227` reconnus.
    - Numéros étrangers : `+` ou `00` suivi de l'indicatif, longueur de 8 à 15 chiffres au total. L'indicatif n'est jamais supprimé.
  - `phone_display(string $e164): string` → `+227 90 00 00 00`.
  - `phone_owner(string $e164): ?array` → personne propriétaire du numéro.
- **PersonLookupService**
  - `person_lookup(string $raw, string $context)` : renvoie l'état (`invalid` / `free` / `exists`) et, selon le contexte et les droits, uniquement les champs nécessaires au formulaire.
  - `person_attach_phone()`, `person_change_phone()` : modification avec historique, auteur et motif.
  - `person_for_customer()`, `person_for_user()`.
  - `customer_create()` est modifiée en place : elle normalise le numéro, réutilise la personne existante ou en crée une, dans une transaction.

### 2.3 Point d'accès (API)

Route existante `public/index.php?r=…`. Il n'y a pas de routeur `/api/` dans le projet, je n'en ajoute pas.

`GET ?r=person_lookup&phone=…&context=crm|reception|quote|request|pos|user`

- Réservé aux utilisateurs connectés ayant le droit lié au contexte :
  - `crm.view` / `crm.create` pour crm, devis et demandes ;
  - `reception.queue` pour l'accueil ;
  - `pos.use` pour la caisse ;
  - `users.manage` pour les utilisateurs.
- Réponse JSON comme dans le cahier : `success`, `exists`, `person`, plus `state` et `message`.
- **Données minimales** : nom, prénom et téléphone. L'e-mail et l'adresse ne sont renvoyés qu'en contexte CRM avec droit de gestion et périmètre d'agence. Aucune donnée de compte utilisateur n'est renvoyée hors du contexte `users`.
  - Un numéro appartenant à un employé, saisi dans un formulaire client, renvoie seulement « personne déjà enregistrée » et son nom. On peut alors rattacher la fiche client à cette personne, sans jamais exposer le rôle ni l'e-mail professionnel.
- **Anti-énumération** :
  - limite de 30 recherches par minute et par utilisateur, journalisée ;
  - au-delà, réponse 429 ;
  - aucune recherche partielle : uniquement un numéro complet et valide.
- Lecture seule, sans changement d'état : pas de CSRF nécessaire. Toutes les écritures restent des POST protégés par CSRF.

### 2.4 Interface (JavaScript externe `assets/phone.js`, compatible CSP)

- Tout champ `<input data-phone-lookup="contexte">` est contrôlé pendant la saisie (délai de 350 ms) et à la sortie du champ.
- **États** : recherche en cours · numéro invalide · nouveau numéro · personne déjà enregistrée (nom affiché, bouton « Utiliser cette fiche ») · numéro attribué à une autre personne · erreur de connexion.
- **Préremplissage** : nom, prénom (et e-mail si autorisé), avec les champs verrouillés et un bouton « Modifier ».
  - Si on garde la fiche, `person_id` / `customer_id` est envoyé et le serveur rattache la personne sans en créer de nouvelle.
  - Le serveur refait toujours la vérification finale : le JavaScript n'est qu'un confort.

### 2.5 Formulaires intégrés

| Module | Formulaire | Comportement |
|---|---|---|
| CRM | création et modification client | contrôle, rattachement à la personne existante, refus du doublon |
| Accueil | nouveau visiteur | client trouvé → ticket rattaché au client, nom prérempli |
| Devis | nouveau client à la volée | idem, la fiche existante est réutilisée au lieu d'être recréée |
| Demandes | nouveau client à la volée | idem |
| POS | recherche client | saisie du numéro → client trouvé sélectionnable sans rechargement |
| Utilisateurs | création et modification (nouveau champ téléphone) | contrôle global, rattachement à la personne si c'est déjà un client |
| Commandes, facturation, livraison | — | reprennent `customer_id` : aucun formulaire de saisie d'identité, donc rien à changer (« Retiré par » reste un texte libre) |
| Employés / RH | — | module inexistant : les utilisateurs en tiennent lieu |

### 2.6 Modification d'un numéro

Le numéro est normalisé, puis le système vérifie qu'il n'appartient pas à une autre personne. Il demande une confirmation, avec un motif obligatoire si la fiche a un historique d'opérations. Il enregistre ensuite le changement dans `person_phone_history` (ancien numéro, nouveau numéro, auteur, date) et dans le journal. Rien n'est supprimé.

### 2.7 Migration des données (`014_personnes_telephones.sql` + rapport)

1. Sauvegarde de la base, sur le modèle des migrations 010 à 013.
2. Script de diagnostic `tools/phone_report.php` :
   - normalise chaque numéro existant (`customers`, `visits`) ;
   - liste les numéros invalides et les doublons (groupés par numéro normalisé) ;
   - exporte le rapport dans `docs/rapport-doublons-telephones.md`.
3. Création d'une personne par client, avec son numéro principal :
   - les numéros invalides sont conservés tels quels dans `customers.phone` et signalés, sans être bloqués ;
   - les doublons ne sont **pas fusionnés** : seule la première fiche reçoit le numéro, les autres sont listées comme conflits à résoudre.
4. Contrainte UNIQUE : elle s'applique dès la création de la table, et un conflit ne peut donc pas y entrer. Les conflits restent visibles dans un écran « Doublons de téléphones » (Super Admin / gestion CRM), qui propose de rattacher les fiches à la même personne ou de corriger un numéro, sans aucune fusion automatique.
5. Retour arrière : `014_…_down.sql` supprime les trois tables et les deux colonnes `person_id`. `customers.phone` n'ayant jamais été vidé, toutes les données d'origine restent intactes.

### 2.8 Tests prévus (`tests/phones_cases.php`)

Les 15 cas du cahier :
- création d'un utilisateur ou d'un client avec un numéro inédit ;
- doublon utilisateur/utilisateur, client/client et utilisateur/client ;
- même personne avec plusieurs profils ;
- normalisation (`+227`, `00227`, 8 chiffres, numéros étrangers, numéros invalides) ;
- recherche automatique (API : états et champs renvoyés selon le contexte) ;
- préremplissage (marquage HTML et rattachement) ;
- numéro inexistant ;
- modification avec historique ;
- concurrence (deux insertions du même numéro → une seule acceptée) ;
- permissions (pas de fuite d'e-mail ni de rôle, accès refusé sans droit) ;
- numéros secondaires ;
- limite anti-énumération ;
- replay de la migration (montée, descente, montée) avec schéma identique.

## 3. Livré

| Élément | Fichier |
|---|---|
| Migration et retour arrière | `database/014_personnes_telephones.sql`, `014_personnes_telephones_down.sql` |
| Services (PhoneNumberService, PersonLookupService) | `app/phones.php` ; `customer_create()` modifiée dans `app/frontoffice.php` |
| API et écran des doublons | `app/modules/persons.php` (`?r=person_lookup`, `?r=phone_conflicts`) |
| Interface | `public/assets/phone.js`, styles `.phone-status` dans `app.css` |
| Formulaires | clients (création, fiche, numéros secondaires, historique), accueil, demandes, devis, caisse, utilisateurs (création, modification) |
| Recherche | listes clients et caisse : un numéro complet retrouve la personne quel que soit son format |
| Rapport des doublons | `tools/phone_report.php` → `docs/rapport-doublons-telephones.md` |
| Tests | `tests/phones_cases.php` (55 vérifications, dont « nom jamais remplacé par le numéro ») + rejeu de la migration ; suite complète : 785 réussies, 0 échec |

**Doublons existants : 0 détecté, 0 à résoudre** (la base réelle ne contenait aucune fiche client ni visite ; les 2 comptes ont reçu leur personne, sans téléphone : il sera exigé à leur prochaine modification).

### Déploiement
1. Sauvegarde (`mysqldump`), puis `php tools/phone_report.php` pour connaître les conflits avant migration.
2. Importer `014_personnes_telephones.sql`.
3. Ouvrir **Clients › Numéros à vérifier** et traiter chaque fiche signalée (rattacher ou corriger).
4. Compléter le téléphone des comptes utilisateurs.

### Retour arrière
Importer `014_personnes_telephones_down.sql` : supprime l’identité centrale et les deux colonnes `person_id`. Les téléphones restent dans `customers.phone` et `visits.phone` (format lisible pour les saisies faites depuis la migration).

### Limites connues
- Le serveur de test PHP intégré traite les requêtes une par une : la concurrence est prouvée au niveau de la base (deux transactions simultanées → la seconde est refusée par `UNIQUE`), et par l’envoi simultané de deux formulaires.
- « Retiré par » (livraisons) et les bénéficiaires de sortie restent des textes libres : ils ne désignent pas forcément une personne enregistrée.
- Pas de vérification par SMS de la possession du numéro.

## 4. Risques

- **Recherche entre agences** : identifier une personne d'une autre agence révèle qu'elle est cliente de BMS. Ce risque est limité au nom et réservé aux utilisateurs connectés ayant le droit concerné.
- Les numéros saisis aujourd'hui avec des formats libres (« 90 00 00 00 / 96… ») seront signalés comme invalides dans le rapport, et non corrigés automatiquement.
- Aucun envoi de SMS n'est prévu : la vérification que le numéro appartient réellement à la personne est hors périmètre.
