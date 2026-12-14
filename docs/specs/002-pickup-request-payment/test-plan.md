# Plan de tests — 002 Nouvelle demande de ramassage et paiement

Sources : `spec.md` (US-1 à US-4, FR-1 à FR-19, edge cases), `plan.md` (routes, `PickupRequestVoter`,
`PickupRequestDraftEditor`, `CheckoutStarter`, `PaymentConfirmer`, `StripeWebhookParser`,
`ProcessStripeEvent`, écouteurs Workflow, limiteurs, ligne Conformance « Tests requis »), ADR 0008,
`.claude/rules/technical/testing.md`, `payments-stripe.md`, `workflow-messenger.md`.

Conventions (reprises de 001 et des tests existants) :
- `WebTestCase` / `KernelTestCase`, rollback DAMA, URL écrites en dur, `createClient()` ou
  `FreshClientTrait::createClientWithFreshIp()` **avant** tout appel de factory, `$client->loginUser()`.
  Les tests du webhook utilisent toujours `createClientWithFreshIp()` (limiteur par IP stocké en cache).
- Comptes : `UserFactory::createOne()` (vérifié par défaut), `->unverified()`, `->collector()`, `->admin()`.
  Données : `DeviceCategoryFactory`, `PickupRequestFactory`, `PickupItemFactory`,
  `AvailabilitySlotFactory`, `PaymentFactory`. Les factories peuvent poser un `status` autre que
  `draft` (données de test) ; l'application, elle, ne passe que par le Workflow.
- Horloge : `ClockSensitiveTrait::mockTime('2027-01-04 10:00:00')` dans tout test qui saisit des
  créneaux ou vérifie `created_at`, `published_at`, `paid_at`, `status_history.created_at`. Les
  créneaux « valides » sont posés le 2027-01-10 (9 h–12 h, 14 h–18 h).
- Stripe : `PaymentGatewayInterface` = `InMemoryPaymentGateway` en `when@test` (ids `cs_test_…`
  aléatoires, URL `https://checkout.stripe.test/pay/{id}`, journal `createdRequests()` /
  `expiredSessionIds()`), récupéré par `static::getContainer()`. Aucun appel réel.
  **Commutateur de panne (à ajouter par le coder, outillage de test)** :
  `InMemoryPaymentGateway::failExpiries(bool $fail = true): void` — tant qu'il est actif,
  `expireCheckoutSession()` lève `App\Payment\PaymentGatewayUnavailable` **sans** ajouter l'id à
  `expiredSessionIds()` ; `createCheckoutSession()` n'est pas affecté. L'état vit dans le service :
  il ne survit pas au redémarrage du noyau entre deux requêtes du client. Un test qui fait une
  requête avant la requête en panne appelle `$client->disableReboot()` puis pose le commutateur juste
  avant la requête en panne (et `failExpiries(false)` pour le rétablir).
- Webhook signé : helper de test qui construit `Stripe-Signature: t=<time()>,v1=<hex HMAC-SHA256 de
  "<t>.<payload>" avec la clé whsec_test_pharenos>` et poste le corps brut sur `/webhook/stripe`.
  `ProcessStripeEvent` est routé sur `sync://` en test : l'effet est visible à la fin de la requête du
  webhook. Les emails restent dans la file en mémoire : `assertQueuedEmailCount()` /
  `getMailerMessages()`.
- Géocodage : `InMemoryGeocoder` (voie contenant « introuvable » → `AddressNotFound`,
  « indisponible » → `GeocodingUnavailable`, sinon 48.8698 / 2.3317). Les brouillons « déjà
  localisés » sont créés par factory avec des coordonnées **différentes** (A = 45.7640 / 4.8357,
  Lyon) : des coordonnées inchangées prouvent que rien n'a été réécrit.
- Jeu de prix de référence : catégorie « Ordinateur portable » 1 250 c, « Écran » 3 000 c ; brouillon
  « complet » = 2 × Ordinateur portable + 1 × Écran → total 5 500 c, commission 1 100 c, part du
  collecteur 4 400 c.

## Critères d'acceptation

- CA1 (FR-1, US-4.1) : un visiteur anonyme qui ouvre une page `/requests/...` ou poste sur une action
  `/requests/...` est redirigé vers `/login`, et rien n'est créé.
- CA2 (FR-1, US-4.2) : un particulier non vérifié qui ouvre « Nouvelle demande » voit un message lui
  demandant de vérifier son email, avec un formulaire de renvoi vers `/verify/email/resend` ; aucun
  brouillon n'est créé, même s'il poste l'étape 1.
- CA3 (FR-18) : le menu d'un utilisateur connecté propose « Nouvelle demande » vers `/requests/new` ;
  pas celui d'un visiteur anonyme.
- CA4 (US-1.1, FR-2) : l'étape 1 d'une nouvelle demande présente une seule ligne d'appareil, quantité
  à 1, et ne propose que les catégories actives, triées par nom.
- CA5 (US-1.2, FR-2, FR-5) : une étape 1 valide (deux appareils) crée un brouillon appartenant au
  particulier (sans référence, sans prix figé, sans historique ni paiement) et mène à l'étape 2.
- CA6 (US-1.3, FR-2, edge case quantité) : l'étape 1 refuse 0 ou plus de 10 appareils, une catégorie
  absente, inactive ou inconnue, une désignation vide ou de plus de 150 caractères, une quantité
  non entière, ≤ 0 ou > 20, un état absent : réponse 422, une erreur par champ en cause, rien
  n'est enregistré. Les bornes 10 appareils, 150 caractères et quantité 20 sont acceptées.
- CA7 (FR-5) : modifier l'étape 1 d'un brouillon remplace ses appareils ; une modification refusée
  laisse le brouillon intact.
- CA8 (US-1.4, FR-3, FR-4, FR-5) : une étape 2 valide enregistre l'adresse localisée (coordonnées du
  géocodeur), les informations d'accès, le téléphone, le commentaire et les créneaux, puis mène au
  récapitulatif ; une nouvelle étape 2 valide remplace l'adresse et les créneaux précédents.
- CA9 (US-1.5, FR-5) : adresse non reconnue → 422 avec un message sur l'adresse ; service
  indisponible → 422 avec un message « réessayez plus tard » ; dans les deux cas le brouillon garde
  ses valeurs précédentes.
- CA10 (FR-3) : code postal sur 5 chiffres, voie et commune obligatoires, informations d'accès
  ≤ 255, commentaire ≤ 1 000, téléphone facultatif au format français : sinon 422 avec une erreur sur
  le champ, brouillon inchangé.
- CA11 (US-1.6, FR-4, edge case doublons) : 1 à 5 créneaux, chacun dans le futur et au plus 30 jours
  après la saisie, finissant après son début, sans doublon exact ; sinon 422 avec un message sur les
  créneaux.
- CA12 (US-1.7, FR-6) : le récapitulatif affiche chaque appareil (catégorie, désignation, quantité,
  état, prix unitaire, sous-total), l'adresse, l'accès, les créneaux, le téléphone, le commentaire et
  le total = Σ prix × quantité en euros, avec des liens vers les étapes 1 et 2.
- CA13 (US-2.1, FR-7) : lancer le paiement sans cocher l'effacement des données renvoie le
  récapitulatif (422) avec une erreur sur la case ; rien n'est figé ni créé.
- CA14 (US-2.2, FR-8, FR-9) : avec la case cochée, les prix unitaires sont figés, un paiement
  `pending` est enregistré (montant, commission 20 % arrondie au centime inférieur, part du
  collecteur, EUR, id de session), une session de paiement hébergée est créée (une ligne par
  appareil, référence client, email) et le navigateur est redirigé (303) vers elle. La demande reste
  en brouillon.
- CA15 (FR-8, FR-6) : calcul du total et du partage commission / part du collecteur en centimes
  entiers, commission = ⌊total × 20 / 100⌋, part = total − commission.
- CA16 (US-2.3, FR-10, edge case retour anticipé) : la page de retour ne change aucun état ; elle
  affiche « paiement en cours de confirmation » tant que le webhook n'est pas arrivé, et l'état publié
  avec la référence ensuite.
- CA17 (US-2.4, FR-11, FR-13, FR-14, FR-15) : un webhook `checkout.session.completed` signé, payé,
  pour la session courante, marque le paiement payé (date, `payment_intent_id`), publie la demande
  (référence `PH-` + 8 caractères Crockford unique, `published_at`), écrit une ligne d'historique
  draft → published sans auteur, et met en file un reçu au particulier (référence, appareils,
  montant, date).
- CA18 (US-2.5, FR-12) : le même événement reçu deux fois est acquitté (200) sans second effet : une
  seule publication, une seule ligne d'historique, un seul email.
- CA19 (US-2.6, FR-11) : une signature absente, fausse, sur un corps modifié, périmée ou mal formée
  → 400 ; rien ne change (ni paiement, ni demande, ni historique, ni `stripe_event`, ni email).
- CA20 (edge cases) : un webhook valide pour une session invalidée, une session inconnue, une demande
  déjà publiée, un `payment_status` autre que `paid` ou un autre type d'événement est acquitté (200)
  sans effet ; les cas anormaux (session invalidée, demande introuvable ou déjà publiée) sont
  journalisés.
- CA21 (edge case plafond) : une confirmation qui arrive alors que le particulier a atteint 5
  demandes ouvertes publie quand même la demande.
- CA22 (edge case tarif) : un changement de tarif entre le lancement et la confirmation ne modifie ni
  le montant payé ni les prix figés.
- CA23 (edge case reprise) : un message `ProcessStripeEvent` traité deux fois (rejeu après erreur)
  n'a d'effet qu'une fois.
- CA24 (US-3.1, FR-10) : l'abandon (`/payment/cancel`) ramène au récapitulatif avec « paiement non
  finalisé » ; la demande reste en brouillon et le paiement peut être relancé.
- CA25 (US-3.2, FR-17) : « Nouvelle demande » liste les seuls brouillons du particulier (date de
  création, nombre d'appareils, commune si saisie) avec un lien « Reprendre » vers l'étape où il
  s'était arrêté, et propose toujours une nouvelle demande.
- CA26 (US-3.3, FR-8) : relancer le paiement expire la session précédente chez le prestataire et
  met à jour le même paiement avec une nouvelle session et les prix en vigueur.
- CA27 (US-3.4, FR-7) : si une catégorie du brouillon a été désactivée, le récapitulatif affiche un
  message invitant à modifier l'appareil concerné et le lancement du paiement est refusé.
- CA28 (US-4.3, FR-16) : un autre particulier, un collecteur ou un administrateur reçoit 403 sur les
  étapes, le récapitulatif, l'abandon, le retour et le lancement du paiement d'un brouillon qui
  n'est pas le sien, et rien ne change. Un identifiant inconnu donne 404.
- CA29 (US-4.4, FR-7, hypothèse du plan) : à 5 demandes ouvertes (statuts published, accepted,
  collected, deposited — pas draft, closed, cancelled, expired), le lancement du paiement est refusé
  avec un message sur le plafond ; à 4, il est accepté ; composer un brouillon reste possible.
- CA30 (US-4.5, FR-16) : pour une demande qui n'est plus en brouillon, son propriétaire reçoit 403 sur
  les étapes, le récapitulatif, l'abandon et le relancement du paiement (la page de retour reste
  accessible).
- CA31 (FR-7) : un brouillon incomplet (étape 2 non faite) ne peut pas lancer le paiement.
- CA32 (FR-14, workflow-messenger.md) : la state machine `pickup_request` déclare les 8 places et 8
  transitions du CDC, `draft` comme état initial ; la garde de `publish` exige un paiement `paid` et
  le statut `draft` ; chaque transition appliquée écrit exactement une ligne `status_history`
  (de, vers, auteur connecté ou nul, date de l'horloge).
- CA33 (CLAUDE.md #9) : un POST avec un jeton CSRF invalide (étapes 1 et 2, lancement du paiement)
  est refusé et ne modifie rien.
- CA34 (plan, Rate limiting) : le lancement du paiement est limité à 10 par heure et par utilisateur ;
  le webhook à 120 par minute et par IP (429 au-delà).
- CA35 (critère de succès, CDC §8) : un particulier vérifié publie une demande payée de bout en bout,
  sur mobile et sur bureau.
- CA36 (plan, Jeu d'essai) : `AppStory` ajoute un brouillon et deux demandes publiées payées
  cohérentes (référence, date de publication, prix figés, paiement payé).

- CA37 (FR-19) : un brouillon dont le paiement est `pending` sur la session S ; le particulier
  enregistre l'étape 1 ou l'étape 2 → la session S est expirée auprès de la passerelle et n'est plus
  la session courante du paiement ; un événement payé pour S ne publie rien ; le lancement suivant
  crée une nouvelle session aux prix en vigueur.
- CA38 (FR-8, FR-19, edge case « confirmation pour une tentative invalidée ») : une confirmation
  payée pour une session S qui était la session courante à la réception de l'événement, mais qui a
  été remplacée (étape enregistrée ou nouveau lancement) avant son traitement — y compris entre la
  recherche du paiement et le verrouillage de la demande — ne publie rien : la demande reste
  `draft`, le paiement reste `pending` sur sa session courante (nulle ou S2), sans `paid_at` ni
  `payment_intent_id`, aucune ligne d'historique, aucun email ; l'incident est journalisé
  (niveau `error`, session S) pour traitement manuel.
- CA39 (FR-5, FR-8, FR-19) : quand la passerelle échoue à expirer la session en attente
  (`PaymentGatewayUnavailable`), l'enregistrement de l'étape 1 ou de l'étape 2 est refusé (422, le
  formulaire est réaffiché avec « … votre modification n'a pas été enregistrée. Réessayez plus
  tard. ») et le relancement du paiement est refusé (503, récapitulatif réaffiché avec « Le paiement
  est momentanément indisponible. Réessayez dans quelques instants. ») ; dans les trois cas le
  brouillon est inchangé (appareils, adresse, créneaux, prix figés, montants du paiement) et
  `checkout_session_id` garde la session S ; aucune nouvelle session n'est créée.

## Tests obligatoires déclenchés (testing.md)

| Domaine | Test exigé | ID(s) qui le couvrent |
|---|---|---|
| Paiement : paiement confirmé | Webhook valide → payé, publiée | F37, E1 |
| Paiement : paiement confirmé — tentative invalidée | Session remplacée avant le traitement → rien n'est publié | F40, F52, F53, F54 |
| Paiement : paiement abandonné | Abandon → brouillon, reprise possible | F35, F36 |
| Paiement : remboursement à l'annulation, transfert unique à la clôture | Non déclenché : annulation (partie c) et clôture (parcours collecteur) hors de ce lot | — |
| Webhooks : signature invalide rejetée | 400, rien ne change | F39, U14 |
| Webhooks : même événement deux fois → un seul effet | Une publication, un historique, un email | F38, F46 |
| Autorisation : anonyme → login | Toutes les URL `/requests/...` | F1 |
| Autorisation : mauvais rôle / autre utilisateur → 403 | Autre particulier, collecteur, admin ; propriétaire d'une demande non brouillon | F2, F3, F4, U8, U9 |
| Autorisation : un collecteur tiers ne lit jamais l'adresse | Déclenché partiellement : les seules vues qui montrent l'adresse ici (étapes, récapitulatif) sont refusées à tout collecteur | F2 |
| Autorisation : CSRF sur les POST | Étapes 1, 2, paiement | F13, F21, F32 |
| Workflow : garde de chaque transition + ligne `status_history` | `publish` (seule appliquée dans ce lot) ; déclaration des 8 transitions | F47, F48, F49, F37 |
| Règles métier (unitaires) : calcul du prix | Total, commission arrondie, part du collecteur | U1, U2 |
| Règles métier (unitaires) : plafond de 5 demandes ouvertes | Garde dans `CheckoutStarter` ; comptage en base ; parcours HTTP | U11, F50, F31 |
| Règles métier (unitaires) : 3 acceptées, code de remise, distance | Non déclenché : parcours collecteur | — |
| Règles métier : créneaux (horloge) | `AvailabilitySlots` avec `MockClock` | U3 à U7, F19 |
| Formulaires : cas valide + cas invalide → 422 | Étape 1, étape 2, paiement ; refus sur panne de la passerelle | F9/F10, F15/F18, F27/F26, F55, F56 |
| Limiteurs (security.md, plan) | `pickup_checkout`, `stripe_webhook` | F33, F45 |
| E2E Playwright « publier une demande » | Parcours complet mobile + bureau | E1 |
| E2E « accepter, collecter, déposer » | Non déclenché : parcours collecteur | — |

## Tests unitaires (tests/Unit)

`TestCase` pur, sans noyau. Le validateur de créneaux utilise `ConstraintValidatorTestCase` avec une
`MockClock('2027-01-04 10:00:00')` injectée.

| ID | Classe ciblée | Cas testé | Critère |
|---|---|---|---|
| U1 | `App\Pricing\PriceCalculator` — `tests/Unit/Pricing/PriceCalculatorTest.php` | `itemsTotal()` : 2 × 1 250 + 1 × 3 000 = 5 500 ; une ligne 20 × 1 250 = 25 000 ; le calcul utilise le prix de la catégorie quand `unit_price_cents` est null, et le prix figé quand il est posé (prix catégorie 1 500, figé 1 250, quantité 2 → 2 500) | CA15, CA12, CA22 |
| U2 | `PriceCalculator` — idem | `split(total, 20)` (data provider) : 5 500 → 1 100 / 4 400 ; 1 999 → 399 / 1 600 ; 1 → 0 / 1 ; 1 234 567 → 246 913 / 987 654. Pour chaque cas, commission + part = total et les deux sont des `int` | CA15, CA14 |
| U3 | `App\Validator\AvailabilitySlotsValidator` — `tests/Unit/Validator/AvailabilitySlotsValidatorTest.php` | Deux créneaux le 2027-01-10 (9 h–12 h, 14 h–18 h) : aucune violation. Un créneau le jour même à 10 h 30–11 h : aucune violation | CA11, CA8 |
| U4 | idem | Créneau commençant avant maintenant (2027-01-04 09 h) ou exactement maintenant (10 h 00) → une violation sur les créneaux | CA11 |
| U5 | idem | Borne des 30 jours (hypothèse, voir Questions ouvertes Q1) : début le 2027-02-03 à 10 h 00 (= maintenant + 30 j) accepté ; 2027-02-03 à 10 h 01 et 2027-02-04 à 09 h → violation | CA11 |
| U6 | idem | Fin égale au début, fin avant le début → violation | CA11 |
| U7 | idem | Deux créneaux identiques (même début, même fin) → violation ; même début avec des fins différentes → aucune violation | CA11 |
| U8 | `App\Security\Voter\PickupRequestVoter` — `tests/Unit/Security/Voter/PickupRequestVoterTest.php` | `EDIT_DRAFT` et `PAY` (data provider) : propriétaire + `draft` → accordé ; propriétaire + `published` → refusé ; autre `ROLE_USER`, collecteur, admin → refusé ; jeton anonyme → refusé | CA28, CA30 |
| U9 | `PickupRequestVoter` — idem | `VIEW` : propriétaire → accordé en `draft` et en `published` ; autre particulier, collecteur, admin → refusé | CA28, CA16 |
| U10 | `PickupRequestVoter` — idem | `CREATE` (sujet : l'utilisateur) : vérifié → accordé, non vérifié → refusé. Un attribut non géré (ex. `ACCEPT`) → abstention | CA2 |
| U11 | `App\Payment\CheckoutStarter` — `tests/Unit/Payment/CheckoutStarterTest.php` (repository de demandes en stub, `InMemoryPaymentGateway`, EntityManager en double) | Plafond (data provider sur `countOpenByRequester`) : 4 → session créée ; 5 et 6 → `OpenRequestLimitReached`, aucune session créée, aucun paiement persisté, aucun prix figé | CA29 |
| U12 | `CheckoutStarter` — idem | Brouillon sans adresse ni créneaux → `IncompleteDraft` ; brouillon dont une catégorie est inactive → `InactiveCategoryInDraft`. Dans les deux cas : pas d'appel à la passerelle, prix non figés | CA31, CA27 |
| U13 | `App\Payment\StripeWebhookParser` — `tests/Unit/Payment/StripeWebhookParserTest.php` (secret `whsec_test_pharenos` passé au constructeur) | Payload `checkout.session.completed` signé avec le bon secret et `t = time()` → `StripeEventData` avec l'id d'événement, le type, l'id de session, le `payment_intent` et `payment_status` | CA17 |
| U14 | `StripeWebhookParser` — idem | (data provider) en-tête vide, signé avec un autre secret, corps modifié après signature, horodatage de plus de 300 s, en-tête mal formé (`v1` absent) → `InvalidWebhookSignature` | CA19 |

## Tests fonctionnels (tests/Functional)

### Accès — `tests/Functional/Controller/PickupRequest/PickupRequestAccessTest.php`

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F1 | GET `/requests/new`, `/requests/{id}/items`, `/requests/{id}/location`, `/requests/{id}/summary`, `/requests/{id}/payment/return`, `/requests/{id}/payment/cancel` ; POST `/requests/new`, `/requests/{id}/checkout` | Anonyme (data provider) → redirection vers `/login`. Aucun brouillon, aucun paiement, aucune session dans la passerelle | CA1 |
| F2 | GET des URL de F1 (hors `/requests/new`) sur le brouillon complet du particulier A | Particulier B, collecteur, admin (data provider rôle × URL) → 403. Le contenu du brouillon (voie, téléphone) n'apparaît dans aucune réponse | CA28 |
| F3 | POST `/requests/{id}/items`, `/requests/{id}/location` (données valides), `/requests/{id}/checkout` (case cochée, jeton CSRF valide pour la session de B) sur le brouillon de A | Particulier B → 403. Après `clear()`, les appareils, l'adresse et les créneaux de A sont inchangés ; aucun paiement, aucune session créée | CA28 |
| F4 | Demande de A en `published` (factory, paiement `paid`) | A : GET `/items`, `/location`, `/summary`, `/payment/cancel` → 403 ; POST `/checkout` → 403, aucune session créée, aucune expiration. GET `/payment/return` → 200 | CA30 |
| F5 | GET `/requests/999999/items`, `/summary`, `/payment/return` ; POST `/requests/999999/checkout` | Particulier connecté → 404 | CA28 |
| F6 | GET puis POST `/requests/new` | Particulier non vérifié : le GET (200) affiche le message de vérification et un formulaire POST vers `/verify/email/resend` ; un POST d'une étape 1 valide n'enregistre aucun brouillon (0 `pickup_request`) et ne mène pas à `/location` | CA2 |
| F7 | GET `/` (en-tête) | Le lien « Nouvelle demande » vers `/requests/new` est présent pour un particulier connecté (vérifié ou non) et absent pour un anonyme | CA3 |

### Étape 1 — `tests/Functional/Controller/PickupRequest/PickupRequestItemsTest.php` (`mockTime`)

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F8 | GET `/requests/new` | Particulier vérifié sans brouillon : une seule ligne d'appareil, quantité préremplie à 1. Le choix de catégorie liste les catégories actives triées par nom (« Écran », « Ordinateur portable ») ; une catégorie inactive n'y figure pas | CA4 |
| F9 | POST `/requests/new` | Deux appareils complets (Ordinateur portable × 2 « fonctionnel », Écran × 1 « hors service ») → 303 vers `/requests/{id}/location`. En base : une demande `draft` du particulier, `created_at` = heure figée, `reference`, `published_at` et adresse nulles ; deux `pickup_item` aux valeurs saisies avec `unit_price_cents` null ; aucune ligne `status_history`, aucun `payment` | CA5 |
| F10 | POST `/requests/new` (data provider) | 0 appareil ; 11 appareils ; catégorie absente ; catégorie inactive ; id de catégorie inconnu ; désignation vide ; désignation de 151 caractères ; quantité 0, -1, 21, « 1.5 » ; état absent → 422, erreur rattachée au champ en cause (ou à la collection pour le nombre de lignes), aucun `pickup_request` | CA6 |
| F11 | POST `/requests/new` (data provider) | Bornes : 10 appareils ; désignation de 150 caractères ; quantité 20 → 303 et brouillon créé | CA6 |
| F12 | POST `/requests/{id}/items` | Brouillon localisé (coordonnées A, 2 appareils) : remplacer par 1 appareil « Écran × 3 » → 303 vers `/requests/{id}/location` (Q5) ; après `clear()`, un seul appareil aux nouvelles valeurs, adresse et créneaux inchangés. Puis une soumission invalide (quantité 21) → 422 et l'appareil reste « Écran × 3 » | CA7 |
| F13 | POST `/requests/new`, `/requests/{id}/items` | Jeton `_token` invalide → 422 ; aucun brouillon créé, appareils inchangés | CA33 |

### Étape 2 — `tests/Functional/Controller/PickupRequest/PickupRequestLocationTest.php` (`mockTime`)

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F14 | POST `/requests/{id}/location` | Brouillon localisé avec 3 créneaux (factory) ; une étape 2 valide avec 1 seul créneau → 303 ; après `clear()`, le brouillon a exactement 1 créneau (les anciens sont remplacés, pas ajoutés) | CA8 |
| F15 | POST `/requests/{id}/location` | Brouillon issu de l'étape 1 : voie « 10 rue de la Paix », « 75002 », « Paris », accès « Code 1234, 3e étage », téléphone « 0612345678 », commentaire, deux créneaux le 2027-01-10 → 303 vers `/requests/{id}/summary`. En base : adresse saisie, latitude/longitude = 48.8698 / 2.3317, accès, téléphone, commentaire, 2 `availability_slot` aux dates exactes, `is_selected` faux ; statut toujours `draft` | CA8 |
| F16 | POST `/requests/{id}/location` | Brouillon localisé (A, Lyon, 2 créneaux) ; voie « 1 rue introuvable » → 422, message traduit « adresse non reconnue » rattaché à la voie. Après `clear()` : voie, commune, coordonnées A, accès, téléphone, commentaire et créneaux inchangés. Même cas sur un brouillon sans adresse : l'adresse reste nulle, aucun créneau | CA9 |
| F17 | POST `/requests/{id}/location` | Voie « 1 rue indisponible » → 422, message « réessayez plus tard » ; brouillon inchangé comme en F16 | CA9 |
| F18 | POST `/requests/{id}/location` (data provider) | Code postal « 7500 », « ABCDE » ; voie vide ; commune vide ; accès de 256 caractères ; commentaire de 1 001 caractères ; téléphone « 12345 » → 422 avec l'erreur sur le champ, brouillon inchangé. Bornes valides (provider séparé) : accès de 255, commentaire de 1 000, téléphone vide → 303 | CA10 |
| F19 | POST `/requests/{id}/location` (data provider) | 0 créneau ; 6 créneaux ; créneau le 2027-01-03 ; créneau le 2027-02-05 ; fin avant début ; deux créneaux identiques → 422, message sur les créneaux, brouillon inchangé. 5 créneaux distincts valides → 303 | CA11 |
| F20 | POST `/requests/{id}/location` | Brouillon localisé en A (Lyon) ; nouvelle étape 2 valide à « 10 rue de la Paix, 75002 Paris » → 303 ; après `clear()`, voie, code postal, commune remplacés et coordonnées = 48.8698 / 2.3317 | CA8 |
| F21 | POST `/requests/{id}/location` | Jeton `_token` invalide → 422 ; brouillon inchangé, aucun géocodage (coordonnées A conservées) | CA33 |

### Récapitulatif et brouillons — `tests/Functional/Controller/PickupRequest/PickupRequestSummaryTest.php` (`mockTime`)

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F22 | GET `/requests/{id}/summary` | Brouillon complet de référence : chaque ligne montre catégorie, désignation, quantité, état traduit, prix unitaire et sous-total (« 12,50 € » / « 25,00 € », « 30,00 € » / « 30,00 € ») ; total « 55,00 € » ; voie, code postal, commune, accès, téléphone, commentaire et les deux créneaux affichés ; liens vers `/requests/{id}/items` et `/requests/{id}/location` | CA12 |
| F23 | GET `/requests/{id}/summary` | La catégorie « Écran » a été désactivée après la saisie : un message invite à modifier l'appareil concerné (sa désignation est citée) | CA27 |
| F24 | GET `/requests/{id}/summary` | Brouillon sans étape 2 → redirection vers `/requests/{id}/location` (comportement proposé, voir Q4) | CA31 |
| F25 | GET `/requests/new` | Le particulier a un brouillon « étape 1 seule » (créé le 2027-01-02) et un brouillon complet à « Lyon » (créé le 2027-01-03), plus une demande publiée ; un autre particulier a un brouillon. La page liste exactement les deux brouillons, avec date de création, nombre d'appareils et « Lyon » pour le second seulement ; « Reprendre » pointe vers `/requests/{id1}/location` et `/requests/{id2}/summary`. Le formulaire d'une nouvelle demande est présent | CA25 |

### Lancement du paiement — `tests/Functional/Controller/PickupRequest/PickupRequestCheckoutTest.php` (`mockTime`)

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F26 | POST `/requests/{id}/checkout` | Case non cochée → 422, récapitulatif rendu avec l'erreur sur la case. Aucun `payment`, aucune session dans la passerelle, `unit_price_cents` nuls | CA13 |
| F27 | POST `/requests/{id}/checkout` | Case cochée → 303, `Location` = `https://checkout.stripe.test/pay/cs_test_…`. En base : `unit_price_cents` 1 250 et 3 000 ; un `payment` `pending`, montant 5 500, commission 1 100, part 4 400, devise `EUR`, `checkout_session_id` = id de l'URL, `payment_intent_id` et `paid_at` nuls. La demande reste `draft`, sans référence ni historique ; aucun email en file. La passerelle a reçu une session : une ligne par appareil (désignation, montant unitaire, quantité), `client_reference_id` = id de la demande, `metadata.payment_id`, `customer_email` = email du particulier, URL de retour finissant par `/requests/{id}/payment/return` et d'abandon par `/requests/{id}/payment/cancel` | CA14 |
| F28 | POST `/requests/{id}/checkout` deux fois | Après un premier lancement, le prix de « Ordinateur portable » passe à 1 500 ; second lancement → 303 vers une nouvelle session. La passerelle a expiré la première session. Il n'existe qu'un `payment` pour la demande, `pending`, avec la nouvelle session, montant 6 000, commission 1 200, part 4 800 ; prix figés 1 500 et 3 000 | CA26 |
| F29 | POST `/requests/{id}/checkout` | Brouillon sans étape 2 → refusé (Q3) avec un message ; aucun `payment`, aucune session | CA31 |
| F30 | POST `/requests/{id}/checkout` | Catégorie « Écran » désactivée → refusé (Q3) avec le message invitant à modifier l'appareil ; aucun `payment`, aucune session, prix non figés. Même cas avec un paiement `pending` existant : sa session n'est pas remplacée | CA27 |
| F31 | POST `/requests/{id}/checkout` (data provider) | 5 demandes ouvertes (5 `published` ; puis 2 `published` + 1 `accepted` + 1 `collected` + 1 `deposited`) → refusé (Q3) avec le message sur le plafond, aucune session. 4 ouvertes + 3 brouillons + 1 `closed` + 1 `cancelled` + 1 `expired` → 303 vers la passerelle. À 5 ouvertes, POST `/requests/new` valide → 303, brouillon créé | CA29 |
| F32 | POST `/requests/{id}/checkout` | Case cochée, jeton CSRF invalide → refusé (422), aucun `payment`, aucune session | CA33 |
| F33 | POST `/requests/{id}/checkout` × 11 | Même utilisateur, dans l'heure : les 10 premiers → 303, le 11e → 429 ; la passerelle a créé 10 sessions | CA34 |

### Retour et abandon — `tests/Functional/Controller/PickupRequest/PaymentReturnTest.php` (`mockTime`)

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F34 | GET `/requests/{id}/payment/return?session_id=<session courante>` | Avant tout webhook : 200, « paiement en cours de confirmation » ; demande `draft`, paiement `pending`, aucun historique, aucun email. Après un webhook valide (helper signé) : la même URL affiche l'état publié et la référence | CA16 |
| F35 | GET `/requests/{id}/payment/cancel` | Après un lancement : 303 vers `/requests/{id}/summary`, message « paiement non finalisé » après redirection ; demande `draft`, paiement `pending` inchangé, aucune expiration demandée à la passerelle | CA24 |
| F36 | GET `/payment/cancel` puis POST `/requests/{id}/checkout` | Reprise après abandon : le nouveau lancement → 303 vers une nouvelle session ; l'ancienne est expirée ; un seul `payment` | CA24, CA26 |

### Webhook Stripe — `tests/Functional/Controller/StripeWebhookControllerTest.php` (`mockTime`, `createClientWithFreshIp()`, anonyme, sans CSRF)

Préparation commune : brouillon complet de référence, paiement lancé par POST `/requests/{id}/checkout`
(ou `CheckoutStarter` depuis le conteneur), id de session lu dans la passerelle.

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F37 | POST `/webhook/stripe` | `checkout.session.completed`, `payment_status=paid`, session courante, `payment_intent=pi_test_1`, signé → 200. Paiement `paid`, `paid_at` = heure figée, `payment_intent_id` = `pi_test_1`. Demande `published`, `reference` conforme à `^PH-[0-9A-HJKMNP-TV-Z]{8}$`, `published_at` = heure figée. Une ligne `status_history` : de `draft` à `published`, `actor` null, date = heure figée. Une ligne `stripe_event` (id, type). Un email en file, au particulier, depuis `MAIL_SENDER`, contenant la référence, la désignation de chaque appareil, « 55,00 € » et la date | CA17, CA32 |
| F38 | POST `/webhook/stripe` × 2 | Même événement (même id) deux fois → 200 et 200. Une seule ligne `status_history`, un seul `stripe_event`, un seul email au total (0 en file sur la seconde requête), `reference` et `published_at` identiques | CA18 |
| F39 | POST `/webhook/stripe` (data provider) | Sans `Stripe-Signature` ; signé avec `whsec_autre` ; corps modifié après signature ; `t` vieux de 10 minutes ; en-tête mal formé → 400. Demande `draft`, paiement `pending`, aucun historique, aucun `stripe_event`, aucun email | CA19 |
| F40 | POST `/webhook/stripe` | Deux lancements (session 1 expirée, session 2 courante) ; événement payé pour la session 1 → 200, demande `draft`, paiement `pending` sur la session 2, aucun historique, aucun email (le warning n'est pas vérifié, Q6) | CA20 |
| F41 | POST `/webhook/stripe` (data provider) | Session inconnue `cs_test_inconnue` → 200, rien ne change (warning non vérifié, Q6). Demande déjà publiée par un premier événement, puis un **autre** id d'événement pour la même session → 200, pas de second historique ni email, référence inchangée | CA20 |
| F42 | POST `/webhook/stripe` (data provider) | `checkout.session.completed` avec `payment_status=unpaid` ; type `checkout.session.expired` → 200, l'événement est enregistré dans `stripe_event`, demande `draft`, paiement `pending`, aucun email | CA20 |
| F43 | POST `/webhook/stripe` | Paiement lancé à 4 demandes ouvertes ; une 5e demande `published` est ajoutée par factory ; webhook valide → la demande est publiée (6 ouvertes), historique écrit | CA21 |
| F44 | POST `/webhook/stripe` | Après le lancement, « Ordinateur portable » passe à 1 500 ; webhook valide → montant 5 500, commission 1 100, part 4 400, prix figés 1 250 / 3 000 inchangés ; le reçu affiche « 55,00 € » | CA22 |
| F45 | POST `/webhook/stripe` × 121 | Même IP, payloads non signés : les 120 premiers → 400, le 121e → 429 (Q8) | CA34 |

### Messenger, Workflow et repository — KernelTestCase (`mockTime`)

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F46 | Handler de `ProcessStripeEvent` — `tests/Functional/MessageHandler/ProcessStripeEventHandlerTest.php` | Le même message (session courante, payé) traité deux fois via le bus (rejeu) → paiement `paid` une fois, `paid_at` inchangé au second passage, une ligne `status_history`, un email en file | CA23, CA18 |
| F47 | Workflow `pickup_request` — `tests/Functional/Workflow/PickupRequestWorkflowTest.php` | Définition : `state_machine`, marquage initial `draft`, 8 places ; transitions (data provider) `publish` draft→published, `accept` published→accepted, `withdraw` accepted→published, `confirm_handover` accepted→collected, `declare_deposit` collected→deposited, `close` deposited→closed, `cancel` published/accepted→cancelled, `expire` published→expired. Une `PickupRequest` neuve est en `draft` | CA32 |
| F48 | Garde de `publish` — idem | Brouillon sans paiement, avec paiement `pending` → `can('publish')` faux et `apply` lève `NotEnabledTransitionException` sans ligne d'historique ; paiement `paid` → vrai. Demande `published` avec paiement `paid` → faux | CA32, CA17 |
| F49 | `StatusHistoryListener` et écouteur de publication — idem | `apply(publish)` sans jeton → une ligne (draft, published, actor null, date figée) ; avec un jeton utilisateur dans le `TokenStorage` → `actor` = cet utilisateur. Deux publications donnent deux références distinctes au format `PH-`, `published_at` = heure figée, un email en file par publication | CA32, CA17 |
| F50 | `PickupRequestRepository::countOpenByRequester()` — `tests/Functional/Repository/PickupRequestRepositoryTest.php` | Un particulier avec une demande dans chacun des 8 statuts, un autre particulier avec 2 demandes `published` → 4 | CA29 |
| F51 | `AppStory::load()` — `tests/Functional/Story/AppStoryTest.php` (ajout) | Au moins un brouillon (sans référence ni prix figés) et deux demandes `published` dont le paiement est `paid`, avec référence, `published_at` et `unit_price_cents` posés, montants du paiement cohérents avec `PriceCalculator` | CA36 |
| F52 | POST `/requests/{id}/items` puis `/requests/{id}/location` (data provider sur l'étape) — ajout | Brouillon complet avec paiement `pending` sur `cs_test_current` ; enregistrement valide de l'étape → `cs_test_current` dans `expiredSessionIds()`, `checkout_session_id` du paiement vidé ; webhook payé pour `cs_test_current` → 200, demande toujours `draft`, aucun historique ni email ; un nouveau POST `/checkout` crée une nouvelle session | CA37 |

### Tentative remplacée avant traitement — KernelTestCase (`mockTime`) — ajout

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F53 | `App\Payment\PaymentConfirmer::confirmCheckoutSession()` — `tests/Functional/Payment/PaymentConfirmerTest.php` | **Remplacement entre la recherche et le verrou** (branche de re-vérification après `refresh(…, PESSIMISTIC_WRITE)`). Préparation : brouillon complet de référence, `PaymentFactory` `pending` sur `cs_test_current` (5 500 / 1 100 / 4 400), `clear()`. Le confirmer est construit à la main : `new PaymentConfirmer($payments, $workflow, $entityManager, $clock, $logger)` avec `$workflow` = service `state_machine.pickup_request`, `$entityManager` et `$clock` du conteneur, `$logger` = `Symfony\Component\ErrorHandler\BufferingLogger`, et `$payments` = sous-classe de test de `PaymentRepository` (non `final`, construite avec le `ManagerRegistry` du conteneur) dont `findOneByCheckoutSessionId()` appelle `parent::` puis, **avant de rendre le paiement trouvé**, exécute via la connexion DBAL `UPDATE payment SET checkout_session_id = 'cs_test_replaced' WHERE id = :id` (un enregistrement d'étape ou un relancement commité entre la réception et le verrou). Action : `confirmCheckoutSession('cs_test_current', 'pi_test_1')`. Attendu : la sous-classe a bien été appelée et a rendu un paiement non nul (preuve que la branche testée est la re-vérification, pas « session inconnue ») ; aucune exception ; après `clear()` : demande `draft`, `reference` et `published_at` nuls ; paiement `pending`, `checkout_session_id` = `cs_test_replaced`, `paid_at` et `payment_intent_id` nuls ; 0 ligne `status_history` ; `assertQueuedEmailCount(0)` ; le `BufferingLogger` contient une entrée de niveau `error` dont le contexte porte `session` = `cs_test_current` | CA38 |
| F54 | Bus Messenger, `ProcessStripeEvent` — `tests/Functional/MessageHandler/ProcessStripeEventHandlerTest.php` (ajout) | **Événement reçu quand S1 était courante, traité après remplacement** (data provider sur la cause). Préparation : brouillon complet de référence ; `CheckoutStarter::start()` depuis le conteneur → S1 (lue dans `createdRequests()` / le paiement). Remplacement : (i) `PickupRequestDraftEditor::updateItems()` avec un `ItemsData` valide (Écran × 3) → session courante nulle ; (ii) second `CheckoutStarter::start()` → S2. Action : `dispatch(new ProcessStripeEvent('evt_test_late', 'checkout.session.completed', S1, 'pi_test_1', 'paid'))` sur `MessageBusInterface`. Attendu après `clear()` : demande `draft` sans référence ; paiement `pending`, `paid_at` et `payment_intent_id` nuls, `checkout_session_id` = null (i) / S2 (ii) ; 0 `status_history` ; 0 email en file. Cas (ii) seulement : un second message payé pour S2 (`evt_test_current`) publie ensuite la demande (1 historique, 1 email) — seule la tentative remplacée est ignorée | CA38, CA37 |

### Passerelle indisponible à l'expiration — `tests/Functional/Controller/PickupRequest/PaymentGatewayFailureTest.php` (`mockTime`) — ajout

Préparation commune : brouillon complet de référence localisé en A (Lyon, 2 créneaux, accès,
téléphone, commentaire), `unit_price_cents` figés à 1 250 / 3 000, `PaymentFactory` `pending` sur
`cs_test_current` (5 500 / 1 100 / 4 400). Après `loginUser()`, `static::getContainer()->get(InMemoryPaymentGateway::class)->failExpiries()`
juste avant la requête en panne (voir Conventions : `disableReboot()` si une requête la précède,
par exemple un GET pour lire le jeton CSRF).

| ID | Composant / URL | Cas testé | Critère |
|---|---|---|---|
| F55 | POST `/requests/{id}/items` et POST `/requests/{id}/location` (data provider sur l'étape) | Soumission **valide** (étape 1 : un seul appareil « Écran × 3 » ; étape 2 : « 10 rue de la Paix, 75002 Paris », un créneau le 2027-01-10) avec `failExpiries()` → **422**, formulaire de l'étape réaffiché avec l'erreur de formulaire « Le service de paiement est momentanément indisponible : votre modification n'a pas été enregistrée. Réessayez plus tard. » (clé `pickup_request.payment_gateway_unavailable`, domaine `validators`). Après `clear()` : statut `draft` ; 2 appareils aux valeurs d'origine (Ordinateur portable × 2, Écran × 1, prix figés 1 250 / 3 000) ; voie, commune, coordonnées A, accès, téléphone, commentaire et 2 créneaux d'origine ; paiement `pending` avec `checkout_session_id` = `cs_test_current` et montants 5 500 / 1 100 / 4 400 ; `expiredSessionIds()` vide ; `createdRequests()` vide. Puis `failExpiries(false)` et la même soumission → 303, `cs_test_current` dans `expiredSessionIds()`, `checkout_session_id` nul (la reprise fonctionne) | CA39 |
| F56 | POST `/requests/{id}/checkout` | « Ordinateur portable » passe à 1 500 après le premier lancement (prix figés et montants posés par factory) ; case cochée, jeton CSRF valide, `failExpiries()` → **503**, récapitulatif réaffiché avec « Le paiement est momentanément indisponible. Réessayez dans quelques instants. » (clé `checkout.refused.gateway_unavailable`). Après `clear()` : demande `draft` ; prix figés toujours 1 250 / 3 000 et montants 5 500 / 1 100 / 4 400 (le gel aux nouveaux prix est annulé avec la transaction) ; un seul `payment`, `pending`, `checkout_session_id` = `cs_test_current` ; `expiredSessionIds()` et `createdRequests()` vides ; aucun historique, aucun email | CA39 |

## Tests E2E (tests/e2e, Playwright)

Fichier : `tests/e2e/publish-request.spec.js`, projets `mobile` (Pixel 7) et `desktop`. Email unique
`e2e.requester.${testInfo.project.name}.${Date.now()}@example.com` (la base E2E n'est pas remise à
zéro). Pas de `MockClock` : la date des créneaux est calculée dans le test (aujourd'hui + 7 jours).

**Préparation proposée** (sans factory ni code de production supplémentaire, voir Q7) :
- `tests/e2e/global-setup.js` (existant) ajoute, après les migrations, une catégorie active connue :
  `dbal:run-sql "INSERT IGNORE INTO device_category (name, description, price_cents, is_bulky, is_active) VALUES ('E2E Ordinateur portable', NULL, 1250, 0, 1)" --env=test` (avec `TEST_TOKEN=e2e`, même helper `console_`).
- `tests/e2e/support/console.js` factorise `console_()` (partagé par le setup et la spec) ;
  `tests/e2e/support/stripe-webhook.js` construit le payload `checkout.session.completed`
  (`id: evt_e2e_<Date.now()>`, `data.object: {id: <session>, object: 'checkout.session',
  payment_status: 'paid', payment_intent: 'pi_e2e_<Date.now()>'}`) et la signature
  `t=<secondes>,v1=<HMAC-SHA256 hex de "<t>.<corps>" avec 'whsec_test_pharenos'>` via `node:crypto`.
- Le particulier s'inscrit par l'interface (comme `auth.spec.js`), puis le test le marque vérifié par
  `dbal:run-sql "UPDATE user SET is_verified = 1 WHERE email = '<email généré>'"` ; l'utilisateur est
  rafraîchi depuis la base à la requête suivante.

| ID | Parcours | Étapes | Résultat attendu | Critère |
|---|---|---|---|---|
| E1 | Un particulier vérifié publie une demande payée | 1. S'inscrire via `/register`, puis le marquer vérifié (console). 2. Cliquer « Nouvelle demande » dans l'en-tête. 3. Étape 1 : choisir « E2E Ordinateur portable », désignation, quantité 2, état « Fonctionnel » ; cliquer « Ajouter un appareil » (Stimulus `form-collection`) et remplir une seconde ligne (même catégorie, quantité 1, « Hors service ») ; valider. 4. Étape 2 : voie « 10 rue de la Paix », « 75002 », « Paris », accès, téléphone « 0612345678 », commentaire ; ajouter un second créneau ; deux créneaux à J+7 ; valider. 5. Récapitulatif : noter l'id de la demande dans l'URL ; cliquer « Payer » sans cocher la case, puis cocher « j'ai effacé mes données personnelles » et payer. 6. `page.route('https://checkout.stripe.test/**')` répond une page factice ; lire l'id de session dans `page.url()`. 7. Ouvrir `/requests/{id}/payment/return`. 8. Poster le webhook signé sur `/webhook/stripe` (`request.post`, corps brut, `Content-Type: application/json`). 9. Recharger la page de retour | Étape 3 → l'étape 2 s'affiche. Étape 4 → le récapitulatif montre les deux appareils, « 37,50 € » de total, l'adresse et les créneaux. Étape 5 : sans la case, une erreur sur la case et on reste sur le récapitulatif ; avec la case, la navigation part vers `checkout.stripe.test/pay/cs_test_…`. Étape 7 : « paiement en cours de confirmation ». Étape 8 : réponse 200. Étape 9 : la demande est publiée et sa référence (`PH-` + 8 caractères) s'affiche | CA35, CA3, CA4, CA5, CA8, CA12, CA13, CA14, CA16, CA17 |

## Hors périmètre

- Remboursement à l'annulation, transfert à la clôture, expiration à 30 jours, transitions autres
  que `publish` (seules leurs déclarations sont vérifiées en F47) : parties (b), (c) et parcours
  collecteur.
- « Mes demandes », détail d'une demande, modification d'une demande publiée, suppression d'un
  brouillon, photos des appareils, autocomplétion et carnet d'adresses (spec « Hors périmètre »).
- Appel réel à Stripe (`StripePaymentGateway` n'est pas testé contre l'API ; `InMemoryPaymentGateway`,
  outillage de test, n'a pas de test propre, y compris son commutateur `failExpiries()`) et à la Base
  Adresse Nationale.
- Concurrence réelle entre deux connexions (deux processus qui se disputent le verrou
  `PESSIMISTIC_WRITE`) : non reproductible de façon déterministe sous le rollback DAMA ; F53 simule
  l'écriture concurrente commitée entre la recherche et le verrou.
- Routage `async` de `ProcessStripeEvent` en production et reprise par le worker (`sync://` en test,
  ADR 0008) : le rejeu sans double effet est couvert au niveau du handler (F46).
- Accessibilité automatisée, présence des champs et libellés, simple 200 sur une page, attribut
  `data-turbo="false"` du formulaire de paiement (exercé par E1).
- Parcours E2E « accepter, collecter, déposer » : non touché.

## Questions ouvertes

Non bloquantes : chaque point a un comportement proposé, déjà reflété dans les tests cités. À
confirmer avant le test-writer.

- **Q1 (FR-4, U5, F19)** : la borne des 30 jours porte-t-elle sur l'instant (`start_at ≤ maintenant
  + 30 jours`, inclus) ou sur la date (`date ≤ aujourd'hui + 30`, quelle que soit l'heure) ? Proposé :
  l'instant, borne incluse. Et le fuseau de saisie/stockage des créneaux : celui de l'application
  (Europe/Paris) ?
- **Q2 (FR-3, F18)** : formats de téléphone acceptés (« 0612345678 », « 06 12 34 56 78 »,
  « +33 6 12 34 56 78 », fixes 01–05, 09) ? Les tests n'utilisent que « 0612345678 » (valide) et
  « 12345 » (invalide) tant que la regex n'est pas fixée.
- **Q3 (F29, F30, F31)** : forme du refus métier au lancement du paiement (brouillon incomplet,
  catégorie inactive, plafond). Proposé : 422 avec le récapitulatif rendu et le message en erreur de
  formulaire (même convention que la case non cochée), plutôt que 303 + message flash.
- **Q4 (F24)** : GET `/summary` sur un brouillon sans étape 2 : redirection vers `/location`
  (proposé) ou récapitulatif partiel sans bouton de paiement ?
- **Q5 (F12)** : après modification de l'étape 1 d'un brouillon déjà localisé, la redirection va-t-elle
  vers `/location` (proposé, étape suivante) ou vers `/summary` ?
- **Q6 (F40, F41)** : vérifier la journalisation exige un logger de test (ex. `TestHandler` Monolog
  déclaré en `when@test`). L'ajouter, ou limiter ces tests à l'absence d'effet ?
- **Q7 (E1)** : la vérification de l'email et la catégorie E2E passent par `dbal:run-sql` (SQL brut,
  couplé aux noms de colonnes `is_verified`, `device_category.*`). Alternative : une commande console
  dédiée (code de production). Proposé : `dbal:run-sql`, comme le reste du `global-setup`.
- **Q8 (F45)** : le limiteur `stripe_webhook` est-il consommé avant la vérification de signature
  (proposé, sinon un attaquant pourrait saturer la vérification) ? F45 suppose que oui.

### Ajout (2026-12-14, utilisateur)
- **CA37 / F52** : FR-19 ajouté à la spec ; une étape enregistrée invalide le paiement en attente.
- **CA38 / F53, F54** (après la revue, round 2) : une confirmation pour une session remplacée entre la
  réception et le traitement (y compris entre la recherche du paiement et le verrou de la demande)
  ne publie rien. F53 vérifie la journalisation avec un `BufferingLogger` injecté à la main dans le
  confirmer, sans `TestHandler` Monolog ni configuration de test (compatible avec la réponse à Q6).
- **CA39 / F55, F56** (après la revue, round 2) : passerelle indisponible à l'expiration de la session
  précédente → étapes 1 et 2 refusées en 422, relancement du paiement refusé en 503, brouillon et
  `checkout_session_id` inchangés. Commutateur de test partagé avec le coder :
  `InMemoryPaymentGateway::failExpiries(bool $fail = true)`.

### Réponses (2026-12-13, utilisateur)
Toutes les propositions sont retenues :
- **Q1** : heure de Paris (Europe/Paris) ; un créneau est valide si son début est dans le futur et au
  plus à maintenant + 30 jours, borne incluse.
- **Q2** : téléphone `0X` ou `+33X` suivi de 8 chiffres, espaces, points ou tirets facultatifs.
- **Q3** : refus métier au lancement du paiement → 422, récapitulatif réaffiché avec le message.
- **Q4** : `/summary` sur un brouillon incomplet → redirection vers `/location`.
- **Q5** : l'enregistrement de l'étape 1 redirige vers `/location`.
- **Q6** : pas de `TestHandler` Monolog ; F40 et F41 vérifient seulement que rien ne change.
- **Q7** : données E2E par `dbal:run-sql` (base E2E uniquement), sans commande dédiée.
- **Q8** : le limiteur du webhook s'applique avant la vérification de la signature.
