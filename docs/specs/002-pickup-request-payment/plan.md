# Plan — 002 Nouvelle demande de ramassage et paiement

## Summary
Un particulier vérifié compose une demande en trois étapes (appareils, lieu et créneaux,
récapitulatif) enregistrée en **brouillon** dès l'étape 1, puis paie sur **Stripe Checkout**. Le
webhook `checkout.session.completed`, signé et enregistré une seule fois (`stripe_event`), est passé
à Messenger ; son handler marque le `payment` payé et applique la transition `publish` de la
**state machine `pickup_request`** (Symfony Workflow). Un écouteur unique écrit `status_history` à
chaque transition ; la publication attribue la référence et la date, et envoie le reçu. Les appels
Stripe passent par `PaymentGatewayInterface` (faux en mémoire en test). Ce lot pose le socle du cycle
de vie (entités, enums, workflow complet déclaré, voter) que les parties (b), (c) et le parcours
collecteur réutiliseront.

## 🔒 Gate — V1 scope
| Élément | CDC §8 | Verdict |
|---|---|---|
| Nouvelle demande (3 étapes), paiement, publication | « Nouvelle demande, paiement… » | ✅ V1 |
| Workflow + `status_history`, voter | Socle du cycle de vie (§5, §7) | ✅ V1 |
| Reçu par email | « emails de changement de statut » + §7.II.A | ✅ V1 |
| Photos des appareils | V1, **fonctionnalité dédiée « envoi de fichiers »** (décision du 13/12) | ⏭ hors de ce lot |
| Autocomplétion d'adresse | V1 (§7.II.A) ; remplacée ici par la vérification BAN, ajout ultérieur | ⏭ hors de ce lot |
| Carnet d'adresses | Reporté après la mise en production | ❌ non construit |

## 🔒 Gate — Conformance
| Règle | Application |
|---|---|
| Voter (CLAUDE.md #2, security.md) | `PickupRequestVoter` : `EDIT_DRAFT`, `PAY` (propriétaire **et** statut `draft`), `VIEW` (propriétaire ; collecteur/admin ajoutés plus tard). `CREATE` sur l'utilisateur (email vérifié). `access_control` `^/requests` → `ROLE_USER`. |
| Pas de logique ni de Doctrine dans les contrôleurs (#3, #4) | Contrôleurs : formulaire → service → redirection. Services `PickupRequestDraftEditor`, `CheckoutStarter`, `PaymentConfirmer` ; requêtes dans `PickupRequestRepository`, `PaymentRepository`, `StripeEventRepository`. |
| Typage, enums, centimes (#5) | Enums `PickupStatus`, `ItemCondition`, `PaymentStatus` ; montants `int` en centimes ; `PriceCalculator` pur. |
| Validation (#9) | DTO de formulaire + `#[Assert\*]` ; contrainte métier `AvailabilitySlots` dans `src/Validator` (horloge injectée) ; case `IsTrue` ; CSRF sur chaque POST ; checkout en POST. |
| Workflow (#11, workflow-messenger.md) | `config/packages/workflow.yaml` : state machine `pickup_request`, marquage `status` (enum), les 8 places et 8 transitions déclarées ; seul `publish` est appliqué dans ce lot. `status` sans setter public utilisé par l'application. `StatusHistoryListener` sur `workflow.pickup_request.completed` (acteur = utilisateur connecté ou `null`). |
| Stripe (#12, payments-stripe.md, ADR 0004) | Checkout hébergé ; état du paiement changé **uniquement** par le handler du webhook ; signature vérifiée (`Stripe\Webhook`) ; id d'événement enregistré (clé primaire, doublon → 200 sans effet) ; message Messenger `ProcessStripeEvent` ; montants figés dans `payment` au lancement ; retour navigateur en lecture seule. Pas de transfert ni de remboursement dans ce lot. |
| Base (#13, database.md) | Une migration ; DBML mis à jour dans le même commit ; index `status`, `created_at`, `(latitude, longitude)`, FK. Listes sans N+1 (brouillons : jointure des appareils). |
| Turbo vs Stimulus | Turbo Drive pour les étapes ; Stimulus `form-collection` pour ajouter/retirer des lignes (appareils, créneaux) à partir du prototype. Le formulaire de checkout a `data-turbo="false"` (redirection vers un autre domaine, voir Complexity). |
| shadcn | Réutilise Card, Field, Input, NativeSelect, Textarea, Checkbox, Button, Alert, Table, Badge. Pas de nouveau composant. |
| Identifiants anglais | Routes `/requests/...`, `app_pickup_request_*` ; libellés FR dans `translations/messages.fr.yaml`. |
| Rate limiting (security.md) | Limiteur `stripe_webhook` (sliding window, 120/min par IP) sur `POST /webhook/stripe` ; limiteur `pickup_checkout` (10/h par utilisateur) sur le lancement du paiement. |
| Tests requis (testing.md) | Paiement confirmé → publiée ; paiement abandonné → brouillon reprenable ; webhook à signature fausse → 400 ; même événement deux fois → un seul effet ; garde de `publish` + ligne `status_history` ; prix et plafond de 5 en unitaire ; anonyme → login, autre utilisateur → 403 ; E2E « publier une demande ». Remboursement/transfert : parties (c) et collecteur. |

## ADR
- **[0008 — Cycle de vie des demandes : Workflow, historique et webhooks Stripe via Messenger](../../adr/0008-cycle-de-vie-et-webhooks.md)**
  (nouveau) : state machine, écouteur d'historique unique, table `stripe_event`, traitement
  asynchrone, routage synchrone en test.
- ADR 0004 (Stripe Connect) et 0006 (BAN) s'appliquent sans changement.

## Reuse check
| Besoin | Réutilise | Nouveau |
|---|---|---|
| Catégories, prix | `DeviceCategory`, `DeviceCategoryRepository` (catégories actives), `MoneyExtension` (affichage €) | — |
| Géocodage de l'adresse | `App\Geo\Geocoder` (`BanGeocoder` / `InMemoryGeocoder`), `GeoPoint`, exceptions `AddressNotFound` / `GeocodingUnavailable` | — (même gestion d'erreurs de formulaire que `CollectionPointEditor`) |
| Email vérifié | `User::isVerified()`, route `app_verify_email_resend` | — |
| Emails | Mailer + `TemplatedEmail`, `MAIL_SENDER`, transport `async` | Gabarits `emails/pickup_request_published.{html,txt}.twig` |
| Horloge | `Psr\Clock\ClockInterface` | — |
| Lignes dynamiques | — | Stimulus `form_collection_controller.js` (aucun existant) |

**Nouveaux paquets** (vérifiés sur Packagist le 13/12/2026) :
- `symfony/workflow` `8.1.*` — machine à états imposée par le CDC §9 et workflow-messenger.md.
- `stripe/stripe-php` (dernière **stable**, pas de bêta) — SDK officiel, imposé par ADR 0004 ;
  `Stripe\Webhook::constructEvent` vérifie la signature hors ligne.

## Design

### Données (une migration)
- `pickup_request` (selon DBML) : `requester_id` FK `user`, `status` enum (défaut `draft`),
  adresse copiée (`street`, `postal_code`, `city`, `latitude`, `longitude`) **nullables tant que
  brouillon**, `access_info`, `contact_phone`, `comment`, `reference` **nullable** unique (attribuée à
  la publication), **`published_at`** (nouvelle colonne : point de départ de l'expiration à 30 j),
  `created_at` ; colonnes du DBML des étapes suivantes (`collector_id`, `address_id`,
  `collection_point_id`, `handover_code`, `deposit_proof_file`, `accepted_at`…`cancel_reason`) créées
  maintenant, nullables, sans code. Index `status`, `created_at`, `(latitude, longitude)`.
- `pickup_item` : `pickup_request_id` (cascade), `device_category_id`, `label`, `quantity` smallint,
  `condition` enum, `unit_price_cents` **nullable tant que brouillon** (figé au lancement du
  paiement), `photo_file` nullable (inutilisé ici).
- `availability_slot` : `pickup_request_id` (cascade), `start_at`, `end_at`, `is_selected`.
- `status_history` : `pickup_request_id`, `actor_id` nullable, `from_status` nullable, `to_status`,
  `created_at`.
- `payment` : selon DBML ; `pickup_request_id` unique ; `status` enum `pending|paid|transferred|refunded`.
- **`stripe_event`** (nouvelle) : `id` varchar(255) PK (id d'événement Stripe), `type`, `received_at`.
- Enums PHP : `PickupStatus`, `ItemCondition`, `PaymentStatus`.

### Configuration
- `config/packages/workflow.yaml` : `pickup_request` (`type: state_machine`, `marking_store`
  `method`/`property: status`, `supports: App\Entity\PickupRequest`, `initial_marking: draft`) ; places
  et transitions de `docs/workflow-demande.md`.
- `messenger.yaml` : `App\Message\ProcessStripeEvent: async` ; `when@test` : transport `sync://` et ce
  message routé dessus (voir Complexity).
- `services.yaml` : paramètre `app.platform_fee_percent: 20` ; `PaymentGatewayInterface` →
  `StripePaymentGateway` (`%env(STRIPE_SECRET_KEY)%`), alias `InMemoryPaymentGateway` en `when@test` ;
  `StripeWebhookParser` avec `%env(STRIPE_WEBHOOK_SECRET)%`.
- `.env` : `STRIPE_SECRET_KEY=`, `STRIPE_WEBHOOK_SECRET=` (vides) ; `.env.test` :
  `STRIPE_WEBHOOK_SECRET=whsec_test_pharenos` (valeur de test publique) ; `STRIPE_SECRET_KEY` factice.
- `security.yaml` : `access_control` `^/requests` → `ROLE_USER` ; `/webhook/stripe` public.
- `rate_limiter.yaml` : `stripe_webhook`, `pickup_checkout`.

### Services
- `App\Pricing\PriceCalculator` : `itemsTotal(items)`, `split(totalCents, feePercent)` →
  `{fee: floor(total × % / 100), collector: total − fee}`.
- `App\PickupRequest\PickupRequestDraftEditor` : `createFromItems(User, ItemsData)`,
  `updateItems(PickupRequest, ItemsData)`, `updateLocation(PickupRequest, LocationData)` (géocode via
  `Geocoder`, lève une exception traduite en erreur de champ ; rien n'est écrit si elle échoue),
  `currentStep(PickupRequest)` (items → location → summary, pour « Reprendre »). Enregistrer
  une étape d'un brouillon dont le paiement est `pending` expire la session auprès de la passerelle et
  vide `checkout_session_id` (FR-19, ajouté le 2026-12-14).
- `App\Payment\CheckoutStarter::start(PickupRequest, User): CheckoutSession` : vérifie brouillon
  complet, catégories actives, plafond (`PickupRequestRepository::countOpenByRequester` sur
  `published|accepted|collected|deposited` < 5) ; fige `unit_price_cents` ; crée ou met à jour le
  `payment` (`pending`, montants, devise `EUR`) ; expire la session précédente via la passerelle ;
  crée la session (`mode=payment`, une ligne par appareil, `client_reference_id`, `metadata.payment_id`,
  `customer_email`, URLs de retour et d'abandon) ; enregistre `checkout_session_id`. Exceptions
  métier dédiées (`OpenRequestLimitReached`, `InactiveCategoryInDraft`, `IncompleteDraft`).
- `App\Payment\PaymentGatewayInterface` : `createCheckoutSession(CheckoutRequest): CheckoutSession
  {id, url}`, `expireCheckoutSession(string id): void`. `StripePaymentGateway` (SDK, version d'API
  épinglée) ; `InMemoryPaymentGateway` (ids `cs_test_…` déterministes, URL
  `https://checkout.stripe.test/pay/{id}`, journal des appels pour les assertions).
- `App\Payment\StripeWebhookParser::parse(payload, signatureHeader): StripeEventData` (lève
  `InvalidWebhookSignature`).
- `App\Payment\PaymentConfirmer::confirmCheckoutSession(sessionId, paymentIntentId)` : paiement
  trouvé par `checkout_session_id` et `pending` → `paid`, `paid_at`, `payment_intent_id` ; applique
  `publish` si `can()` ; sinon journalise (warning) et ne fait rien (session invalidée, déjà payé,
  demande introuvable).
- Messenger : `App\Message\ProcessStripeEvent{eventId, type, sessionId, paymentIntentId,
  paymentStatus}` ; handler idempotent (ne traite que `checkout.session.completed` avec
  `payment_status=paid`).
- Écouteurs Workflow : `StatusHistoryListener` (`completed`, toutes transitions) ;
  `PublishListener` (`workflow.pickup_request.transition.publish` : référence `PH-` + 8 caractères
  base32 Crockford, unicité vérifiée, `published_at` depuis l'horloge ;
  `completed.publish` : reçu par email).
- Garde `publish` (`#[AsGuardListener]`) : paiement associé à l'état `paid`.

### Routes
| Méthode | URL | Accès | Rôle |
|---|---|---|---|
| GET, POST | `/requests/new` | `ROLE_USER` + `CREATE` (sinon page « vérifiez votre email ») | Brouillons à reprendre + étape 1 d'une nouvelle demande |
| GET, POST | `/requests/{id}/items` | `EDIT_DRAFT` | Étape 1 (modifier) |
| GET, POST | `/requests/{id}/location` | `EDIT_DRAFT` | Étape 2 |
| GET | `/requests/{id}/summary` | `EDIT_DRAFT` | Récapitulatif + formulaire de paiement |
| POST | `/requests/{id}/checkout` | `PAY` + CSRF + limiteur | Lance le paiement → 303 vers Checkout |
| GET | `/requests/{id}/payment/return` | `VIEW` | « Paiement en cours de confirmation » ou « publiée » |
| GET | `/requests/{id}/payment/cancel` | `EDIT_DRAFT` | Retour au récapitulatif + message |
| POST | `/webhook/stripe` | public, signature, limiteur | 400 si signature fausse ; 200 sinon |

### Formulaires (sur DTO)
- `PickupItemsType` (`ItemsData`) : collection 1–10 de `PickupItemType` (catégorie active triée par
  nom avec prix dans le libellé, désignation 1–150, quantité 1–20, état).
- `PickupLocationType` (`LocationData`) : voie, code postal `^\d{5}$`, commune, accès ≤ 255, téléphone
  (regex française, facultatif), commentaire ≤ 1 000, collection 1–5 `AvailabilitySlotType` (date,
  heure de début, heure de fin) ; contrainte de classe `AvailabilitySlots`.
- `CheckoutType` : case `dataWipeConfirmed` (`IsTrue`).

### Gabarits
`templates/pickup_request/{new,items,location,summary,payment_return,verify_email_required}.html.twig`,
partiel `_steps.html.twig` (étape courante), partiel `_draft_list.html.twig`. Lien « Nouvelle demande »
dans `_header.html.twig` pour un utilisateur connecté. Reçu `emails/pickup_request_published.*`.

### Jeu d'essai
Fabriques `PickupRequestFactory`, `PickupItemFactory`, `AvailabilitySlotFactory`, `PaymentFactory` ;
`AppStory` ajoute un brouillon et deux demandes publiées payées (le reste des statuts viendra avec
leurs transitions).

## Recipes
Pas de CRUD ni de listing générique : le parcours est spécifique. La liste des brouillons est simple
(≤ 5 attendus, non paginée).

## Implementation order
1. Paquets (`symfony/workflow`, `stripe/stripe-php`), enums, entités, repositories, migration, DBML.
2. `workflow.yaml`, `StatusHistoryListener`, garde et écouteurs de `publish`, référence.
3. `PriceCalculator`, contrainte `AvailabilitySlots`, `PickupRequestVoter`.
4. US-1 : DTO, formulaires, `PickupRequestDraftEditor`, contrôleur et gabarits des étapes 1, 2 et du
   récapitulatif, Stimulus `form-collection`, lien de menu.
5. US-2 : passerelle (interface, Stripe, faux), `CheckoutStarter`, route checkout, page de retour.
6. US-2 : webhook (parseur, `stripe_event`, message, handler, `PaymentConfirmer`), limiteurs, reçu.
7. US-3 / US-4 : abandon, reprise, brouillons listés, refus (plafond, catégorie inactive, email non
   vérifié, accès d'autrui).
8. Fabriques, `AppStory`, traductions, docs.

## Docs to update
- `docs/modele-de-donnees.dbml` : `pickup_request` (colonnes nullables en brouillon, `reference`
  nullable, `published_at`), `pickup_item.unit_price_cents` nullable, table `stripe_event`.
- `docs/workflow-demande.md` : noms définitifs (`StatusHistoryListener`, garde `publish`,
  `ProcessStripeEvent`, `PaymentConfirmer`).
- `docs/cahier-des-charges.md` §9 « Paiement » : commission de 20 % du prix, arrondie au centime
  inférieur.
- `docs/adr/0008-…` + ligne dans `docs/README.md`.
- `README.md` : variables Stripe et `make stripe-listen`.

## Complexity tracking
| Deviation | Why needed | Simpler alternative rejected because |
|---|---|---|
| `ProcessStripeEvent` routé sur `sync://` en `when@test` | Le serveur E2E tourne en `test` sans worker : la publication doit se produire pendant la requête du webhook | Consommer le transport en mémoire à la main : impossible depuis Playwright ; lancer un worker en E2E : fragile en CI |
| Adresse, `reference` et `unit_price_cents` nullables en base | Le brouillon existe avant l'étape 2 et avant le paiement ; la référence est attribuée à la publication (CDC §7.II.A) | Champs obligatoires remplis de valeurs factices : données fausses en base |
| `data-turbo="false"` sur le formulaire de paiement | Turbo suit les redirections en `fetch`, ce qui échoue vers un autre domaine (checkout.stripe.com) | Redirection JavaScript : plus de code pour le même résultat |
| Formulaires sur DTO + `PickupRequestDraftEditor` | Une étape refusée ne doit pas modifier le brouillon (FR-5) et le géocodage peut échouer | Liaison directe à l'entité : l'entité gérée est modifiée avant validation |
| `stripe_event` n'enregistre que les événements dont la session correspond à un paiement (2026-12-14, accepté) | Les autres événements n'ont aucun effet ; F40–F42 attendent 0 ligne pour une session inconnue ou remplacée | Tout enregistrer : table remplie d'événements sans objet, sans gain d'idempotence |
| `PickupRequest::setStatus()` public | Le `MethodMarkingStore` du Workflow l'appelle ; aucun code applicatif ne l'utilise | Marquage par propriété : non proposé par le composant |
| Pas de colonne `address_id` | Le carnet d'adresses est post-V1 ; aucune entité `Address` | Colonne sans clé étrangère : référence vers une table inexistante |
| Fuseau `Europe/Paris` par défaut dans `Kernel` (2026-12-14) | Les créneaux sont saisis et comparés en heure de Paris (réponse Q1) ; l'horloge et les dates Doctrine doivent partager ce fuseau en CLI, en worker et en web | `date.timezone` dans l'image seulement : différent entre l'hôte de dev, la CI et l'image ; à reconsidérer si un php.ini commun est ajouté |
