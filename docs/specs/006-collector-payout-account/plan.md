# Plan — 006 Compte de paiement du collecteur

## 🔒 Gates
- **V1 (CDC §8)** : « Profil collecteur avec SIRET et compte de paiement » ✅.
- **Sécurité** : `^/collector/` → `ROLE_USER` ; `CollectorProfileVoter::MANAGE_PAYOUT_ACCOUNT` (titulaire,
  profil non refusé). Aucun identifiant dans l'URL. CSRF, limiteur `payout_account`.
- **Paiement** : tout passe par `PaymentGatewayInterface` ; signature, idempotence et Messenger comme l'ADR 0008.
- **ADR** : 0009 (comptes connectés v2, second webhook). **Paquets** : aucun.

## Données
`collector_profile.payment_account_id` (255, nul, unique) et `payouts_enabled` (faux par défaut) : prévus au DBML.
État affiché : `PayoutAccountStatus` (`not_created`, `incomplete`, `ready`), calculé, non stocké.

## Code
| Élément | Rôle |
|---|---|
| `PaymentGatewayInterface` | + `createPayoutAccount`, `createOnboardingLink`, `createDashboardLink`, `isPayoutAccountReady` |
| `Collector\PayoutAccountOnboarding` | crée le compte sous verrou, rend les liens |
| `CollectorPayoutAccountController` | `POST /collector/payout-account`, `POST …/dashboard`, `GET …/return`, `GET …/refresh` |
| `StripeConnectWebhookController` | `POST /webhook/stripe/connect`, secret `STRIPE_CONNECT_WEBHOOK_SECRET` |
| `StripeEventRecorder` | enregistrement unique + envoi, extrait de `StripeWebhookReceiver` et partagé |
| `RefreshPayoutAccount` + handler | relit le compte chez Stripe et met à jour `payouts_enabled` |

`GET …/refresh` ne recrée pas de lien : il renvoie au profil avec un message. Stripe y renvoie aussi les comptes
rejetés, une redirection automatique tournerait en boucle.
