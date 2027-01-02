# Workflow d'une demande de ramassage

Description technique du cycle de vie (livrable du cahier des charges, §8). La règle métier est dans
le [cahier des charges §7](cahier-des-charges.md#cycle-de-vie-dune-demande) ; les règles de code dans
`.claude/rules/technical/workflow-messenger.md`.

## Machine à états

Composant Symfony Workflow, `state_machine` nommée `pickup_request`, marquage porté par la propriété
`status` (énumération `PickupStatus`).

```mermaid
stateDiagram-v2
  [*] --> draft
  draft --> published: publish (webhook paiement confirmé)
  published --> accepted: accept (collecteur)
  accepted --> published: withdraw (collecteur)
  accepted --> collected: confirm_handover (code de remise)
  collected --> deposited: declare_deposit (point + photo)
  deposited --> closed: close (particulier ou 7 jours)
  published --> expired: expire (30 jours)
  published --> cancelled: cancel
  accepted --> cancelled: cancel
  closed --> [*]
  cancelled --> [*]
  expired --> [*]
```

| Transition | Déclencheur | Gardes | Effets (via Messenger) |
|---|---|---|---|
| `publish` | Webhook `checkout.session.completed` | Paiement confirmé | Référence et date de publication, email de reçu |
| `accept` | Collecteur validé | Voter `ACCEPT`, pas sa propre demande, moins de 3 demandes en cours, verrou en base | Créneau retenu, code de remise généré, email au particulier |
| `withdraw` | Collecteur | Avant la collecte | Email au particulier |
| `confirm_handover` | Collecteur | Code correct (5 essais, puis blocage et signalement) | Email au particulier |
| `declare_deposit` | Collecteur | Point acceptant toutes les catégories, photo de preuve | Email au particulier |
| `close` | Particulier, ou Scheduler à J+7 | Aucun signalement ouvert, compte collecteur apte aux versements | Transfert Stripe, masquage des coordonnées |
| `cancel` | Particulier ou administrateur | Avant `collected` | Remboursement intégral, email au collecteur éventuel |
| `expire` | Scheduler à J+30 | Toujours `published` | Remboursement intégral, email au particulier |

Chaque transition écrit une ligne dans `status_history` (auteur nul pour le Scheduler).

## Implémentation de `publish` (lot paiement)

- Le webhook `POST /webhook/stripe` vérifie la signature (`StripeWebhookParser`), enregistre l'événement
  dans `stripe_event` (clé primaire = identifiant Stripe, donc idempotent) puis dispatche
  `ProcessStripeEvent` (transport `async` ; `sync` en test). Seuls les événements portant une session
  de paiement connue sont enregistrés ; les autres reçoivent un 200 sans trace.
- `ProcessStripeEventHandler` appelle `PaymentConfirmer`, qui marque le `Payment` payé puis applique
  `publish` si la transition est possible.
- `PublishGuard` bloque `publish` tant que le paiement n'est pas payé.
- `PublishListener` attribue la référence (`ReferenceGenerator`) et la date de publication, puis envoie
  l'email de reçu une fois la transition terminée.
- `StatusHistoryListener` (événement `completed`, toutes transitions) écrit la ligne `status_history`.

## Implémentation de `cancel` (annulation avec remboursement)

- `GET/POST /requests/{id}/cancel` (auteur seul, voter `CANCEL` en `published` ou `accepted`) appelle
  `PickupRequestCanceller` : transaction, demande relue sous verrou, puis `apply('cancel')` avec le motif.
- `CancelListener` note le motif et la date, puis `RefundRequester` date la demande de remboursement et met
  en file `RefundPayment`, et `CancellationMailer` prévient le collecteur éventuel. Tout est enregistré
  ensemble, ou rien.
- `RefundPaymentHandler` appelle Stripe hors transaction (clé d'idempotence `refund-<référence>`). Stripe
  indisponible : Messenger reprend. Refus, ou reprises épuisées (`RefundAbandonedListener`) : échec et alerte
  à l'adresse de contact. Après des reprises épuisées, le message est dans `failed` et se rejoue avec
  `messenger:failed:retry`. Après un refus de Stripe, il n'y est pas : le remboursement se refait à la main
  dans Stripe.
- Les webhooks `refund.created`, `refund.updated` et `refund.failed`, rattachés par `payment_intent_id`,
  passent par `ProcessRefundEvent`. `RefundTracker` (seul à faire avancer un remboursement, demande puis
  paiement verrouillés) marque le paiement `refunded` et envoie l'email au particulier, ou note l'échec.
- Le verrou d'un paiement se prend toujours après celui de sa demande.

## Tâches planifiées

Symfony Scheduler, consommé par le worker Messenger : expiration des demandes publiées depuis plus
de 30 jours, clôture automatique des demandes déposées depuis plus de 7 jours sans signalement ouvert.

> Ce document est à compléter au fil de l'implémentation (noms définitifs des messages, des
> listeners et des gardes).
