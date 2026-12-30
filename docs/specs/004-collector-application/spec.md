# 004 — Profil collecteur, lot 1 : candidature

- Date : 2026-12-30
- Status: Done
- Issue : #12
- Besoin : « Devenir collecteur » (commune, rayon, véhicule, SIRET, charte) et « Mon profil
  collecteur » avec le statut En attente. Compte de paiement (lot 2) et validation par
  l'administrateur (lot 3) exclus.
- Sources : CDC §6, §7.III.A (Devenir collecteur), §7.III.F (Mon profil collecteur), §8 (V1) ; DBML
  `collector_profile`.

## Changelog
- 2026-12-30 — Création. Clément a accepté que les arrêts de validation (spec, plan, plan de tests)
  soient sautés pour ce lot : les choix ci-dessous sont pris par Claude et rappelés dans la PR.
  - Le code postal accompagne la commune : deux communes peuvent porter le même nom.
  - Candidater exige une adresse email vérifiée, comme publier une demande.
  - Le SIRET n'est plus modifiable après l'envoi (le CDC §7.III.F ne cite que commune, rayon et
    véhicule).
  - Le contenu de la charte appartient à Clément : la page porte « texte à venir ».
- 2026-12-31 — À la relecture, Clément demande qu'un SIRET n'appartienne qu'à un seul compte (FR-4,
  US-1.9) ; la première version acceptait les doublons.

## User stories

### US-1 — Candidater comme collecteur (P1)
- **Goal** : un particulier demande à devenir collecteur.
- **Independent test** : un particulier vérifié remplit le formulaire ; son profil existe, En attente.
- **Acceptance**
  1. Given un particulier vérifié sans profil, When il envoie un formulaire complet et valide, Then
     son profil est créé au statut En attente et il arrive sur « Mon profil collecteur » avec un
     message de confirmation.
  2. Given ce profil En attente, Then son compte n'a pas les droits de collecteur.
  3. Given un champ obligatoire vide (commune, code postal, rayon, véhicule, SIRET) ou la charte non
     acceptée, When il envoie, Then rien n'est créé et un message s'affiche sur le champ.
  4. Given un SIRET qui n'a pas 14 chiffres ou dont la clé de contrôle est fausse, Then un message
     s'affiche sur le SIRET. Given un SIRET valide saisi avec des espaces, Then il est accepté.
  5. Given une commune non reconnue, Then un message le dit sur la commune et rien n'est créé.
     Given le service de géocodage indisponible, Then le message invite à réessayer plus tard.
  6. Given un compte non vérifié, When il ouvre la page, Then il est invité à vérifier son email et
     ne peut pas candidater.
  7. Given un particulier qui a déjà un profil, When il ouvre ou renvoie le formulaire, Then il est
     renvoyé vers son profil et aucun second profil n'est créé.
  8. Given un visiteur, Then il est invité à se connecter.
  9. Given un SIRET déjà déclaré par un autre compte, Then un message le dit sur le SIRET et rien
     n'est créé.

### US-2 — Consulter et modifier son profil (P1)
- **Goal** : le candidat voit ce qu'il a déclaré et l'état de sa candidature, et corrige sa zone ou
  son véhicule.
- **Independent test** : un candidat ouvre son profil, change son rayon, et voit la nouvelle valeur.
- **Acceptance**
  1. Given un profil, When son titulaire l'ouvre, Then il voit le statut, la commune, le code postal,
     le rayon, le véhicule, le SIRET et la date de candidature.
  2. Given un particulier sans profil, When il ouvre cette page, Then il est renvoyé vers le
     formulaire de candidature.
  3. Given un profil, When il modifie la commune, le rayon ou le véhicule, Then les valeurs changent,
     le statut ne change pas et un message le confirme.
  4. Given une modification qui ne touche ni la commune ni le code postal, Then elle réussit même si
     le géocodage est indisponible.
  5. Given une modification invalide ou une commune non reconnue, Then un message s'affiche sur le
     champ et le profil enregistré reste inchangé.
  6. Given le formulaire de modification, Then le SIRET n'y figure pas, et une valeur de SIRET ou de
     statut ajoutée à l'envoi n'a aucun effet.

### US-3 — Lire la charte (P2)
- **Goal** : chacun peut lire la charte avant de l'accepter.
- **Acceptance**
  1. Given n'importe quel visiteur, When il ouvre la page de la charte, Then il voit son titre et la
     mention que le texte est à venir.
  2. Given le formulaire de candidature, Then la case renvoie vers cette page.

## Functional requirements
- **FR-1** Seul un compte connecté accède à la candidature et au profil ; un visiteur est renvoyé vers
  la connexion.
- **FR-2** Candidater exige une adresse email vérifiée, à l'affichage comme à l'envoi.
- **FR-3** Sont obligatoires : code postal (5 chiffres), commune (120 caractères au plus), rayon (5,
  10, 20 ou 50 km), véhicule (vélo cargo, voiture, utilitaire), SIRET, acceptation de la charte.
- **FR-4** SIRET : 14 chiffres et clé de contrôle (Luhn), espaces ignorés ; stocké sans espace. Un SIRET
  n'appartient qu'à un seul compte, même en cas d'envois simultanés.
- **FR-5** La commune est géocodée à l'enregistrement ; non reconnue → refus avec un message.
- **FR-6** Le profil est créé En attente, avec la date de candidature et la date d'acceptation de la
  charte. Il n'accorde aucun droit de collecteur.
- **FR-7** Un compte a au plus un profil, même en cas de double envoi.
- **FR-8** Le profil affiché et modifié est toujours celui du compte connecté.
- **FR-9** Modifiables : code postal, commune, rayon, véhicule. Le SIRET et le statut ne le sont pas.
- **FR-10** La position n'est recalculée que si la commune ou le code postal change.
- **FR-11** La page de la charte est publique et indique « texte à venir ».
- **FR-12** Le menu d'un compte connecté contient « Espace collecteur », qui mène au profil ou, à
  défaut, à la candidature.
- **FR-13** Le jeu de démonstration contient un collecteur validé et une candidature En attente.

## Key entities
- **Profil collecteur** : extension optionnelle d'un compte ; statut, SIRET, véhicule, rayon, commune
  de départ et sa position, dates de candidature et d'acceptation de la charte.

## Success criteria
- Une candidature se fait en un seul écran, sur téléphone comme sur ordinateur, sans défilement
  horizontal.
- Aucun compte n'obtient les droits de collecteur par ce parcours.

## Assumptions / out of scope
- Lot 2 : compte de paiement. Lot 3 : validation, refus, nouvelle candidature après un refus, emails.
- Post-V1 : mise en pause.
- Le SIRET est contrôlé dans sa forme ; son existence n'est pas vérifiée auprès d'un service externe.
