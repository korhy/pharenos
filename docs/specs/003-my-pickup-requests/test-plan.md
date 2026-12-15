# Plan de tests — 003 Mes demandes et détail d'une demande

Sources : `spec.md` (US-1 à US-3, FR-1 à FR-20, edge cases), `plan.md` (routes `GET /requests` et
`GET /requests/{id}`, `PickupRequestFilter` + `PickupRequestFilterType`, `PickupRequestRepository::createRequesterListQueryBuilder()`,
`DeviceCategoryRepository::findUsedByRequester()`, `StatusHistoryRepository::findForRequest()`,
`PickupRequestTimeline` / `TimelineStep` / `TimelineStepState`, gate « Pas de N+1 »), `.claude/rules/technical/testing.md`,
`database.md`, `security.md`, plan de tests 002 (conventions et tests existants).

Conventions (reprises de 002) :
- `WebTestCase` / `KernelTestCase`, rollback DAMA, URL écrites en dur, `createClient()` **avant** tout
  appel de factory, `$client->loginUser()`. Helpers de `tests/Functional/PickupRequestTestTrait.php`
  (`createCategories()`, `stepOneDraft()`, `completeDraft()`, `launchedDraft()`, `pageText()`,
  `normalizedText()`, `reloadRequest()`).
- **Ajout au trait (outillage de test)** : `publishedRequest(User, laptop, screen, array $attributes = [])` =
  `completeDraft(..., frozen: true)` + `status` `published` + `reference` `PH-…` + `publishedAt` +
  `PaymentFactory` `paid` (5 500 / 1 100 / 4 400), et `historyRow(PickupRequest, ?PickupStatus $from, PickupStatus $to, string $at)`
  qui persiste une `StatusHistory` datée (heure de Paris). Les statuts autres que `draft` sont posés par
  factory (données de test) ; l'application ne fait ici aucune transition.
- Comptes : `UserFactory::createOne()` (vérifié), `->unverified()`, `->collector()`, `->admin()`.
  Le collecteur des demandes acceptées : `UserFactory::new()->collector()->create(['firstName' => 'Karim', 'lastName' => 'Benali', 'email' => 'karim@example.com'])`.
  Point de collecte : `CollectionPointFactory::createOne(['name' => 'Déchetterie de Gerland', 'city' => 'Lyon'])`.
- Horloge : `ClockSensitiveTrait::mockTime('2027-01-20 10:00:00')`. Toutes les dates de factory
  (`createdAt`, `StatusHistory::createdAt`, créneaux) sont construites avec `new \DateTimeZone('Europe/Paris')`.
- Jeu de prix de référence (002) : « Ordinateur portable » 1 250 c, « Écran » 3 000 c ; demande de
  référence = 2 × Ordinateur portable + 1 × Écran (3 appareils, 55,00 €), à Lyon, créneaux le
  2027-01-10 (9 h–12 h, 14 h–18 h).
- Comptage des requêtes : `$client->enableProfiler()` avant la requête, puis
  `$client->getProfile()->getCollector('db')->getQueryCount()` (WebProfilerBundle est actif en `test`).
  On compare deux jeux de données de tailles différentes : le nombre de requêtes doit être **identique**
  (indépendant du nombre de lignes / d'appareils), ce qui neutralise les requêtes de session.
- Lignes de la liste : repérées par `tbody tr` (ou l'élément de ligne retenu par le template, une ligne
  par demande) ; la frise par l'`ol` du composant `RequestTimeline`, l'étape en cours par
  `[aria-current="step"]`.

## Questions ouvertes

Non bloquantes : chaque point a un comportement proposé, déjà reflété dans les tests cités.
**2026-12-14 — Q1 à Q6 validées par l'utilisateur telles que proposées ; plan de tests approuvé.**

- **Q1 (FR-5, FR-6, FR-7 — F18, F19, F20)** : code HTTP de la liste quand un filtre est invalide (date
  mal formée, « du » > « au »). C'est un formulaire GET en lecture seule et la liste reste affichée.
  Proposé : **200** (pas 422), le message étant sur le champ. Valeur inconnue de statut ou de
  catégorie : 200 aussi, sans message (spec : « ignoré »).
- **Q2 (FR-6 vs plan « le filtre correspondant » — F18)** : une seule borne mal formée (ex. `from=abc`
  avec `to=2027-01-05` valide) : la borne valide est-elle appliquée ? FR-6 dit « filtre de date
  ignoré », le plan « le filtre correspondant n'est pas appliqué ». Proposé : **tout le filtre de date
  est ignoré** (les deux bornes), comme pour « du » > « au » ; statut et catégorie restent appliqués.
- **Q3 (FR-14 — U3, F31)** : pour une demande **clôturée**, l'étape « Clôturée » est-elle `current`
  (mise en évidence, `aria-current`) ou `done` ? Proposé : `current` datée (c'est le statut courant),
  les quatre précédentes `done`.
- **Q4 (FR-14 — U9)** : annulation ou expiration **après un désistement** (historique published →
  accepted → published → cancelled) : « Acceptée » a été franchie puis défaite. Proposé : la frise suit
  le chemin courant, comme pour le désistement — seules les étapes jusqu'au statut d'origine de la
  dernière transition (`fromStatus` = published) sont `done` ; « Acceptée » n'apparaît pas.
- **Q5 (FR-14 — U10)** : une étape franchie sans ligne d'historique (données incohérentes, ex. jeu
  d'essai) : proposé — l'étape garde son état (`done` / `current`) avec `reachedAt` nul, sans erreur.
- **Q6 (FR-9 — F21)** : un particulier sans aucune demande qui arrive avec des filtres dans l'adresse :
  quel état vide ? Proposé : « aucune demande » (lien « Nouvelle demande »), puisqu'il n'a rien à filtrer.

## Critères d'acceptation

- CA1 (FR-1, FR-11, US-3.6) : un visiteur anonyme qui ouvre `/requests` (avec ou sans filtres) ou
  `/requests/{id}` (publiée ou brouillon) est redirigé vers `/login`.
- CA2 (FR-2, US-1.6) : la liste d'un particulier contient toutes ses demandes, tous statuts confondus,
  brouillons compris, et jamais celles d'un autre utilisateur (ni leur référence, ni leur commune).
- CA3 (FR-3, US-1.1, US-1.4, edge case page au-delà) : la liste est triée par date de création
  décroissante (à date égale, id décroissant), 10 par page ; la page 2 montre les suivantes ; une page
  au-delà de la dernière répond sans erreur avec une liste vide.
- CA4 (FR-4, US-1.2) : une ligne de demande publiée (ou au-delà) affiche la référence, la date de
  création, le nombre total d'appareils (somme des quantités), les catégories distinctes, la commune,
  le statut et un lien « Voir le détail » vers `/requests/{id}` qui sort de la Turbo Frame.
- CA5 (FR-4, US-1.3, edge case brouillon sans adresse) : une ligne de brouillon affiche « Brouillon »,
  aucune référence, la date de création, les appareils, la commune seulement si elle est connue, et un
  lien « Reprendre » vers l'étape courante (`/items`, `/location` ou `/summary`).
- CA6 (FR-5, US-2.1) : le filtre de statut ne garde que les demandes de ce statut, « Brouillon » compris.
- CA7 (FR-6, US-2.2) : le filtre « du » / « au » (seul ou les deux) ne garde que les demandes créées
  entre ces deux jours inclus, en jours calendaires de l'heure de Paris.
- CA8 (FR-7, US-2.3, edge case catégorie désactivée) : le filtre de catégorie propose les seules
  catégories présentes dans les demandes du particulier (désactivées comprises), triées par nom, et
  garde les demandes contenant au moins un appareil de cette catégorie, chacune une seule fois.
- CA9 (FR-8, US-2.4, US-1.4) : les filtres se combinent (ET), restent dans l'adresse de la page et sont
  conservés par les liens de pagination.
- CA10 (FR-6, US-2.6, edge case dates mal formées) : une date « du » postérieure à « au » ou une date
  mal formée produit un message sur le champ et le filtre de date n'est pas appliqué ; les autres
  filtres restent appliqués.
- CA11 (FR-5, FR-7, US-2.6) : un statut ou une catégorie inconnus dans l'adresse (y compris la catégorie
  d'un autre particulier) sont ignorés, sans erreur.
- CA12 (FR-9, US-1.5, US-2.5) : liste vide — « aucune demande » avec un lien « Nouvelle demande » quand
  le particulier n'a aucune demande ; « aucune demande ne correspond » avec un lien « Effacer les
  filtres » quand les filtres ne gardent rien. Les deux messages sont distincts.
- CA13 (FR-10, US-1.1) : le menu principal d'un utilisateur connecté contient « Mes demandes » vers
  `/requests` (marqué comme page courante sur cette page) ; pas celui d'un visiteur.
- CA14 (FR-11, US-3.6) : le détail d'une demande n'est accessible qu'à son auteur (quel que soit son
  rôle) ; un autre particulier, un collecteur ou un administrateur reçoit 403 sans aucune information
  sur la demande ; un id inconnu donne 404.
- CA15 (FR-12, US-3.5) : le détail d'un brouillon redirige son auteur vers l'étape courante.
- CA16 (FR-13, US-3.1) : le détail affiche la référence, la date de création, le statut et le montant
  total payé.
- CA17 (FR-14, US-3.1) : la frise suit Publiée → Acceptée → Collectée → Déposée → Clôturée ; chaque
  étape franchie porte la date de la **dernière** entrée d'historique vers ce statut ; l'étape en cours
  est mise en évidence ; les étapes suivantes sont à venir, sans date.
- CA18 (FR-14, plan) : après un désistement (retour à Publiée), la frise reflète le statut courant :
  « Publiée » en cours, datée du retour ; « Acceptée » à venir, sans date.
- CA19 (FR-14, US-3.4) : une demande annulée ou expirée montre les étapes franchies puis l'état final
  daté et mis en évidence, sans étape à venir.
- CA20 (FR-15, US-3.2, edge cases catégorie désactivée et créneau non retenu) : le détail affiche chaque
  appareil (catégorie, désignation, quantité, état), l'adresse complète, les informations d'accès, le
  téléphone, le commentaire et les créneaux proposés (jour, heures de début et de fin, heure de Paris) ;
  avant acceptation, aucun créneau n'est marqué comme retenu.
- CA21 (FR-16, US-3.3) : à partir d'Acceptée, le détail indique le créneau retenu et le prénom du
  collecteur (ni son nom, ni son email) ; pas avant.
- CA22 (FR-17, US-3.3) : à partir de Déposée, le détail indique le nom et la commune du point de
  collecte ; pas avant.
- CA23 (FR-18, US-3.4) : une demande annulée affiche son motif d'annulation.
- CA24 (FR-19, US-3.7) : la page de retour de paiement d'une demande publiée propose un lien vers son
  détail ; pas tant que la demande n'est pas publiée.
- CA25 (FR-20) : le détail ne propose aucune action de modification (ni lien vers les étapes, ni
  formulaire d'action sur la demande) ; il propose « Retour à mes demandes ».
- CA26 (database.md, plan gate « Pas de N+1 ») : le nombre de requêtes de la page de liste ne dépend
  pas du nombre de demandes ni d'appareils affichés ; celui du détail ne dépend pas du nombre
  d'appareils ni de créneaux.
- CA27 (critères de succès, testing.md) : sur mobile et sur bureau, un particulier qui vient de publier
  une demande la retrouve dans « Mes demandes » depuis le menu, filtre la liste, puis ouvre son détail ;
  la page « Mes demandes » ne défile pas horizontalement sur téléphone.

## Tests obligatoires déclenchés (testing.md)

| Domaine | Test exigé | ID(s) qui le couvrent |
|---|---|---|
| Paiement (confirmé, abandonné, remboursement, transfert unique) | Non déclenché : lecture seule, le montant payé est seulement affiché (F28) | — |
| Webhooks (signature, idempotence) | Non déclenché | — |
| Autorisation : anonyme → login | Liste et détail | F8, F24 |
| Autorisation : mauvais rôle / autre utilisateur → 403 | Détail : autre particulier, collecteur, admin, sans fuite ; l'auteur collecteur garde l'accès ; liste bornée au particulier connecté ; voter `VIEW` déjà couvert par U9 de 002 (inchangé) | F25, F36, F9, F1 |
| Autorisation : un collecteur tiers ne lit jamais l'adresse | Le détail (adresse, accès, téléphone) est refusé à tout collecteur qui n'est pas l'auteur, sans fuite | F25 |
| Autorisation : un particulier ne voit que ses demandes | Liste, dépôt et détail | F1, F9, F20, F25 |
| Autorisation : CSRF sur les POST | Non déclenché : deux pages GET en lecture seule ; F37 vérifie qu'aucune action n'est exposée sur le détail | — |
| Workflow : gardes + ligne `status_history` | Non déclenché (aucune transition) ; la lecture de `status_history` est couverte | U1 à U10, F7, F29 à F34 |
| Règles métier (unitaires) | Frise (`PickupRequestTimeline`), contrainte « du ≤ au » ; prix, plafonds, code de remise, distance non touchés | U1 à U11 |
| Formulaires : cas valide + cas invalide | Filtre GET : valeurs valides appliquées ; valeurs invalides → message sur le champ, filtre ignoré (code HTTP : Q1) | F14 à F20 |
| Pas de N+1 (database.md) | Liste et détail à nombre de requêtes constant | F23, F38 |
| E2E Playwright « publier une demande » | Parcours étendu jusqu'à « Mes demandes » puis le détail, mobile + bureau | E1 |
| E2E « accepter, collecter, déposer » | Non déclenché : parcours collecteur | — |

## Tests unitaires (tests/Unit)

`TestCase` pur, sans noyau. Les `StatusHistory` sont construites à la main (`new StatusHistory($request, null, $from, $to, $date)`),
listées dans l'ordre chronologique (celui que rend `findForRequest()`). Dates T1 < T2 < T3 < T4 < T5
en `Europe/Paris`.

| ID | Classe ciblée | Cas testé | Critère |
|---|---|---|---|
| U1 | `App\PickupRequest\PickupRequestTimeline` — `tests/Unit/PickupRequest/PickupRequestTimelineTest.php` | Statut `published`, historique draft→published (T1) : 5 étapes dans l'ordre Publiée, Acceptée, Collectée, Déposée, Clôturée ; Publiée `current` datée T1 ; les 4 autres `upcoming` avec `reachedAt` nul | CA17 |
| U2 | idem | (data provider) `accepted`, `collected`, `deposited` avec l'historique nominal (T1…T4) : les étapes antérieures `done` datées de leur entrée, l'étape du statut courant `current` datée, les suivantes `upcoming` sans date ; toujours 5 étapes | CA17 |
| U3 | idem | `closed` après le parcours complet (T1…T5) : Publiée à Déposée `done` datées, Clôturée `current` datée T5 (Q3) ; aucune étape `upcoming` | CA17 |
| U4 | idem | Dernière entrée retenue : historique published (T1), accepted (T2), published (T3, désistement), accepted (T4), statut `accepted` → Publiée `done` datée **T3**, Acceptée `current` datée **T4** | CA17, CA18 |
| U5 | idem | Désistement : historique published (T1), accepted (T2), published (T3), statut `published` → Publiée `current` datée T3 ; Acceptée `upcoming` avec `reachedAt` **nul** malgré l'entrée T2 ; Collectée à Clôturée `upcoming` | CA18 |
| U6 | idem | Annulée depuis Publiée : published (T1), cancelled (T2) → exactement 2 étapes : Publiée `done` T1, Annulée `current` T2 ; aucune `upcoming` | CA19 |
| U7 | idem | Annulée depuis Acceptée : published (T1), accepted (T2), cancelled (T3) → Publiée `done` T1, Acceptée `done` T2, Annulée `current` T3 ; 3 étapes | CA19 |
| U8 | idem | Expirée : published (T1), expired (T2) → Publiée `done` T1, Expirée `current` T2 ; 2 étapes | CA19 |
| U9 | idem | Annulée après désistement (Q4) : published (T1), accepted (T2), published (T3), cancelled (T4) → Publiée `done` T3, Annulée `current` T4 ; Acceptée absente | CA18, CA19 |
| U10 | idem | Historique incomplet (Q5) : statut `accepted`, historique draft→published (T1) seulement → aucune exception ; Publiée `done` T1, Acceptée `current` avec `reachedAt` nul | CA17 |
| U11 | `App\Dto\PickupRequestFilter` (contrainte `Callback`) — `tests/Unit/Dto/PickupRequestFilterTest.php` (validateur `Validation::createValidatorBuilder()->enableAttributeMapping()`) | (data provider) `from` 2027-01-06 / `to` 2027-01-05 → une violation, chemin `createdTo`, message `my_requests.filter.date_range_invalid` ; `from` = `to` = 2027-01-05, `from` seul, `to` seul, aucun → aucune violation | CA10, CA7 |

## Tests fonctionnels (tests/Functional)

### Dépôts — KernelTestCase (`mockTime`)

`tests/Functional/Repository/PickupRequestRepositoryTest.php` (ajout), `DeviceCategoryRepositoryTest.php`,
`StatusHistoryRepositoryTest.php`. Les filtres sont passés comme `PickupRequestFilter` déjà nettoyé
(le nettoyage des valeurs invalides est vérifié au niveau HTTP).

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F1 | `PickupRequestRepository::createRequesterListQueryBuilder()` | Particulier A : un brouillon, une `published`, une `closed`, une `cancelled` ; particulier B : deux `published`. Filtre vide → exactement les 4 demandes de A, triées par `createdAt` décroissant ; deux demandes de A au même `createdAt` → la plus grande `id` d'abord | CA2, CA3 |
| F2 | idem (data provider sur le statut) | `draft`, `published`, `cancelled` → seules les demandes de A de ce statut ; un statut sans demande → 0 résultat | CA6 |
| F3 | idem | Demandes de A créées (Paris) le 2027-01-04 23:59:59, 2027-01-05 00:00:00, 2027-01-05 23:30:00, 2027-01-06 00:00:00. `from` = `to` = 2027-01-05 → les 2 du 05 ; `from` seul 2027-01-05 → les 3 dernières ; `to` seul 2027-01-05 → les 3 premières | CA7 |
| F4 | idem | R1 = 2 lignes « Ordinateur portable » + 1 « Écran », R2 = « Écran » seul, R3 = un appareil d'une catégorie « Ancienne TV » ensuite désactivée. Filtre « Ordinateur portable » → R1 **une seule fois** (pas de doublon dû aux deux lignes) ; filtre « Écran » → R1, R2 ; filtre « Ancienne TV » → R3 | CA8 |
| F5 | idem | Combinaison statut `published` + `from`/`to` + « Écran » : seule la demande qui répond aux trois est gardée (trois demandes proches manquent chacune un critère) ; la pagination KnpPaginator sur ce QueryBuilder rend le bon total | CA9 |
| F6 | `DeviceCategoryRepository::findUsedByRequester()` | A utilise « Écran » (2 demandes) et la catégorie désactivée « Ancienne TV » ; B utilise « Imprimante » ; « Tablette » n'est utilisée par personne → [« Ancienne TV », « Écran »] : distinctes, triées par nom, désactivée incluse, sans celles de B ni les inutilisées | CA8 |
| F7 | `StatusHistoryRepository::findForRequest()` | 3 lignes pour R1 insérées dans le désordre (T3, T1, puis une seconde à T1), et 2 lignes pour R2 → les 3 de R1 dans l'ordre `createdAt`, puis `id` ; aucune de R2 | CA17 |

### Mes demandes — `tests/Functional/Controller/PickupRequest/MyPickupRequestsTest.php` (`mockTime`)

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F8 | GET `/requests`, `/requests?status=published&page=2` | Anonyme (data provider) → redirection vers `/login` | CA1 |
| F9 | GET `/requests` | A (publiée à Lyon `PH-AAAAAAAA`, brouillon) ; B (publiée à Marseille `PH-BBBBBBBB`). Connecté en A : 2 lignes, `PH-AAAAAAAA` présent, `PH-BBBBBBBB` et « Marseille » absents. Même résultat pour un A collecteur (`->collector()`) et pour un A non vérifié (accès `ROLE_USER`) | CA2 |
| F10 | GET `/requests` | Demande de référence publiée : la ligne affiche la référence, la date de création, « 3 appareils » (2 + 1), « Ordinateur portable » et « Écran » chacun une fois, « Lyon », le libellé « Publiée », et un lien « Voir le détail » `href="/requests/{id}"` avec `data-turbo-frame="_top"` | CA4 |
| F11 | GET `/requests` | Trois brouillons : sans appareil (factory), `stepOneDraft()` (sans adresse), `completeDraft()`. Chaque ligne : « Brouillon », pas de référence `PH-`, la date de création, le nombre d'appareils ; commune vide pour les deux premiers, « Lyon » pour le troisième ; « Reprendre » vers `/requests/{id}/items`, `/requests/{id}/location`, `/requests/{id}/summary` respectivement (`data-turbo-frame="_top"`) ; aucun lien « Voir le détail » sur ces lignes | CA5 |
| F12 | GET `/requests`, `?page=2`, `?page=5` | 12 demandes publiées de A créées à des jours différents : page 1 → 10 lignes, de la plus récente à la 10e ; page 2 → les 2 plus anciennes ; `?page=5` → 200, aucune ligne, pas d'erreur | CA3 |
| F13 | GET `/requests?status=published&from=2027-01-01&to=2027-01-31&category={écran}` | 12 publiées qui répondent aux filtres + 3 `closed` + 2 hors période : la page 1 a 10 lignes, les liens de pagination portent `status=published`, `from`, `to` et `category` ; suivre le lien de la page 2 → 2 lignes, toutes conformes aux filtres ; les champs du formulaire restent préremplis | CA9, CA3 |
| F14 | GET `/requests?status=…` (data provider : `draft`, `published`, `accepted`, `cancelled`) | A a une demande dans chacun des 8 statuts → une seule ligne, du statut demandé (libellé affiché) | CA6 |
| F15 | GET `/requests?from=2027-01-05&to=2027-01-05` ; `?from=2027-01-05` ; `?to=2027-01-05` | Jeu de bornes de F3 → respectivement 2, 3 et 3 lignes, les bonnes ; aucun message d'erreur | CA7 |
| F16 | GET `/requests`, `?category={id}` | Les options du filtre de catégorie sont exactement les catégories des demandes de A, triées par nom, y compris la désactivée « Ancienne TV » ; « Imprimante » (B seulement) et « Tablette » (inutilisée) absentes. `?category={écran}` → seules les demandes de A contenant un écran ; `?category={ancienne tv}` → la demande concernée, avec « Ancienne TV » affichée dans sa ligne | CA8 |
| F17 | GET `/requests?status=published&from=…&to=…&category=…` | Mêmes données que F5 → une seule ligne (ET) ; chaque filtre retiré un à un élargit le résultat | CA9 |
| F18 | GET `/requests?status=published&from=…&to=…` (data provider) | `from=2027-13-45` ; `from=abc` ; `to=05/01/2027` ; `from=abc&to=2027-01-05` (Q2) → code HTTP selon Q1 (proposé 200), un message d'erreur rattaché au champ mal formé, **aucune** borne de date appliquée (des demandes publiées hors période sont listées), le filtre de statut toujours appliqué (pas de brouillon listé) | CA10 |
| F19 | GET `/requests?from=2027-01-06&to=2027-01-05&category={écran}` | Code HTTP selon Q1 ; le message `my_requests.filter.date_range_invalid` est affiché sur le champ « au » ; les deux bornes sont ignorées (des demandes du 04 et du 07 sont listées) ; la catégorie reste appliquée | CA10 |
| F20 | GET `/requests` (data provider) | `status=unknown` ; `status=` ; `category=999999` ; `category=abc` ; `category={id d'une catégorie utilisée par B seulement}` → pas d'erreur serveur, toutes les demandes de A listées (filtre ignoré), aucune demande de B | CA11, CA2 |
| F21 | GET `/requests`, `/requests?status=published` (sans demande), `/requests?status=closed` | Particulier sans demande : message « aucune demande », lien « Nouvelle demande » vers `/requests/new`, pas de lien « Effacer les filtres » ; même état avec `?status=published` (Q6). Particulier avec une seule demande publiée et `?status=closed` : message « aucune demande ne correspond », lien « Effacer les filtres » vers `/requests` sans paramètre ; le message « aucune demande » est absent | CA12 |
| F22 | GET `/`, `/requests` | En-tête d'un utilisateur connecté : un lien « Mes demandes » `href="/requests"` ; absent pour un anonyme ; sur `/requests` ce lien porte `aria-current="page"` | CA13 |
| F23 | GET `/requests` (profiler) | Jeu 1 : 2 demandes publiées de 1 appareil. Jeu 2 : 10 demandes, chacune 3 lignes d'appareils sur 2 catégories, plus un brouillon en page 2. Le nombre de requêtes Doctrine de la page 1 est le même pour les deux jeux | CA26 |

### Détail — `tests/Functional/Controller/PickupRequest/PickupRequestShowTest.php` (`mockTime`)

Données communes : demande de référence de A, publiée, `PH-AAAAAAAA`, créée le 2027-01-04 10:00,
accès « Code 1234 », téléphone « 0612345678 », commentaire « Au troisième étage », paiement `paid`
5 500 c, historique draft→published le 2027-01-05 09:00.

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F24 | GET `/requests/{id}` | Anonyme, sur la demande publiée et sur un brouillon (data provider) → redirection vers `/login` | CA1 |
| F25 | GET `/requests/{id}` | Particulier B, collecteur, administrateur (data provider), sur la demande publiée de A puis sur un brouillon complet de A → 403 (le brouillon n'est pas redirigé). Le corps de la réponse ne contient ni `PH-AAAAAAAA`, ni « 5 rue Victor Hugo », ni « 69002 », ni « Lyon », ni « 0612345678 », ni « Code 1234 », ni « Au troisième étage », ni « Portable de bureau » | CA14 |
| F26 | GET `/requests/999999`, `/requests/abc` | Particulier connecté → 404 | CA14 |
| F27 | GET `/requests/{id}` (data provider) | Brouillons de A : sans appareil → 302 vers `/requests/{id}/items` ; `stepOneDraft()` → `/requests/{id}/location` ; `completeDraft()` → `/requests/{id}/summary` | CA15 |
| F28 | GET `/requests/{id}` | Demande publiée : référence, date de création, « Publiée », « 55,00 € ». Chaque appareil : « Ordinateur portable », « Portable de bureau », 2, « Fonctionnel » ; « Écran », « Écran 24 pouces », 1, « Hors service ». Adresse « 5 rue Victor Hugo », « 69002 », « Lyon », accès, téléphone, commentaire. Les deux créneaux du 10/01/2027 avec 09:00–12:00 et 14:00–18:00 (heure de Paris). Aucune mention « Créneau retenu », ni prénom de collecteur, ni point de collecte, ni motif d'annulation | CA16, CA20 |
| F29 | GET `/requests/{id}` | Frise de la demande publiée : 5 étapes dans l'ordre ; « Publiée » porte `aria-current="step"` et la date du 05/01/2027 ; « Acceptée » à « Clôturée » sans date | CA17 |
| F30 | GET `/requests/{id}` | Demande `accepted`, collecteur Karim Benali, créneau 14 h–18 h `isSelected`, historique published (05/01) puis accepted (06/01) : le créneau 14:00–18:00 est présenté comme retenu, le 09:00–12:00 ne l'est pas ; « Karim » affiché, « Benali » et « karim@example.com » absents ; pas de point de collecte. Frise : Publiée datée du 05/01, Acceptée courante datée du 06/01 | CA21, CA22, CA17 |
| F31 | GET `/requests/{id}` (data provider : `collected`, `deposited`, `closed`) | Historique complet daté. `collected` : créneau retenu et « Karim » affichés, aucun point de collecte. `deposited` et `closed` : « Déchetterie de Gerland » et sa commune affichés en plus. Pour chaque statut, l'étape correspondante porte `aria-current="step"` (`closed` : Q3) et chaque étape franchie sa date | CA22, CA21, CA17 |
| F32 | GET `/requests/{id}` (data provider) | Annulée depuis Acceptée (published 05/01, accepted 06/01, cancelled 07/01, `cancelReason` « Je n'ai plus l'appareil ») : motif affiché ; frise Publiée et Acceptée datées, « Annulée » courante datée du 07/01, ni Collectée, ni Déposée, ni Clôturée. Annulée depuis Publiée : seules Publiée et Annulée | CA23, CA19 |
| F33 | GET `/requests/{id}` | Expirée (published 05/01, expired 04/02) : frise Publiée datée, « Expirée » courante datée du 04/02, aucune autre étape ; pas de motif d'annulation | CA19 |
| F34 | GET `/requests/{id}` | Désistement : statut `published`, `collector` nul, aucun créneau retenu, historique published (05/01), accepted (06/01), published (07/01) : « Publiée » courante datée du **07/01** ; « Acceptée » sans date et sans `aria-current` ; ni prénom de collecteur ni « Créneau retenu » | CA18, CA21 |
| F35 | GET `/requests/{id}` | La catégorie « Écran » est désactivée après la publication : le détail affiche toujours « Écran » et sa ligne d'appareil | CA20 |
| F36 | GET `/requests/{id}` | L'auteur est aussi collecteur (`->collector()`) : 200 et le détail complet de **sa** demande (référence, adresse) — l'accès dépend du lien auteur / demande, pas du rôle | CA14 |
| F37 | GET `/requests/{id}` (data provider : `published`, `accepted`) | Aucun lien ni formulaire vers `/requests/{id}/items`, `/location`, `/summary`, `/checkout` ou une URL d'édition ; aucun formulaire `method="post"` dans le contenu principal (hors en-tête) ; un lien « Retour à mes demandes » `href="/requests"` | CA25 |
| F38 | GET `/requests/{id}` (profiler) | Demande `deposited` (collecteur, point de collecte, paiement, historique de 4 lignes) avec 1 appareil et 1 créneau, puis une autre identique avec 6 appareils sur 3 catégories et 5 créneaux : même nombre de requêtes Doctrine | CA26 |

### Retour de paiement — `tests/Functional/Controller/PickupRequest/PaymentReturnTest.php` (ajout, `mockTime`)

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F39 | GET `/requests/{id}/payment/return` | Demande publiée (paiement `paid`) → un lien « Voir ma demande » `href="/requests/{id}"`. `launchedDraft()` (paiement en attente) → page « en cours de confirmation » sans ce lien | CA24 |

## Tests E2E (tests/e2e, Playwright)

Fichier : `tests/e2e/publish-request.spec.js` (extension de E1 de 002), projets `mobile` (Pixel 7,
412 px) et `desktop`. Le particulier est unique par exécution : sa liste ne contient que la demande du
parcours.

| ID | Parcours | Étapes | Résultat attendu | Critère |
|---|---|---|---|---|
| E1 | Un particulier vérifié publie une demande payée, la retrouve dans « Mes demandes » et ouvre son détail | Étapes 1 à 9 de E1 (002) inchangées, la référence publiée est mémorisée. 10. Cliquer « Mes demandes » dans l'en-tête (y compris quand l'en-tête passe à la ligne sur mobile). 11. Mesurer le défilement horizontal (`document.documentElement.scrollWidth <= document.documentElement.clientWidth`). 12. Choisir le statut « Publiée » dans le filtre et cliquer « Filtrer ». 13. Cliquer « Voir le détail » sur la ligne de la référence | Étape 10 : URL `/requests`, une ligne avec la référence, « Publiée », « 3 appareils », « Paris ». Étape 11 : vrai. Étape 12 : l'URL contient `status=published`, la ligne est toujours là. Étape 13 : URL `/requests/{id}` (navigation hors de la Turbo Frame) avec la référence, « Publiée », « 37,50 € », « Portable de bureau », « 10 rue de la Paix », et l'étape « Publiée » de la frise avec `aria-current="step"` | CA27, CA13, CA4, CA6, CA9, CA16, CA17, CA20 |

## Hors périmètre

- Modifier une demande publiée, annuler avec motif (partie c), confirmer la bonne fin, republier,
  signaler : reportés ou autres lots (seule l'absence d'action est vérifiée, F37).
- Photos des appareils, code de remise, photo de preuve de dépôt : autres fonctionnalités.
- Vue « Demandes » de l'administrateur ; vue d'une demande par son collecteur (attribut du voter à
  venir avec le parcours collecteur).
- Transitions du workflow, écriture de `status_history`, paiement, webhooks : inchangés, couverts par 002.
- Voter `VIEW` : inchangé, couvert par U9 de 002.
- Rendu visuel de la frise et des badges (couleurs, jetons), accessibilité automatisée, présence des
  champs du formulaire de filtre, simple 200 sur la liste.
- Paramètre `page` non numérique (comportement par défaut de KnpPaginator, non spécifié).

---

Chemin : `docs/specs/003-my-pickup-requests/test-plan.md` — 11 tests unitaires (U1–U11), 39 tests
fonctionnels (F1–F39), 1 parcours E2E (E1, extension de 002, exécuté sur mobile et bureau).
