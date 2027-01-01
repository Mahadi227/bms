# Espaces Responsable RH et Agent RH – BMS Smart Attendance (migration 023)

Choix retenus :
- **Fiche employé distincte**, liée à la fiche personne existante ; le compte BMS est facultatif.
- **Pointages reçus par API** (terminal ou relais local, avec jeton), plus un **import de fichier** en secours.
- **Aucune donnée biométrique dans BMS.**
- **Conservation des pointages bruts : 24 mois**, paramétrable.

## Migration

| Fichier | Contenu |
|---|---|
| `database/023_rh.sql` | 9 tables, documents RH dans `attachments`, rôle `agent_rh`, 10 permissions |
| `database/023_rh_down.sql` | Retour arrière exact. Les données RH sont supprimées (exportez-les avant) ; les fichiers restent dans `storage/attachments`. |

| Table | Rôle |
|---|---|
| `employees` | Dossier : matricule `EMP-AAAA-NNNNNN`, personne, compte facultatif, agence, département, fonction, contrat, statut, informations administratives, salaire (confidentiel), horaire, numéro d'enrôlement |
| `hr_events` | Historique professionnel (embauche, affectation, statut, salaire, documents, congés, enrôlement) |
| `hr_shifts` | Horaires : début, fin, pause, tolérance de retard, jours travaillés |
| `att_punches` | Pointages bruts, **jamais modifiés** ; doublons impossibles (même numéro, même instant) |
| `att_imports` | Lots reçus (API ou fichier) : lignes, ajoutés, doublons, rejetés |
| `att_corrections` | Ajout d'un pointage oublié ou neutralisation d'un pointage erroné, à valider |
| `hr_leaves` | Congés et absences justifiées, à valider |
| `att_sheets`, `att_sheet_lines` | Feuilles de présence mensuelles par agence, figées une fois validées |

Les documents (contrats, pièces, justificatifs) vont dans `attachments` : colonnes `employee_id`, `leave_id`, `correction_id` et `expires_on` (échéance).

## Rôles et permissions

| Permission | Responsable RH (`rh`) | Agent RH (`agent_rh`) |
|---|:-:|:-:|
| `hr.view` – consulter le personnel, les présences et les absences | ✔ | ✔ |
| `hr.manage` – enregistrer les employés, informations administratives | ✔ | ✔ |
| `hr.documents` – classer les documents | ✔ | ✔ |
| `attendance.import` – importer les pointages | ✔ | ✔ |
| `attendance.prepare` – recevoir les congés, préparer corrections et feuilles | ✔ | ✔ |
| `hr.export` – exports PDF, Excel, CSV | ✔ | ✔ |
| `hr.assign` – affectation, fonction, contrat, statut, changement d'enrôlement | ✔ | |
| `hr.salary` – voir et modifier les salaires | ✔ | |
| `hr.validate` – valider congés, corrections, feuilles | ✔ | |
| `hr.settings` – horaires, paramètres, purge | ✔ | |

Le super administrateur reçoit toutes ces permissions. Le rôle « Responsable RH » existait déjà, sans permission ; la migration lui attribue celles-ci.

## Règles garanties

- **Séparation des fonctions** :
  - Congés, corrections et feuilles sont validés par une autre personne que celle qui les a préparés, et jamais sur son propre dossier.
  - Le responsable RH ne modifie ni sa propre affectation ni son propre salaire.
  - Chaque refus est journalisé (`*.refused`).
- **Pointages originaux intacts** : une correction validée ajoute un pointage ou en neutralise un, à part. Le pointage neutralisé reste visible dans « Pointages bruts ».
  - Seule exception : un pointage reçu pour un numéro d'enrôlement inconnu est rattaché à l'employé quand ce numéro lui est attribué. L'horodatage et le numéro ne changent pas, et l'opération est journalisée.
- **Salaire confidentiel** :
  - visible et modifiable avec `hr.salary` uniquement ;
  - l'historique affiche « Révision de salaire (confidentiel) » aux autres ;
  - le journal d'audit ne contient pas les montants.
- **Biométrie** : aucune colonne, aucun champ accepté. L'API ignore tout autre champ que le numéro, l'horodatage et le type.
- **Conservation limitée** : la purge supprime les pointages bruts plus anciens que la durée de conservation. Elle ne touche que ceux d'un mois couvert par une feuille validée, ou ceux qui n'ont jamais été rattachés. Il faut saisir « PURGER », et l'opération est journalisée.
- **Journalisation** de toute création, modification, validation, refus, import, envoi de terminal (accepté ou refusé), téléchargement de document, export et purge.

## Calcul des présences

Le calcul est refait à la demande ; seules les feuilles validées sont figées.

- **Arrivée et départ** : l'arrivée est le premier pointage, le départ le dernier.
- **Temps travaillé** : somme des paires (1→2, 3→4…) ; les intervalles entre les paires sont les pauses.
- **Retard** : arrivée après le début + la tolérance ; il est compté depuis l'heure de début.
- **Départ anticipé** : départ avant l'heure de fin.
- **Heures supplémentaires** : temps travaillé − (fin − début − pause), compté à partir du seuil (30 min par défaut). Tout le temps pointé un jour non travaillé compte aussi.
- **Absence** : jour ouvré (selon l'horaire, hors jours fériés) sans pointage ni congé validé.
- **Anomalies** : sortie manquante, nombre impair de pointages, pointage pendant un congé.

Limite : un horaire se termine le même jour (pas d'équipe de nuit à cheval sur minuit).

## Écrans

Menu Ressources humaines → Espace RH, puis sous-navigation :

| Route | Contenu |
|---|---|
| `hr` | Présents, retards, absents et congés du jour ; validations en attente ; pointages non rattachés ; état des terminaux ; suivi des dossiers (contrats à échéance, pièces expirées, contrat non classé, sans enrôlement ou sans horaire) |
| `employees`, `employee` | Liste filtrée, embauche, dossier (affectation, informations administratives, enrôlement, salaire, documents, présences du mois, congés, historique) |
| `attendance` | Vue d'une journée, feuille individuelle du mois (imprimable, exports), pointages bruts |
| `att_import` | Import CSV/TXT, historique des lots, terminaux, mode d'emploi de l'API |
| `att_corrections` | Préparation (avec justificatif), validation, refus motivé, retrait |
| `leaves` | Réception des demandes (avec justificatif), validation, refus, annulation motivée |
| `hr_sheets` | Préparation d'un mois terminé, validation qui fige la feuille, exports |
| `hr_reports` | Synthèse par employé, par département, retards, absences, heures sup, effectifs ; exports PDF, Excel, CSV |
| `hr_settings` | Horaires et shifts, conservation, seuil des heures sup, jours fériés, purge |

Le tableau de bord d'accueil du responsable RH signale les congés, corrections et feuilles à valider.

## API des terminaux

```
POST ?r=att_push
X-Device-Serial: <n° de série déclaré dans Administration → Terminaux>
Authorization: Bearer <jeton généré au même endroit>     (ou X-Device-Token)
{"punches":[{"enroll":"12","time":"2026-12-23 08:01:00","type":"in"}]}
```

- 5 000 pointages au plus par envoi.
- L'adresse IP est vérifiée si elle est renseignée sur le terminal.
- Réponse : `{"ok":true,"inserted":…,"duplicates":…,"rejected":…,"unknown":…,"import":…}`.
- Rejets : horodatage illisible, situé dans le futur, ou plus ancien que la durée de conservation.
- La route est traitée avant la session et le contrôle CSRF (`public/index.php`). Elle n'utilise ni cookie ni session.

Un relais local reste nécessaire pour les terminaux qui ne savent pas appeler une API HTTP : il lit le terminal (SDK du fabricant) et poste ce JSON. Sinon, utilisez l'import de fichier.

## Tests

`tests/hr_cases.php` : 119 vérifications. Elles couvrent :
- les droits par rôle ;
- l'embauche, le refus d'un numéro appartenant à quelqu'un d'autre et l'unicité de l'enrôlement ;
- les informations autorisées et le salaire confidentiel ;
- les documents et leur cloisonnement ;
- l'API (jeton, refus, doublons, rejets, absence de biométrie) et l'import de fichier ;
- le calcul des présences : retard, absence, sortie manquante, pauses, heures sup ;
- les corrections, avec la vérification que les données brutes sont identiques avant et après ;
- les congés et la séparation des fonctions ;
- les feuilles figées ;
- les rapports et les exports ;
- les paramètres et la purge.

Suite complète : 1250 réussis, 0 échec, dont `023_down restaure exactement le schéma`.
