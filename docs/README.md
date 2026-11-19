# Documentation Pharenos

| Document | Contenu |
| --- | --- |
| [cahier-des-charges.md](cahier-des-charges.md) | Objectifs, rôles, spécifications fonctionnelles, périmètre de la première version, contraintes techniques |
| [modele-de-donnees.dbml](modele-de-donnees.dbml) | Modèle logique de données : tables, types, index, relations |
| [Maquettes Figma](https://www.figma.com/design/IB5yYuLvuuqoe8WRBBlmDx) | 64 écrans, composants et jetons de couleur |
| `adr/` | Décisions d'architecture, une par fichier (`adr/0001-titre.md`) |

## Tenir la documentation à jour

- Le cahier des charges décrit ce que l'application doit faire. Toute évolution du périmètre ou d'une règle métier le modifie dans le même commit que le code.
- Le fichier DBML suit les entités Doctrine. Toute migration qui ajoute, retire ou change une table ou une colonne le modifie dans le même commit.
- Une décision d'architecture structurante (choix d'une brique, d'un moteur, d'un mode de paiement) fait l'objet d'un ADR.

## Voir le schéma de la base

Coller le contenu de `modele-de-donnees.dbml` dans [dbdiagram.io](https://dbdiagram.io), ou l'importer dans drawDB.
