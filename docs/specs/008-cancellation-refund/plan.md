# Plan — 008 Annulation avec remboursement

## Résumé
La transition `cancel`, déjà déclarée, est appliquée par un service sous verrou. Ses écouteurs notent la date et le motif,
demandent le remboursement (message Messenger) et préviennent le collecteur. Le worker appelle Stripe ; seul le webhook
signé fait passer le paiement à `refunded`.

## 🔒 Gates
- **V1 (CDC §8)** : « annulation avec remboursement » ✅. Le remboursement par l'admin est un lot à part.
- **Sécurité** : `PickupRequestVoter::CANCEL` (auteur, `published` ou `accepted`) ; POST + CSRF (Form).
- **Workflow** : statut changé par `apply()` seulement ; `StatusHistoryListener` écrit l'historique.
- **Stripe** : tout passe par `PaymentGatewayInterface` ; clé `refund-<reference>` ; webhook signé et idempotent ;
  montants figés en centimes.
- **Architecture** : contrôleur sans règle ni Doctrine. Validation par Form et DTO.
- **ADR** : aucun nouveau (0004 et 0008 suffisent). **Paquets** : aucun.
- **Tests obligatoires** : remboursement sur annulation, webhook rejoué, signature invalide, voter, transition.

## Données
Migration sur `payment` : `refund_requested_at` et `refund_failed_at` (datetime, nuls). `refund_id`, `refunded_at`,
`pickup_request.cancelled_at` et `cancel_reason` existent. DBML à jour. `PaymentStatus` ne change pas.

| Élément | Rôle |
|---|---|
| `Enum\RefundState` | `Pending`, `Refunded`, `Failed` : état affiché, calculé, non stocké |
| `Payment` | `requestRefund(\DateTimeImmutable $at)` (exige `paid`, sinon `\LogicException` ; sans effet si déjà demandé) ; `markRefundSent(string $refundId)` (note l'id, efface l'échec) ; `markRefunded(string $refundId, \DateTimeImmutable $at)` (statut `refunded`, efface l'échec) ; `markRefundFailed(?string $refundId, \DateTimeImmutable $at)` (revient à `paid`, efface `refundedAt`, garde l'ancien id si null) ; `getRefundState(): ?RefundState` (null si rien n'est demandé) ; `getRefundId`, `getRefundRequestedAt`, `getRefundedAt`, `getRefundFailedAt` |
| `PickupRequest` | `markCancelled(string $reason, \DateTimeImmutable $at)`, `getCancelledAt()` |
| `PaymentRepository` | `findOneByPaymentIntentId(string)` |

## Annulation
| Élément | Rôle |
|---|---|
| `PickupRequest\PickupRequestCanceller::cancel(PickupRequest, string $reason)` | transaction, `refresh` de la demande avec `PESSIMISTIC_WRITE`, `can('cancel')` sinon `PickupRequest\Exception\CancellationNotAllowed`, puis `apply($request, 'cancel', ['reason' => $reason])` |
| `Workflow\CancelListener` | `transition` : `markCancelled` avec le motif du contexte ; `completed` : `RefundRequester::request($request)`, puis email au collecteur s'il y en a un |
| `Payment\RefundRequester::request(PickupRequest)` | relit le paiement, `requestRefund`, envoie `Message\RefundPayment(int $paymentId)`. Sans paiement payé : erreur dans le journal, l'annulation continue. Réutilisable par `expire` |
| `Dto\CancellationData`, `Form\PickupCancellationType` | `reason` : `NotBlank` (espaces retirés), 255 au plus ; champ `pickup_cancellation[reason]`, zone de texte |

Ordre des verrous, partout : la demande, puis le paiement.

## Remboursement
| Élément | Rôle |
|---|---|
| `PaymentGatewayInterface::refund(RefundRequest $request): string` | rend l'id du remboursement. `RefundRequest` : `paymentIntentId`, `amountCents`, `idempotencyKey`, `metadata` (`payment_id`) |
| `Payment\Exception\RefundRejected` | refus définitif. Dans `StripePaymentGateway` : `InvalidRequestException`, **sauf** `RateLimitException` qui en hérite. Tout le reste : `PaymentGatewayUnavailable` |
| `InMemoryPaymentGateway` | journal `createdRefunds()` (liste de `RefundRequest`), `failRefunds(bool)` (indisponible), `rejectRefunds(bool)` (refus) ; même clé d'idempotence → même id, sans nouvelle entrée |
| `MessageHandler\RefundPaymentHandler` | rien si aucun remboursement demandé, déjà remboursé ou `refundId` déjà connu. Sans `paymentIntentId`, ou `RefundRejected` → échec. Indisponible → l'exception remonte, Messenger reprend. L'appel à Stripe se fait hors verrou |
| `Payment\RefundTracker` | le seul à faire avancer un remboursement, sous verrou : `sent(int $paymentId, string $refundId)` (sans effet si un id est déjà noté), `abandon(int $paymentId)` (sans effet ni alerte si déjà remboursé, déjà échoué ou si un id est noté ; sinon `markRefundFailed` et alerte), `apply(RefundEventData $event)` |
| `EventListener\RefundAbandonedListener` | `WorkerMessageFailedEvent` d'un `RefundPayment` sans nouvelle reprise (`!willRetry()`) → `RefundTracker::abandon` |

`RefundPayment` part sur `async`, y compris dans l'environnement de test (transport en mémoire).

### Webhook
- `StripeWebhookParser` : pour `refund.created`, `refund.updated` et `refund.failed`, `StripeEventData` porte
  `?RefundEventData $refund` (`refundId`, `paymentIntentId`, `status`, `amountCents`) ; null pour les autres types.
- `StripeWebhookReceiver` : un événement de remboursement se rattache par `paymentIntentId` et part dans
  `Message\ProcessRefundEvent(string $eventId, RefundEventData $refund)`, routé comme `ProcessStripeEvent` (`async`,
  `sync` en test). Paiement inconnu → `Ignored`. Le reste ne change pas.
- `RefundTracker::apply`, selon le statut du remboursement :
  - remboursement jamais demandé, ou montant différent du paiement → aucun effet, erreur dans le journal ;
  - `succeeded` : sans effet si déjà remboursé, ou si **ce même** remboursement a déjà échoué ; sinon `markRefunded`
    et email au particulier ;
  - `failed` ou `canceled` : sans effet si un **autre** remboursement est noté et n'a pas échoué. Échec déjà connu :
    pas de seconde alerte pour le même remboursement (l'id est noté s'il manquait) ; un nouveau remboursement qui échoue
    à son tour remplace l'id et envoie une alerte. Sinon `markRefundFailed` et alerte ;
  - `pending`, `requires_action` : aucun effet.
- État, et email mis en file, dans la même transaction.

### Emails : `Payment\RefundMailer` et `PickupRequest\CancellationMailer`, contexte en valeurs simples
| Modèle | Destinataire | Contenu |
|---|---|---|
| `pickup_request_refunded` | particulier | prénom, référence, montant, lien vers le détail |
| `pickup_request_cancelled` | collecteur | prénom, référence, commune |
| `refund_failed_alert` | `app.support_email` | référence, montant, `payment_intent`, id du remboursement s'il existe ; aucune donnée personnelle |

`app.support_email` : paramètre de `services.yaml` (`contact@clementboudinel.fr`), exposé à Twig (`support_email`).

## Route et interface (textes dans `translations/`)
| Méthode | URL | Nom |
|---|---|---|
| GET, POST | `/requests/{id}/cancel` | `app_pickup_request_cancel` (`MyPickupRequestController`) |

- `#[IsGranted(VIEW)]` : 403 pour un autre compte. Si `CANCEL` est refusé (statut), ou `CancellationNotAllowed` : message
  d'erreur et redirection 303 vers le détail. Succès : 303 vers le détail, message. Motif ou jeton CSRF invalide : 422.
- `templates/pickup_request/cancel.html.twig` : sur le modèle de `admin/collector/reason.html.twig`. Bouton « Confirmer
  l'annulation », lien « Garder ma demande ».
- Détail : lien « Annuler la demande » si `is_granted('CANCEL', pickup_request)` ; alerte de remboursement selon
  `payment.refundState`, avec un lien `mailto:` en cas d'échec.

## Jeu d'essai
`AppStory` : `PH-DEMO0003`, annulée et remboursée, avec motif, historique et identifiants Stripe fictifs. Annuler une
des deux demandes publiées, dont le paiement n'existe pas chez Stripe, montre l'échec.
`PaymentFactory` : états `paid()`, `refundPending()`, `refunded()`, `refundFailed()`.

## Ordre
1. Données, entités, factory. 2. Passerelle. 3. Annulation (service, écouteur, voter). 4. Remboursement (handler, suivi,
abandon). 5. Webhook. 6. Emails. 7. Pages. 8. Jeu d'essai, `compose.yaml`, documents.

## Documents
CDC (Annulée, règles de remboursement, emails, §7.IV.D : admin dans un lot à part ; colonnes de `payment`) ;
`docs/workflow-demande.md` ; DBML ; commentaire de `workflow.yaml` ; `compose.yaml` et `docs/deploiement.md` (événements
`refund.created`, `refund.updated`, `refund.failed`) ; politique de confidentialité si le motif n'y est pas couvert.

## Écarts
| Écart | Pourquoi | Plus simple, rejeté |
|---|---|---|
| Page dédiée au lieu d'un `Dialog` | un motif est à saisir ; marche sans JavaScript, comme le lot 7 | `Dialog` : composant à installer, formulaire en double |
| `refund_requested_at` et `refund_failed_at` écrits hors webhook | ce sont notre demande et son abandon, pas l'état du paiement, qui reste `paid` | nouveaux cas dans `PaymentStatus` : contraires à la règle 12 |
