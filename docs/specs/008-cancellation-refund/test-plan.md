# Plan de tests — 008 Annulation avec remboursement

Décor commun : `PickupRequestTestTrait` (`publishedRequest` : paiement payé de 5 500 centimes, `pi_test_…` ; passerelle en
mémoire), horloge figée à `frozenNow()`. « Rien ne change » = statut, motif, date, paiement, `status_history`, messages
`RefundPayment` et emails identiques.

## Tests unitaires

| # | Test | Exigence |
|---|---|---|
| U1 | `Payment` (`tests/Unit/Entity/PaymentRefundTest`) : `getRefundState()` vaut null, puis `Pending`, `Refunded`, `Failed` selon les étapes ; `requestRefund` sur un paiement non payé → `\LogicException`, et sans effet la seconde fois (date gardée) ; `markRefundFailed` après un succès revient à `paid` et efface `refundedAt` ; avec un id null, il garde l'ancien ; `markRefundSent` et `markRefunded` effacent l'échec | US-2, US-3 |
| U2 | `PickupRequestVoterTest` étendu, `CANCEL` : auteur accordé en Publiée et Acceptée, refusé dans les six autres statuts ; sur une demande Publiée, autre compte, collecteur, administrateur et visiteur refusés | FR-1, US-1.5 |
| U3 | `StripePaymentGateway::refund` (`tests/Unit/Payment/StripeRefundTest`, client HTTP remplacé comme dans `StripePayoutAccountTest`) : un POST sur `/v1/refunds` avec `payment_intent`, montant, `payment_id` en métadonnée et en-tête `Idempotency-Key` ; rend l'id | FR-4 |
| U4 | même classe, erreurs : 400 et 404 → `RefundRejected` ; 429 (`RateLimitException`), 401 et 500 → `PaymentGatewayUnavailable`, jamais `RefundRejected` | US-2.3, US-3.1 |
| U5 | `StripeWebhookParserTest` étendu : `refund.created`, `refund.updated` et `refund.failed` donnent id, `payment_intent`, statut et montant ; `refund` est null pour `checkout.session.completed` | FR-5 |

## Tests fonctionnels

### Annulation
| # | Test | Exigence |
|---|---|---|
| F1 | `/requests/{id}/cancel`, GET et POST : visiteur → connexion ; autre particulier, collecteur de la demande Acceptée, administrateur → 403 ; rien ne change | FR-1 |
| F2 | détail Publiée et Acceptée : lien vers `/cancel` ; absent en Collectée, Déposée, Clôturée, Annulée, Expirée. La page d'annulation montre la référence et « 55,00 € » ; l'ouvrir ne change rien | US-1.1, 1.2, 1.5 |
| F3 | annuler une demande Publiée, puis une Acceptée : 303 vers le détail, message ; Annulée, date et motif enregistrés ; une seule ligne d'historique de plus (ancien statut → Annulée, auteur, date) ; un seul `RefundPayment` en file sur `async`, portant l'id du paiement ; paiement encore `paid`, demande de remboursement datée ; aucun appel à Stripe pendant la requête. Le détail affiche le motif et « Remboursement en cours » avec le montant | US-1.3, 2.1, FR-3, FR-5 |
| F4 | motif vide, fait d'espaces ou de 256 caractères → 422, message sur le champ, rien ne change ; 255 caractères accentués acceptés | US-1.4 |
| F5 | jeton CSRF absent ou faux → 422, rien ne change | FR-2 |
| F6 | les six statuts non annulables (Brouillon, Collectée, Déposée, Clôturée, Annulée, Expirée), GET et POST avec un jeton valide et un motif : 303 vers le détail, message d'erreur, rien ne change | US-1.5 |
| F7 | double annulation : le même POST envoyé deux fois → un seul `RefundPayment`, une seule ligne d'historique, un seul email au collecteur, premier motif gardé | cas limites |
| F8 | `PickupRequestCanceller` avec une entité périmée (base modifiée par DBAL) : devenue Collectée ou Annulée → `CancellationNotAllowed`, rien ne change ; devenue Acceptée → annulée depuis Acceptée, collecteur prévenu | cas limites |
| F9 | un écouteur de test lève une exception à la fin de la transition : en base, statut, motif, historique et paiement sont intacts | FR-3 |
| F10 | demande Publiée sans paiement payé : annulée, erreur dans le journal, ni `RefundPayment` ni état de remboursement affiché | plan, `RefundRequester` |
| F11 | email au collecteur : demande Acceptée → un seul, à son adresse, avec référence et commune, sans le motif (HTML, texte et objet) ; demande Publiée → aucun | US-4 |
| F12 | motif `<script>alert(1)</script><b>x</b>` : échappé sur le détail, aucune balise créée | FR-6 |

### Remboursement (`RefundPaymentHandler`, `RefundAbandonedListener`)
Le message est remis directement au handler : en test, `async` garde les messages sans les traiter.

| # | Test | Exigence |
|---|---|---|
| F13 | premier passage : un `RefundRequest` avec le `payment_intent`, 5 500 centimes même si le tarif a changé depuis, et la clé `refund-<reference>` ; id enregistré, paiement encore `paid`, aucun email. Second passage : aucun nouvel appel | FR-4, FR-5, US-2.4 |
| F14 | aucun remboursement demandé, ou déjà remboursé par le webhook : aucun appel à Stripe | US-2.4 |
| F15 | Stripe indisponible : `PaymentGatewayUnavailable` remonte, rien ne change, aucun email ; Stripe revenu, le même message rembourse | US-2.3 |
| F16 | refus définitif, et paiement sans `paymentIntentId` : aucune exception, état `Failed`, une seule alerte | US-3.1, 3.2 |
| F17 | `WorkerMessageFailedEvent` envoyé au vrai répartiteur : reprise encore possible → rien ; `RedeliveryStamp(7)` → `Failed` et une alerte ; répété → pas de seconde alerte ; autre message épuisé → rien | US-3.1 |
| F18 | message rejoué après un abandon (`messenger:failed:retry`) : même clé, échec effacé, retour à « en cours » | US-3.3 |
| F19 | abandon reçu alors que le remboursement est déjà confirmé, ou que son id est noté : rien ne change, aucune alerte | question 1 |

### Webhook (`tests/Functional/Controller/StripeRefundWebhookTest`, POST signés sur `/webhook/stripe`)
| # | Test | Exigence |
|---|---|---|
| F20 | `succeeded` : 200, paiement `refunded`, id et date enregistrés ; un seul email, au particulier, avec référence, « 55,00 € » et lien vers le détail ; le détail affiche le montant remboursé et la date. Vrai aussi si l'id n'était pas encore noté | US-2.2, FR-5 |
| F21 | doublons : même événement deux fois, puis un autre événement `succeeded` pour le même remboursement → un seul email, date inchangée, même événement enregistré une fois | US-2.4 |
| F22 | signature faite avec un autre secret : 400, rien ne change, aucun événement enregistré (les autres signatures invalides sont déjà couvertes par F39 du lot 002) | FR-5 |
| F23 | `failed`, puis `canceled` (deux cas) : paiement `paid`, état `Failed`, une seule alerte ; un second événement d'échec n'en envoie pas d'autre. Le détail dit que le remboursement n'a pas abouti, avec la référence et le lien `mailto:` de contact | US-3.1, 3.2 |
| F24 | désordre : `failed` avant `succeeded` pour le même id → reste `Failed`, aucun email de remboursement | cas limites |
| F25 | `succeeded` puis `failed` pour le même id → `Failed`, `refundedAt` effacé, alerte envoyée | cas limites |
| F26 | après un échec, `succeeded` d'un autre remboursement → `refunded`, nouvel id, email au particulier ; un `failed` tardif du premier ne change plus rien | US-3.3 |
| F31 | un premier remboursement échoué, puis un second échoué aussi : nouvel id noté, seconde alerte ; un `succeeded` tardif du second ne change rien (ni `refunded`, ni email) | cas limites, relecture |
| F27 | `succeeded` et `failed` d'un montant partiel, ou sur une demande non annulée : 200, rien ne change, erreur dans le journal | cas limites |
| F28 | `pending` et `requires_action` : aucun effet ; `payment_intent` inconnu : 200, aucun événement enregistré | plan, webhook |
| F29 | email d'alerte : à `app.support_email` seulement ; référence, montant, `payment_intent` et id du remboursement ; sans cet id après un abandon. Ni prénom, nom, email, téléphone, rue, commune ou motif du particulier (HTML, texte et objet) | US-3.2, FR-7 |

### Jeu d'essai
| # | Test | Exigence |
|---|---|---|
| F30 | `AppStoryTest` étendu : `PH-DEMO0003` Annulée, motif et date, historique finissant par Annulée, paiement `refunded` avec `payment_intent` et id de remboursement ; les deux demandes publiées restent payées | plan, jeu d'essai |

## Test E2E

| # | Test | Exigence |
|---|---|---|
| E1 | `tests/e2e/cancel-request.spec.js`, mobile et ordinateur : un particulier ouvre sa demande Publiée, clique sur « Annuler la demande », saisit un motif et confirme ; il lit « Annulée », le motif et « Remboursement en cours » ; un webhook `refund.updated` signé (`succeeded`) arrive ; après rechargement, il lit le montant remboursé. Sans défilement horizontal sur le détail et la page d'annulation | US-1, US-2 |

Données de E1 : compte par `createVerifiedAccount`, demande et paiement par `runSql`, propres à chaque projet Playwright.
Ajouter `signedRefundUpdated(paymentIntentId, refundId, amountCents)` à `support/stripe-webhook.js`.

## Tests obligatoires (testing.md)

| Domaine | Tests |
|---|---|
| Paiement : remboursement sur annulation | F3, F13, F20 |
| Webhooks : signature invalide, événement en double | F22, F21 |
| Autorisation : visiteur, mauvais compte | U2, F1 |
| Workflow : garde de `cancel` et `status_history` | U2, F3, F6, F8 |
| Règles métier | U1, F4, F13 |

Non touchés : versement à la clôture, plafonds, code de remise, distance, lecture de l'adresse par un collecteur tiers. Les
deux parcours E2E du CDC ne changent pas ; E1 s'y ajoute, à la demande de l'orchestrateur.

## Choix
- Le blocage réel entre deux connexions n'est pas testé (une seule transaction par test, DAMA) : F7 et F8 le remplacent.
- Le nombre et les délais des reprises sont déjà couverts par `AsyncRetryStrategyTest` ; F3 vérifie la file, F17 la fin.
- F9 ne contrôle que la base : la file en mémoire n'est pas transactionnelle, contrairement à celle de production.
- Depuis Symfony 8.2, les assertions d'email comptent ceux de tout le test : vérifier le total, pas l'écart.
- Motif et chronologie d'une demande Annulée : déjà couverts par `PickupRequestShowTest` (F32), non répétés.

## Précisions ajoutées au plan depuis
1. Le plan ne dit pas ce que fait `abandon` quand le remboursement est déjà confirmé ou que son id est noté (réponse de
   Stripe perdue, webhook reçu avant la dernière reprise). Retenu : aucun effet, aucune alerte (F19).
2. Le plan ne donne pas le code de réponse d'un jeton CSRF invalide. Retenu : 422, celui d'un formulaire invalide (F5).
