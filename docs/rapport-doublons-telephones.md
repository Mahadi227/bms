# Rapport des numéros de téléphone – 22/12/2026 12:43

Base : `bms` · migration 014 appliquée

| Indicateur | Valeur |
|---|---|
| Fiches clients avec téléphone | 0 |
| Numéros distincts après normalisation | 0 |
| Formats invalides | 0 |
| Numéros en doublon | 0 (0 fiches) |
| Visites avec téléphone (dont sans fiche) | 0 (0) |
| Personnes à plusieurs profils | 0 |
| Numéros centraux (principaux + secondaires) | 0 |

## Doublons (même numéro normalisé)

Aucun.

## Formats invalides

Aucun.

## Procédure de résolution

Aucune fiche n'est supprimée ni fusionnée automatiquement. Après la migration 014, ouvrez **Clients › Numéros à vérifier** (`?r=phone_conflicts`) :

- même personne → « rattacher » (la fiche devient un profil de la personne qui porte le numéro) ;
- personnes différentes → corriger le numéro de la fiche erronée ;
- format invalide → corriger le numéro depuis la fiche.
