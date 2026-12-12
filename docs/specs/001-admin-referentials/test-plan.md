# Plan de tests — 001 Référentiels d'administration : catégories d'appareils et points de collecte

Sources : `spec.md` (US-1 à US-4, FR-1 à FR-11, edge cases, Changelog du 2026-12-12 « Questions du
plan de tests »), `plan.md` (routes, `Geocoder`, `CollectionPointEditor`, `AdminActionLogListener`,
ligne Conformance « Required tests »), `.claude/rules/technical/testing.md`.

Conventions reprises des tests existants : `WebTestCase`, `createClient()` / `FreshClientTrait::createClientWithFreshIp()`
**avant** tout appel de factory Foundry, URL écrites en dur, rollback DAMA, `UserFactory::new()->admin()` /
`->collector()`, connexion par `$client->loginUser()` (sauf E2E). En env `test`, `Geocoder` est
`InMemoryGeocoder` : voie contenant « introuvable » → `AddressNotFound`, « indisponible » →
`GeocodingUnavailable`, sinon coordonnées fixes. Dans les tests qui vérifient l'absence de
géocodage, le point est créé par `CollectionPointFactory` avec des coordonnées **différentes** de
celles de `InMemoryGeocoder` : des coordonnées inchangées prouvent qu'aucun géocodage n'a eu lieu, sans espion.
La date du journal est figée avec `ClockSensitiveTrait::mockTime()` (MockClock).

## Critères d'acceptation

- CA1 (FR-1, US-4.2) : un visiteur anonyme qui ouvre n'importe quelle page de `/admin` est renvoyé vers `/login`.
- CA2 (FR-1, US-4.2) : un particulier (`ROLE_USER`) ou un collecteur (`ROLE_COLLECTOR`) reçoit 403
  sur toutes les pages et sur toutes les actions POST de l'administration. Rien n'est enregistré et
  le lien « Administration » ne s'affiche pas.
- CA3 (US-4.1) : un administrateur voit le lien « Administration ». `/admin` mène à la liste des
  catégories, avec un menu latéral sur bureau et une navigation horizontale sur mobile (entrées
  Catégories et Points de collecte).
- CA4 (FR-1, sécurité) : chaque contrôleur d'administration porte `#[IsGranted('ROLE_ADMIN')]` en
  plus de l'`access_control` (défense en profondeur).
- CA5 (FR-2, US-1.1) : la liste des catégories affiche le nom, le prix en euros, encombrant (oui/non)
  et active (oui/non), 10 par page, triées par nom.
- CA6 (FR-2, US-1.2, edge case pagination) : la recherche par nom est insensible à la casse et la
  pagination conserve la recherche.
- CA7 (FR-3, FR-10, US-1.3, edge case espaces) : un formulaire de catégorie valide crée la
  catégorie (nom enregistré sans espaces de bord), affiche un message de succès et redirige vers la liste.
- CA8 (FR-3, US-1.4, edge case espaces) : un nom déjà pris, quelles que soient la casse et les
  espaces de bord, est refusé avec une erreur sur le nom, à la création comme au renommage. Une
  catégorie garde le droit à son propre nom.
- CA9 (FR-3, FR-10) : le nom est obligatoire (100 caractères max.) et le prix est obligatoire. Un formulaire invalide
  renvoie 422 avec une erreur par champ concerné et n'enregistre rien.
- CA10 (FR-4, edge case virgule) : le prix se saisit en euros avec une virgule (« 12,50 ») et se stocke en
  centimes entiers. Il va de 0,01 € à 10 000 € inclus (`price_cents` de 1 à 1 000 000).
- CA11 (FR-8, US-1.5) : décocher « active » rend la catégorie inactive dans la liste, et elle reste
  modifiable. Aucune route de suppression n'existe pour les catégories ni pour les points de collecte.
- CA12 (edge case) : désactiver une catégorie que des points acceptent est autorisé, et ces points
  la gardent.
- CA13 (FR-5, US-2.1) : la liste des points de collecte affiche le nom, le type, la commune et actif
  (oui/non), 10 par page, triés par nom.
- CA14 (FR-5, US-2.2, edge cases pagination et type inconnu) : la recherche porte sur le nom ou la
  commune, le filtre porte sur le type, les deux se combinent, et la pagination conserve la
  recherche et le filtre. Un type inconnu dans l'URL est ignoré : la liste est complète, mais la
  recherche reste appliquée.
- CA15 (FR-6, FR-7, FR-10, US-2.3) : un formulaire de point valide est géocodé et enregistré
  avec ses coordonnées et ses catégories (`source` à null), puis un message de succès s'affiche.
- CA16 (FR-7, US-2.4) : une adresse non reconnue renvoie 422 avec un message explicite sur l'adresse,
  et rien n'est enregistré.
- CA17 (FR-7, US-2.5) : si le service de géocodage est indisponible, la réponse est 422 avec un
  message invitant à réessayer plus tard, et rien n'est enregistré.
- CA18 (FR-6, US-2.6) : le point doit accepter au moins une catégorie. Le code postal compte
  exactement 5 chiffres, le nom 150 caractères au plus, les horaires 255 au plus, et la voie comme
  la commune sont obligatoires.
- CA19 (FR-7, US-2.7) : modifier la voie, le code postal ou la commune relance le géocodage. Les
  autres modifications (horaires, nom, catégories, actif) ne le relancent pas. Si le nouveau
  géocodage échoue, le point reste tel qu'il était en base.
- CA20 (FR-7, plan § Geocoding) : `BanGeocoder` n'accepte le premier résultat que si son score est
  d'au moins 0,6, que son code postal est identique à celui saisi et que son type est
  `housenumber` ou `street`, et il lit les coordonnées dans l'ordre `[lon, lat]`. Il lève
  `AddressNotFound` dans les autres cas, et `GeocodingUnavailable` sur une erreur de transport, un
  dépassement de délai ou une réponse hors 2xx.
- CA21 (FR-6, plan § Data model) : `GeoPoint` refuse une latitude hors de [-90, 90] et une longitude
  hors de [-180, 180], et sa conversion en chaînes décimales produit 7 décimales.
- CA22 (FR-9, US-3.1) : une création par un administrateur écrit une entrée « création » avec le
  compte de l'administrateur, le type et l'identifiant de l'élément, et la date. Son `changes`
  contient chaque champ sous la forme `{old: null, new: valeur}`.
- CA23 (FR-9, US-3.2) : une modification écrit une entrée « modification » qui ne contient que les
  champs modifiés, avec leur ancienne et leur nouvelle valeur (catégories acceptées sous forme de
  listes d'identifiants triées).
- CA24 (FR-9, US-3.3, US-3.4) : aucune entrée n'est écrite si le formulaire est refusé, si rien n'a
  changé, ou si l'auteur n'est pas un administrateur connecté (fixtures, console, autre rôle). Le
  journal ne se journalise pas lui-même.
- CA25 (edge case) : quand deux administrateurs modifient le même élément l'un après l'autre, le
  dernier enregistrement l'emporte et chacun est journalisé sous son propre compte.
- CA26 (edge cases) : une catégorie inactive reste proposée, signalée inactive, dans le formulaire
  d'un point de collecte, et on peut la cocher. Deux points peuvent porter le même nom.
- CA27 (sécurité, CLAUDE.md #9) : un POST d'administration avec un jeton CSRF invalide est refusé
  et ne modifie rien. Un identifiant inconnu renvoie 404.
- CA28 (FR-11) : le jeu de démonstration contient des catégories, dont au moins une encombrante et une
  inactive, et au moins un point de collecte de chaque type, chacun acceptant au moins une
  catégorie. Son chargement n'écrit aucune entrée de journal.
- CA29 (critère de succès, US-1.3, US-2.3, US-4.1) : un administrateur crée une catégorie puis un
  point de collecte qui l'accepte sans quitter l'administration, sur mobile comme sur bureau.
- CA30 (FR-10, US-3.4, edge case enregistrement sans changement) : enregistrer une modification sans
  aucun changement affiche le message de succès habituel et redirige vers la liste, sans écrire
  d'entrée de journal.

## Tests obligatoires déclenchés (testing.md)

| Domaine | Test exigé | ID(s) qui le couvrent |
|---|---|---|
| Paiement | Non déclenché : aucun paiement | — |
| Webhooks | Non déclenché : aucun webhook | — |
| Autorisation : anonyme → login | Toutes les URL `/admin` | F1 |
| Autorisation : mauvais rôle → 403 | `ROLE_USER` et `ROLE_COLLECTOR` sur toutes les pages (GET) et les actions (POST) | F2, F3 |
| Autorisation : défense en profondeur (security.md) | `#[IsGranted('ROLE_ADMIN')]` sur chaque contrôleur admin | U14 |
| Autorisation : adresse d'une demande non acceptée | Non déclenché : aucune `PickupRequest` (les adresses des points de collecte sont publiques) | — |
| Autorisation : CSRF sur les POST (CLAUDE.md #9) | Jeton invalide → refus, rien n'est modifié | F17, F37 |
| Journal des actions admin (security.md « every admin action is logged ») | Qui, quoi, quand, avant/après, pas de faux positif | F40 à F49, et l'absence de journal vérifiée dans F3, F11, F28, F29, F33 |
| Workflow / `status_history` | Non déclenché : aucune transition de demande | — |
| Règles métier (unitaires) | Bornes du prix en centimes, acceptation du géocodage BAN, plages de `GeoPoint`, nettoyage du nom | U1 à U13 ; bornes du prix aussi en F19 et F21 (contraintes du validateur, qui demandent le noyau) |
| Formulaires : cas valide + cas invalide → 422 | Catégorie, point de collecte | F10/F11, F27/F30 |
| E2E Playwright | Les deux parcours de testing.md (« publier une demande », « accepter, collecter, déposer ») ne sont pas touchés. Le plan prévoit un parcours admin | E1 |

## Tests unitaires (tests/Unit)

Tous en `TestCase` pur, sans noyau. `BanGeocoder` reçoit un `MockHttpClient` dont la `base_uri` est fixée dans le test.

| ID | Classe ciblée | Cas testé | Critère |
|---|---|---|---|
| U1 | `App\Geo\BanGeocoder` — `tests/Unit/Geo/BanGeocoderTest.php` | Résultat `housenumber`, score 0,9, code postal identique : renvoie un `GeoPoint` avec la latitude = `coordinates[1]` et la longitude = `coordinates[0]`. La requête est un `GET /search` avec `q="<voie> <commune>"`, `postcode=<cp>` et `limit=1` | CA20, CA15 |
| U2 | `BanGeocoder` — idem | Un résultat de type `street` est accepté | CA20 |
| U3 | `BanGeocoder` — idem | Seuil du score (data provider) : 0,6 accepté, 0,59 → `AddressNotFound` | CA20, CA16 |
| U4 | `BanGeocoder` — idem | Code postal du résultat différent de celui saisi → `AddressNotFound` | CA20, CA16 |
| U5 | `BanGeocoder` — idem | Type `municipality` ou `locality` (data provider) → `AddressNotFound` | CA20, CA16 |
| U6 | `BanGeocoder` — idem | `features` vide → `AddressNotFound` | CA20, CA16 |
| U7 | `BanGeocoder` — idem | Erreur de transport (`MockResponse` avec `error`) → `GeocodingUnavailable` | CA20, CA17 |
| U8 | `BanGeocoder` — idem | Dépassement de délai (réponse qui n'arrive pas dans le délai) → `GeocodingUnavailable` | CA20, CA17 |
| U9 | `BanGeocoder` — idem | Statut hors 2xx (data provider : 500, 503, 400) → `GeocodingUnavailable` | CA20, CA17 |
| U10 | `App\Geo\GeoPoint` — `tests/Unit/Geo/GeoPointTest.php` | Les bornes de latitude (±90) et de longitude (±180) sont acceptées. Une valeur juste au-delà est refusée (data provider) | CA21 |
| U11 | `GeoPoint` — idem | `toDecimalStrings()` produit des chaînes à 7 décimales (arrondi d'une valeur qui en a plus) | CA21, CA15 |
| U12 | `App\Entity\DeviceCategory` — `tests/Unit/Entity/DeviceCategoryTest.php` | `setName('  Ordinateur portable  ')` enregistre `'Ordinateur portable'` | CA7, CA8 |
| U13 | `App\Entity\CollectionPoint` — `tests/Unit/Entity/CollectionPointTest.php` | `locate(GeoPoint)` puis `getGeoPoint()` rend les mêmes coordonnées (conversion string DECIMAL ↔ float) | CA15, CA21 |
| U14 | Contrôleurs `App\Controller\Admin\*` — `tests/Unit/Controller/Admin/AdminControllersSecurityTest.php` | Par réflexion, chaque classe du namespace (`DashboardController`, `DeviceCategoryController`, `CollectionPointController`) porte `#[IsGranted('ROLE_ADMIN')]` au niveau de la classe. Ce test ne peut pas être fonctionnel, car l'`access_control` bloque la requête avant | CA4 |

## Tests fonctionnels (tests/Functional)

`CollectionPointEditor` et `AdminActionLogListener` sont testés en `KernelTestCase` sur la vraie
base (rollback DAMA), comme le prévoit la ligne Conformance « Required tests » du plan : ils
dépendent de l'UnitOfWork (données d'origine, change sets, `onFlush`/`postFlush`).

### Accès — `tests/Functional/Controller/Admin/AdminAccessTest.php`

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F1 | `/admin`, `/admin/categories`, `/admin/categories/new`, `/admin/categories/{id}/edit`, `/admin/collection-points`, `/admin/collection-points/new`, `/admin/collection-points/{id}/edit` | Anonyme, GET (data provider) → redirection vers `/login` | CA1 |
| F2 | Mêmes URL | Connecté en `ROLE_USER`, puis en collecteur (`UserFactory::new()->collector()`), GET (data provider rôle × URL) → 403 | CA2 |
| F3 | POST `/admin/categories/new`, POST `/admin/collection-points/new`, POST `/admin/categories/{id}/edit` | `ROLE_USER` qui poste des données valides → 403. Aucune ligne créée ni modifiée, aucune entrée `admin_action_log` | CA2, CA24 |
| F4 | GET `/admin` | Administrateur → redirection vers `/admin/categories` | CA3 |
| F5 | GET `/` (en-tête) | Le lien « Administration » vers `/admin` est présent pour un administrateur et absent pour un particulier et pour un collecteur | CA2, CA3 |
| F6 | Routeur — `tests/Functional/Routing/AdminRoutesTest.php` (KernelTestCase) | Aucune route `app_admin_*` ne s'appelle `*_delete` ni n'accepte `DELETE` ; toutes les routes `app_admin_*` ont un chemin qui commence par `/admin` | CA11, CA1 |

### Catégories — `tests/Functional/Controller/Admin/DeviceCategoryControllerTest.php`

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F7 | GET `/admin/categories`, `?page=2` | 11 catégories créées dans le désordre. La page 1 liste les 10 premières dans l'ordre alphabétique, la page 2 la onzième. Une ligne donnée affiche son nom, « 12,50 € », encombrant « oui » et active « non » | CA5 |
| F8 | GET `/admin/categories?q=ordi` | « Ordinateur portable » et « Écran d'ORDINATEUR » sont listés, « Lave-linge » ne l'est pas | CA6 |
| F9 | GET `/admin/categories?q=ordi&page=2` | Avec 12 catégories correspondantes et 3 autres, le lien de page 2 garde `q=ordi`, et la page 2 ne contient que des correspondances (2 lignes) | CA6 |
| F10 | POST `/admin/categories/new` | Nom « `  Ordinateur portable  ` », description, prix « 12,50 », encombrant et active cochés : réponse 303 vers `/admin/categories`, message de succès après la redirection. En base : nom sans espaces de bord, `priceCents` = 1250, drapeaux corrects | CA7, CA10 |
| F11 | POST `/admin/categories/new` | Nom vide et prix vide : réponse 422 avec une erreur rattachée au nom et une autre rattachée au prix. Aucune catégorie ni entrée de journal n'est créée | CA9, CA24 |
| F12 | POST `/admin/categories/new` | « Ordinateur portable » existe. La soumission de « ordinateur portable », puis de « `  Ordinateur portable ` » (data provider), renvoie 422 avec une erreur sur le nom. Il reste une seule catégorie | CA8 |
| F13 | POST `/admin/categories/{id}/edit` | Renommer une autre catégorie en « ordinateur portable » renvoie 422 avec une erreur sur le nom. Son nom reste inchangé en base | CA8 |
| F14 | POST `/admin/categories/{id}/edit` | Modifier le prix d'une catégorie sans toucher à son nom ne déclenche pas d'erreur d'unicité : réponse 303, nouveau prix enregistré | CA8 |
| F15 | POST `/admin/categories/{id}/edit` puis GET `/admin/categories` et `/admin/categories/{id}/edit` | Décocher « active » donne une réponse 303 et un message de succès. La catégorie est listée inactive, sa page de modification répond toujours, et la recocher la réactive | CA11 |
| F16 | POST `/admin/categories/{id}/edit` | Une catégorie acceptée par 2 points est désactivée : réponse 303, et les 2 points la gardent dans leurs catégories acceptées | CA12 |
| F17 | POST `/admin/categories/new`, `/admin/categories/{id}/edit` | Jeton `_token` invalide → 422. Aucune création, aucune modification en base | CA27 |
| F18 | GET `/admin/categories/999999/edit` | Administrateur → 404 | CA27 |
| F21 | POST `/admin/categories/new` (data provider) | Prix « 0,01 » → créé avec 1 centime. Prix « 10 000,00 » → créé avec 1 000 000. Prix « 10 000,01 », puis « 0 » → 422 avec une erreur sur le prix | CA10, CA9 |

### Validation des entités — KernelTestCase avec le service `validator`

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F19 | `DeviceCategory` — `tests/Functional/Entity/DeviceCategoryValidationTest.php` | `priceCents` (data provider) : -1, 0 et 1 000 001 donnent une violation, 1 et 1 000 000 aucune | CA10 |
| F20 | `DeviceCategory` — idem | Le nom vide ou de 101 caractères donne une violation, 100 caractères aucune. La description à `null` est valide | CA9 |
| F22 | `CollectionPoint` — `tests/Functional/Entity/CollectionPointValidationTest.php` | `postalCode` (data provider) : « 7500 », « 750001 », « 75 00 » et « ABCDE » sont invalides, « 75001 » et « 01000 » valides | CA18 |
| F23 | `CollectionPoint` — idem | Nom vide ou de 151 caractères, voie vide, commune vide, horaires de 256 caractères, aucune catégorie acceptée : chacun donne une violation sur son champ. Nom de 150 caractères et horaires `null` ou de 255 caractères : valides | CA18 |

### Points de collecte — `tests/Functional/Controller/Admin/CollectionPointControllerTest.php`

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F24 | GET `/admin/collection-points`, `?page=2` | 11 points créés dans le désordre. La page 1 liste les 10 premiers dans l'ordre alphabétique, la page 2 le onzième. Une ligne affiche son nom, le libellé traduit du type, sa commune et actif « oui/non » | CA13 |
| F25 | GET `/admin/collection-points?q=Lyon` | Le point nommé « Déchetterie Lyon 7e » (commune Villeurbanne) et le point situé dans la commune « Lyon » sont listés. Un point « Recyclerie Bron » (commune Bron) ne l'est pas | CA14 |
| F26 | GET `?type=dechetterie`, puis `?q=Lyon&type=dechetterie` | Le filtre seul ne liste que les déchetteries. Combiné à la recherche, il ne liste que les déchetteries qui contiennent « Lyon » dans le nom ou la commune | CA14 |
| F51 | GET `?type=foo`, puis `?q=Lyon&type=foo` | Avec des points de chaque type : `?type=foo` liste tous les points, comme sans filtre. `?q=Lyon&type=foo` liste exactement les points qui correspondent à « Lyon », quel que soit leur type. La réponse n'est pas une erreur | CA14 |
| F27 | POST `/admin/collection-points/new` | Nom, type, voie « 10 rue de la Paix », code postal « 75002 », commune, horaires, deux catégories et actif : réponse 303 vers la liste et message de succès. En base : coordonnées de `InMemoryGeocoder`, `source` à null, les 2 catégories liées, actif à vrai | CA15 |
| F28 | POST `/admin/collection-points/new` | Voie « 1 rue introuvable » → 422. Le message traduit `collection_point.address.not_found` est rattaché à la voie. Aucun point ni entrée de journal n'est créé | CA16, CA24 |
| F29 | POST `/admin/collection-points/new` | Voie « 1 rue indisponible » → 422 avec le message « réessayer plus tard » (`collection_point.address.geocoding_unavailable`). Aucun point ni entrée de journal n'est créé | CA17, CA24 |
| F30 | POST `/admin/collection-points/new` | Aucune catégorie cochée et code postal « 750 » : réponse 422 avec une erreur sur les catégories acceptées et une autre sur le code postal. Aucun point n'est créé | CA18, CA9 |
| F31 | POST `/admin/collection-points/{id}/edit` | Le point a été créé par la factory avec les coordonnées A. Changer la voie (adresse valide) donne une réponse 303, et les coordonnées en base deviennent celles de `InMemoryGeocoder` | CA19 |
| F32 | POST `/admin/collection-points/{id}/edit` | Point aux coordonnées A dont seuls les horaires changent : réponse 303, horaires mis à jour, coordonnées toujours égales à A | CA19 |
| F33 | POST `/admin/collection-points/{id}/edit` | Remplacer la voie par « 1 rue introuvable » donne une réponse 422 avec une erreur sur la voie. Après `clear()` de l'EntityManager, la base garde l'ancienne voie et les coordonnées A, sans entrée de journal | CA19, CA16, CA24 |
| F34 | GET puis POST `/admin/collection-points/new` | Une catégorie inactive est proposée dans le formulaire avec la mention « (inactive) ». La cocher et enregistrer donne une réponse 303, et la catégorie est liée au point | CA26 |
| F35 | POST `/admin/collection-points/new` | Créer un point qui porte le nom d'un point existant donne une réponse 303, et il y a deux points de ce nom en base | CA26 |
| F36 | GET `/admin/collection-points/999999/edit` | Administrateur → 404 | CA27 |
| F37 | POST `/admin/collection-points/new`, `/admin/collection-points/{id}/edit` | Jeton `_token` invalide → 422. Aucune création, aucune modification, et l'adresse n'est pas géocodée (coordonnées A inchangées en modification) | CA27 |

### Service de géocodage à l'enregistrement — `tests/Functional/Service/CollectionPointEditorTest.php` (KernelTestCase)

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F38 | `CollectionPointEditor::save()` | Un point nouveau, non persisté, est géocodé (coordonnées de `InMemoryGeocoder`), persisté et flushé | CA15 |
| F39 | `CollectionPointEditor::save()` | Point existant aux coordonnées A dont on modifie seulement la voie, seulement le code postal ou seulement la commune (data provider) : il est géocodé à nouveau. Si l'on modifie seulement les horaires, le nom, les catégories ou `isActive` (data provider), les coordonnées restent A. Une exception levée par le géocodeur remonte (`AddressNotFound`, `GeocodingUnavailable`) et rien n'est persisté : le nombre de points ne change pas pour un nouveau point | CA19, CA16, CA17 |

### Journal d'administration — `tests/Functional/EventListener/AdminActionLogListenerTest.php` (KernelTestCase, jeton posé dans le `TokenStorage`, `mockTime()`)

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F40 | `AdminActionLogListener` | Un admin connecté crée une `DeviceCategory`, puis un `CollectionPoint`. Chacun produit une entrée : action `created`, `admin` = l'utilisateur, `subjectType` (`DeviceCategory` puis `CollectionPoint`), `subjectId` égal à l'identifiant généré, `occurredAt` égal à l'heure figée. **`changes` à la création** : pour la catégorie, les clés sont exactement `name`, `description`, `priceCents`, `isBulky` et `isActive`, chacune `{old: null, new: <valeur enregistrée>}` (par ex. `priceCents: {old: null, new: 1250}`, `description: {old: null, new: null}` quand elle est vide). Pour le point, chaque colonne (`name`, `type` avec la valeur de l'enum, `street`, `postalCode`, `city`, `latitude`, `longitude` en chaînes décimales, `openingHours`, `source`, `isActive`) vaut `{old: null, new: <valeur>}`, et `acceptedCategories` vaut `{old: null, new: [ids triés]}`. Aucune clé `id` | CA22 |
| F41 | `AdminActionLogListener` | Modifier le prix (1250 → 1500) et `isActive` (vrai → faux) d'une catégorie produit une entrée `updated` dont `changes` vaut exactement `{priceCents: {old: 1250, new: 1500}, isActive: {old: true, new: false}}`, sans le nom ni les autres champs | CA23 |
| F42 | `AdminActionLogListener` | Passer les catégories acceptées d'un point de {c3, c1} à {c2, c1} produit une entrée `updated` dont `changes.acceptedCategories` vaut `{old: [c1, c3], new: [c1, c2]}` (identifiants triés), y compris quand seule la collection change | CA23 |
| F43 | `AdminActionLogListener` | Réaffecter à une catégorie ses valeurs actuelles puis faire un flush ne produit aucune entrée | CA24 |
| F44 | `AdminActionLogListener` | Création ou modification faite sans jeton (cas des fixtures et de la console), puis avec un jeton `ROLE_USER` (data provider) : aucune entrée | CA24 |
| F45 | `AdminActionLogListener` | Une création produit exactement une entrée : l'`AdminActionLog` lui-même n'est pas journalisé, et la garde de ré-entrée du second flush tient. Un flush suivant sans changement n'ajoute rien | CA24, CA22 |
| F46 | `AdminActionLogListener` | Deux administrateurs modifient la même catégorie l'un après l'autre (le prix, puis le nom). La base porte les dernières valeurs, et il y a deux entrées `updated`, chacune rattachée à son administrateur | CA25 |

### Journal, de bout en bout par HTTP — F47 et F49 dans `DeviceCategoryControllerTest.php`, F48 dans `CollectionPointControllerTest.php`

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F47 | POST `/admin/categories/new` puis POST `/admin/categories/{id}/edit` | Après la création puis la modification par l'admin connecté, il y a 2 entrées (`created`, `updated`) au nom de cet admin, sur cette catégorie. L'entrée `created` porte `name: {old: null, new: <nom saisi>}` et `priceCents: {old: null, new: 1250}`, et l'entrée `updated` ne contient que les champs modifiés (test indépendant de US-3) | CA22, CA23 |
| F48 | POST `/admin/collection-points/new` | La création d'un point par HTTP produit une entrée `created` avec `subjectType` = `CollectionPoint`. Son `changes.acceptedCategories` vaut `{old: null, new: [ids triés des catégories cochées]}` | CA22 |
| F49 | POST `/admin/categories/{id}/edit` | Soumettre le formulaire de modification sans rien changer (description vide, prix « 12,50 ») donne une réponse 303 vers `/admin/categories`, et le message de succès habituel s'affiche après la redirection. Aucune entrée de journal n'est écrite : la conversion du formulaire ne crée pas de faux changement (`''`/`null`, euros/centimes) | CA30, CA24 |

### Jeu de démonstration — `tests/Functional/Story/AppStoryTest.php` (KernelTestCase)

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F50 | `AppStory::load()` | Le chargement donne au moins une catégorie encombrante, au moins une inactive, au moins un point de chaque `CollectionPointType`, et chaque point accepte au moins une catégorie. La table `admin_action_log` reste vide | CA28, CA24 |

## Tests E2E (tests/e2e, Playwright)

Fichier : `tests/e2e/admin-referentials.spec.js`, projets `mobile` (Pixel 7) et `desktop`. Le test
utilise les libellés et les noms de boutons, et des noms uniques suffixés par
`testInfo.project.name` et `Date.now()` (la base E2E n'est pas remise à zéro). L'env `test`
utilise `InMemoryGeocoder`.

**Compte administrateur E2E** (à créer par le test-writer) :
- `tests/e2e/support/admin-account.js` exporte les identifiants du compte, partagés par le setup et la
  spec : email `e2e.admin@pharenos.test`, prénom `Admin`, nom `E2E`, mot de passe
  `e2e-admin-pharenos-2026`. Ce mot de passe fait au moins 12 caractères, et
  `not_compromised_password` est désactivé en `when@test`.
- `tests/e2e/global-setup.js`, déclaré dans `playwright.config.js` par
  `globalSetup: './tests/e2e/global-setup.js'`, lance
  `php bin/console app:user:create-admin e2e.admin@pharenos.test Admin E2E --env=test` et envoie le
  mot de passe suivi d'un retour à la ligne sur stdin (`askHidden` lit stdin en clair quand il n'y a pas de TTY).
- Un échec est toléré seulement s'il signale la violation sur `email` (compte déjà créé par un
  lancement précédent). Tout autre code de sortie non nul fait échouer le setup avec la sortie de la commande.

| ID | Parcours | Étapes | Résultat attendu | Critère |
|---|---|---|---|---|
| E1 | Un administrateur crée une catégorie puis un point de collecte qui l'accepte | 1. Se connecter avec `e2e.admin@pharenos.test` et le mot de passe de `support/admin-account.js`. 2. Cliquer sur « Administration » dans l'en-tête. 3. Vérifier la navigation de l'admin : menu latéral sur `desktop`, navigation horizontale sur `mobile`, entrée « Catégories » avec `aria-current="page"`. 4. Cliquer sur l'ajout d'une catégorie, saisir le nom unique, une description, le prix « 12,50 », cocher encombrant, enregistrer. 5. Cliquer sur « Points de collecte », puis sur l'ajout. Saisir le nom unique, choisir le type « Déchetterie », saisir la voie « 10 rue de la Paix », le code postal « 75002 », la commune « Paris » et des horaires, cocher la catégorie créée, enregistrer. 6. Rechercher le point par son nom | Après l'étape 4 : message de succès, et la catégorie apparaît dans la liste avec « 12,50 € ». Après l'étape 5 : message de succès. Après l'étape 6 : le point est listé avec « Déchetterie » et « Paris ». À aucun moment le parcours ne quitte `/admin` | CA29, CA3, CA7, CA15 |

## Hors périmètre

- Suppression des catégories et des points, et colonne « nombre d'appareils liés » (FR-8, reportées).
  On vérifie seulement l'absence de route de suppression (F6).
- Écran de consultation du journal, import en masse, carte, tableau de bord (spec « Hors périmètre »).
- Appel réel à l'API de la Géoplateforme : `BanGeocoder` est testé avec `MockHttpClient` (U1 à U9), et
  le reste de la suite utilise `InMemoryGeocoder`. `InMemoryGeocoder`, qui sert d'outillage de test,
  n'a pas de test propre.
- Verrouillage optimiste en cas de modifications concurrentes : la spec dit que le dernier enregistrement
  l'emporte (F46 le vérifie).
- Accessibilité automatisée (axe/Lighthouse), libellés et présence des champs (testing.md : pas
  d'assertion de présence de champ), simple 200 sur les listes.
- Parcours E2E « publier une demande » et « accepter, collecter, déposer » : ils ne sont pas touchés par
  cette fonctionnalité.
