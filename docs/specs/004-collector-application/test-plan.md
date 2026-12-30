# Plan de tests — 004 Profil collecteur, lot 1 : candidature

Sources : `spec.md` (US-1 à US-3, FR-1 à FR-13), `plan.md`, `.claude/rules/technical/testing.md`.

Conventions (reprises de 002) :
- URL en dur, rollback DAMA, `createClient()` avant les factories, `loginUser()`, relecture en base
  après `clear()`. Horloge : `ClockSensitiveTrait::mockTime('2027-01-04 10:00:00')` quand une date est
  vérifiée.
- Comptes : `UserFactory::createOne()` (vérifié), `->unverified()`. Profils :
  `CollectorProfileFactory` (En attente par défaut, `->approved()`).
- Candidature valide de référence : « 75002 », « Paris », 10 km, voiture, SIRET `73282932000074`
  (clé juste), charte cochée. SIRET à clé fausse : `73282932000075`.
- `InMemoryGeocoder::geocodeCity()` rend 48.8566 / 2.3522. Les profils existants sont créés à Lyon
  (« 69002 », 45.7640 / 4.8357) : des coordonnées inchangées prouvent l'absence de recalcul.
- Erreurs de champ : `#collector_application_<champ>_error`, `#collector_settings_<champ>_error`.

## Choix pris

- **Champs ajoutés à l'envoi (US-2.6, F18)** : la spec exige « aucun effet » sans fixer la réponse.
  Le test vérifie seulement que le SIRET et le statut n'ont pas changé, que l'envoi soit refusé
  (422, champ en trop) ou accepté.
- **Menu (FR-12, F22)** : le test suit le lien et vérifie la page d'arrivée, pas la valeur du `href`.
- **Double envoi simultané (FR-7, F10)** : simulé par un géocodeur de test qui insère un profil
  concurrent pendant l'appel. Le résultat attendu est le même quel que soit l'ordre entre le contrôle
  et le géocodage.
- **Modification d'un profil validé (US-2.3, F14)** : autorisée, le statut reste validé ; la spec dit
  « un profil » sans distinguer les statuts.
- **Mauvais rôle → 403** : aucun rôle n'est exclu de ces pages (tout compte a `ROLE_USER`). Le 403
  applicable est celui du compte non vérifié qui envoie une candidature (F2).

## Critères d'acceptation

- CA1 (FR-1, US-1.8) : un visiteur est renvoyé vers `/login` sur la candidature, le profil et sa
  modification, à l'affichage comme à l'envoi.
- CA2 (FR-2, US-1.6) : un compte non vérifié est invité à vérifier son email et ne peut pas candidater.
- CA3 (FR-3, FR-6, US-1.1) : une candidature valide crée un profil En attente, localisé et daté, puis
  mène au profil avec une confirmation.
- CA4 (FR-6, US-1.2) : candidater ne donne pas `ROLE_COLLECTOR`.
- CA5 (FR-3, US-1.3) : un champ obligatoire vide ou hors limites, ou la charte non acceptée → 422,
  message sur le champ, rien n'est créé.
- CA6 (FR-4, US-1.4) : SIRET de 14 chiffres à clé juste ; espaces acceptés à la saisie, retirés au
  stockage.
- CA7 (FR-5, US-1.5) : commune non reconnue ou géocodage indisponible → message propre à chaque cas
  sur la commune, rien n'est créé.
- CA8 (FR-7, US-1.7) : un compte a au plus un profil, même en cas de double envoi.
- CA9 (US-2.1) : le profil affiche statut, commune, code postal, rayon, véhicule, SIRET et date de
  candidature.
- CA10 (US-2.2) : sans profil, la page de profil et sa modification renvoient vers la candidature.
- CA11 (FR-9, US-2.3) : commune, code postal, rayon et véhicule sont modifiables ; le statut ne change
  pas.
- CA12 (FR-10, US-2.4) : la position n'est recalculée que si la commune ou le code postal change.
- CA13 (US-2.5) : une modification refusée affiche un message sur le champ et laisse le profil intact.
- CA14 (FR-9, US-2.6) : le SIRET et le statut ne sont pas modifiables par le formulaire.
- CA15 (FR-8) : chacun ne voit et ne modifie que son profil.
- CA16 (FR-11, US-3.1, US-3.2) : la charte est publique, indique « Texte à venir », et la candidature y
  renvoie.
- CA17 (FR-12) : « Espace collecteur » est dans le menu d'un compte connecté et mène au profil ou à la
  candidature.
- CA18 (FR-13) : le jeu de démonstration contient un collecteur validé et une candidature En attente.
- CA19 (CLAUDE.md #9) : un jeton CSRF invalide est refusé, rien ne change.
- CA20 (FR-4, US-1.9) : un SIRET n'appartient qu'à un seul compte, même en cas d'envois simultanés.
- CA20 (critères de succès) : la candidature se fait sur mobile et sur bureau, sans défilement
  horizontal.

## Tests obligatoires déclenchés (testing.md)

| Domaine | Test exigé | ID(s) qui le couvrent |
|---|---|---|
| Autorisation | Anonyme → login | F1 |
| Autorisation | Refus → 403 (compte non vérifié), chacun son profil, aucun rôle accordé | F2, F3, F20, U6 |
| Autorisation | CSRF sur les POST | F8, F19 |
| Formulaires | Cas valide + cas invalide → 422 | F3/F4, F14/F17 |
| Paiement, webhooks, workflow, `status_history` | Non déclenchés : aucune demande ni paiement touché | — |
| Règles métier (prix, plafonds, code de remise, distance) | Non déclenchées dans ce lot | — |
| E2E « publier une demande », « accepter, collecter, déposer » | Non modifiés ; un parcours propre à la candidature est ajouté | E1 |

## Tests unitaires (tests/Unit)

U1 à U5 : ajouts à `tests/Unit/Geo/BanGeocoderTest.php` (`MockHttpClient`). U6 :
`tests/Unit/Security/Voter/CollectorProfileVoterTest.php`.

| ID | Classe ciblée | Cas testé | Critère |
|---|---|---|---|
| U1 | `BanGeocoder::geocodeCity()` | Un seul GET `/search` avec `q=75002 Paris`, `postcode=75002`, `type=municipality`, `autocomplete=0`, `limit=1` ; coordonnées lues dans l'ordre [lon, lat] | CA3 |
| U2 | idem | Code postal du résultat différent de celui saisi → accepté | CA3 |
| U3 | idem | Score 0,6 → accepté ; 0,59 → `AddressNotFound` | CA7 |
| U4 | idem | Résultat de type `street` ou `locality`, liste vide → `AddressNotFound` | CA7 |
| U5 | idem | Erreur de transport, réponse 503 → `GeocodingUnavailable` | CA7 |
| U6 | `CollectorProfileVoter` | `APPLY` : soi-même vérifié → accordé ; soi-même non vérifié, autre compte, anonyme → refusé | CA2, CA15 |

## Tests fonctionnels (tests/Functional)

### Candidature — `tests/Functional/Controller/Collector/CollectorApplicationTest.php`

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F1 | GET et POST `/collector/apply`, GET `/collector/profile`, GET et POST `/collector/profile/edit` | Anonyme (data provider) → redirection vers `/login`, aucun profil créé | CA1 |
| F2 | GET puis POST `/collector/apply` | Non vérifié : GET 200 avec le formulaire de renvoi vers `/verify/email/resend` et sans formulaire de candidature ; POST → 403, aucun profil | CA2 |
| F3 | POST `/collector/apply` | Candidature de référence → 303 vers `/collector/profile`, confirmation affichée. En base : statut `pending`, toutes les valeurs saisies, 48.8566 / 2.3522, `applied_at` et `charter_accepted_at` = heure figée. Le compte relu n'a pas `ROLE_COLLECTOR` | CA3, CA4 |
| F4 | POST `/collector/apply` (data provider) | Code postal vide, « 7500 », « ABCDE » ; commune vide, de 121 caractères ; rayon vide, 15 ; véhicule vide ; SIRET vide, de 13 chiffres, avec une lettre, à clé fausse ; charte non cochée → 422, erreur sur le champ en cause, aucun profil | CA5, CA6 |
| F5 | POST `/collector/apply` (data provider) | Valeurs limites acceptées : commune de 120 caractères ; rayons 5 et 50 | CA3 |
| F6 | POST `/collector/apply` | SIRET « 732 829 320 00074 » → 303, stocké `73282932000074` | CA6 |
| F7 | POST `/collector/apply` (data provider) | « Ville introuvable » → 422, message « non reconnue » ; « Ville indisponible » → 422, message « plus tard ». Erreur sur la commune, aucun profil | CA7 |
| F8 | POST `/collector/apply` | Jeton CSRF invalide → 422, aucun profil | CA19 |
| F9 | GET puis POST `/collector/apply` | Compte avec profil à Lyon : redirection vers `/collector/profile` dans les deux cas (303 au POST) ; toujours un seul profil, inchangé | CA8 |
| F10 | `CollectorProfileEditor::apply()` — `tests/Functional/Collector/CollectorProfileEditorTest.php` | (a) Second appel pour le même compte → `AlreadyApplied`. (b) Un profil concurrent est inséré par DBAL pendant le géocodage → `AlreadyApplied`, et non une erreur Doctrine. Une seule ligne en base dans les deux cas | CA8 |
| F11 | POST `/collector/apply` et `CollectorProfileEditor::apply()` | Le SIRET est déjà déclaré par un autre compte (saisi avec des espaces) → 422, message sur le SIRET, aucun second profil. Inséré par DBAL pendant le géocodage → `SiretAlreadyUsed`, et la page affiche le même message | CA20 |

### Profil — `tests/Functional/Controller/Collector/CollectorProfileTest.php`

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F12 | GET `/collector/profile` | Le titulaire voit « En attente », sa commune, son code postal, son rayon, son véhicule en français, son SIRET et sa date de candidature | CA9 |
| F13 | GET `/collector/profile`, `/collector/profile/edit` | Compte sans profil → redirection vers `/collector/apply` | CA10 |
| F14 | POST `/collector/profile/edit` (data provider : `pending`, `approved`) | « 75002 », « Paris », 20 km, utilitaire → 303 vers le profil, confirmation. En base : valeurs et coordonnées remplacées ; statut, SIRET et dates inchangés | CA11, CA12 |
| F15 | POST `/collector/profile/edit` | Seul le code postal change → position recalculée (48.8566 / 2.3522) | CA12 |
| F16 | POST `/collector/profile/edit` | Profil dont la commune enregistrée est « Ville indisponible » ; seuls le rayon et le véhicule changent → 303, nouvelles valeurs, coordonnées de Lyon conservées | CA12 |
| F17 | POST `/collector/profile/edit` (data provider) | Commune vide ; rayon 15 ; « Ville introuvable » ; « Ville indisponible », chaque fois avec un autre véhicule → 422, erreur sur le champ ; toutes les valeurs enregistrées sont inchangées | CA13 |
| F18 | GET puis POST `/collector/profile/edit` | Aucun champ SIRET dans le formulaire ; un envoi avec `siret` et `status=approved` en plus laisse le SIRET et le statut inchangés | CA14 |
| F19 | POST `/collector/profile/edit` | Jeton CSRF invalide → 422, profil inchangé | CA19 |
| F20 | GET `/collector/profile`, POST `/collector/profile/edit` | Comptes A et B avec profils distincts : B ne voit ni la commune ni le SIRET de A ; la modification de B laisse le profil de A inchangé | CA15 |

### Charte, menu, jeu de démonstration

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F21 | GET `/collector-charter` et `/collector/apply` — `CollectorApplicationTest` | Anonyme : 200, « Charte du collecteur » et « Texte à venir ». Le formulaire de candidature contient un lien vers `/collector-charter` | CA16 |
| F22 | GET `/`, lien « Espace collecteur » — `CollectorProfileTest` | Anonyme : lien absent. Connecté sans profil : le lien aboutit à `/collector/apply` ; avec profil : à `/collector/profile` | CA17 |
| F23 | `AppStory::load()` — `tests/Functional/Story/AppStoryTest.php` (ajout) | `collecteur@pharenos.test` a un profil `approved` ; `candidat@pharenos.test` a un profil `pending` et pas `ROLE_COLLECTOR` | CA18 |

## Tests E2E (tests/e2e, Playwright)

Fichier : `tests/e2e/collector-application.spec.js`, projets `mobile` et `desktop`. Email unique par
projet ; compte vérifié inséré par `support/verified-account.js`, puis connexion par l'interface.
L'inscription est limitée à 5 par heure et par IP pour toute la suite : une sixième ferait échouer un
autre parcours.

| ID | Parcours | Étapes | Résultat attendu | Critère |
|---|---|---|---|---|
| E1 | Candidater puis modifier son rayon | 1. Se connecter avec un compte vérifié. 2. Cliquer « Espace collecteur ». 3. Remplir la candidature de référence, cocher la charte, « Envoyer ma candidature ». 4. « Modifier », choisir 20 km, « Enregistrer » | Étape 2 : formulaire « Devenir collecteur ». Étape 3 : « Mon profil collecteur », « En attente », « 10 km ». Étape 4 : « 20 km », toujours « En attente ». Pas de défilement horizontal sur la candidature, le profil et la modification | CA20, CA3, CA9, CA11, CA17 |

## Hors périmètre

- Compte de paiement (lot 2) ; validation, refus, nouvelle candidature et emails (lot 3) ; mise en pause.
- Existence réelle du SIRET et appel réel à la Base Adresse Nationale.
- Concurrence entre deux connexions réelles : non reproductible sous le rollback DAMA, simulée en F10.
- Présence de chaque libellé, getters, `InMemoryGeocoder` (outillage de test).
