# 005 — Pages légales, pied de page et bandeau de démonstration

- Date : 2026-12-31
- Issue : #14
- Status: Done
- Besoin : « intègre les textes » (Clément) : mentions légales, conditions d'utilisation, politique de
  confidentialité, accessibilité, plan du site.
- Sources : CDC §7.I.B (liens de l'accueil), §8 (documents légaux), §9 (données personnelles).

## Changelog
- 2026-12-31 — Création. Les textes ont été rédigés et relus avant ce développement ; le contenu est la
  référence, cette spec ne décrit que son intégration.

## User stories

### US-1 — Lire les textes légaux (P1)
- **Goal** : tout visiteur sait qui édite le site, à quelles conditions et ce que deviennent ses données.
- **Independent test** : depuis n'importe quelle page, un visiteur ouvre chacun des textes.
- **Acceptance**
  1. Given un visiteur, When il ouvre l'un des cinq textes, Then il le lit sans se connecter.
  2. Given n'importe quelle page du site, Then son pied de page mène aux cinq textes.
  3. Given une personne qui s'inscrit, Then elle peut lire les conditions et la politique de
     confidentialité avant d'envoyer le formulaire, sans perdre sa saisie.

### US-2 — Savoir que le site est une démonstration (P1)
- **Goal** : personne ne croit payer ou faire enlever un appareil pour de vrai.
- **Acceptance**
  1. Given n'importe quelle page, Then un bandeau annonce la démonstration, sans paiement ni collecte
     réels, et mène à l'explication.

### US-3 — S'orienter avec le plan du site (P2)
- **Acceptance**
  1. Given un visiteur, Then le plan liste les pages publiques, et aucune page réservée.
  2. Given un compte connecté, Then le plan liste aussi ses pages, sans la connexion ni l'inscription.
  3. Given un administrateur, Then le plan ne mentionne pas l'administration.

## Functional requirements
- **FR-1** Les cinq textes sont publics et portent leur date de mise à jour.
- **FR-2** Le pied de page et le bandeau figurent sur toutes les pages, administration comprise.
- **FR-3** Les mentions légales nomment l'éditeur, l'hébergeur et une adresse de contact.
- **FR-4** Le plan du site ne liste que des pages existantes et accessibles à la personne.
- **FR-5** L'inscription renvoie vers les conditions et la politique de confidentialité.

## Assumptions / out of scope
- La charte du collecteur reste « texte à venir ».
- L'audit RGAA et la suppression automatique des données sont suivis à part.
