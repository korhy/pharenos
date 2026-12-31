# Plan — 007 Validation des collecteurs

## 🔒 Gates
- **V1 (CDC §8)** : « Administration minimale : valider les collecteurs » ✅.
- **Sécurité** : `^/admin` et `#[IsGranted('ROLE_ADMIN')]` sur la classe ; POST + CSRF ;
  `CollectorProfileVoter::RESUBMIT` (titulaire, profil refusé). Le motif est échappé par Twig.
- **Architecture** : contrôleurs sans règle ni Doctrine ; décisions dans un service, sous verrou de ligne.
- **ADR** : aucun nouveau. L'ADR 0007 prévoit l'entrée de journal explicite pour une validation avec motif.
- **Paquets** : aucun. **Composants** : kit existant (`Table`, `Card`, `Alert`, `Badge`, `Textarea`, `Button`).

## Données
Migration sur `collector_profile` : `validated_at` (nul), `validated_by_id` (nul, FK `user`), tous deux déjà au DBML ;
`rejection_reason` (texte, nul) à y ajouter. L'enum `admin_action` gagne `approved`, `rejected`, `withdrawn`.

## Code
| Élément | Rôle |
|---|---|
| `CollectorProfile` | `approve(User $admin, \DateTimeImmutable $at)`, `reject(string $reason)` (sert aussi au retrait ; efface la validation), `resubmit(...)` ; accesseurs `getValidatedAt`, `getValidatedBy`, `getRejectionReason`. Transition impossible → `\LogicException` |
| `User` | `grantRole(string)`, `revokeRole(string)` : les autres rôles restent |
| `Collector\CollectorReviewer` | `approve(CollectorProfile, User $admin)`, `reject(CollectorProfile, User $admin, string $reason)`, `withdraw(…, string $reason)`. Transaction, `refresh` avec `PESSIMISTIC_WRITE`, contrôle du statut, rôle, `AdminActionLog` et mise en file de l’email, validés ensemble (même connexion Doctrine) |
| `Collector\Exception\ReviewNotAllowed` | le statut ne permet plus la décision |
| `Collector\Exception\PayoutAccountNotReady` | validation sans compte prêt |
| `Collector\CollectorReviewMailer` | trois emails, contexte en valeurs simples (prénom, motif), lien vers le profil |
| `CollectorProfileEditor::resubmit(CollectorProfile, CollectorApplicationData)` | géocode, puis sous verrou : statut Refusé exigé (sinon `ReviewNotAllowed`), écrit tout ; `SiretAlreadyUsed` sur l'index unique |
| `CollectorApplicationData` | `?int $profileId` + `identifierFieldNames: ['profileId' => 'id']` sur `UniqueEntity`, pour accepter son propre SIRET ; hors formulaire ; `fromProfile` préremplit sauf la charte |
| `CollectorProfileRepository::createListQueryBuilder(CollectorProfileFilter)` | jointure `user` avec `addSelect` ; tri `appliedAt`, puis `id` |
| `Dto\CollectorProfileFilter`, `Form\Filter\CollectorProfileFilterType` | `?status=` ; En attente par défaut, vide = Tous |
| `Dto\CollectorRejectionData`, `Form\Admin\CollectorRejectionType` | `reason` : `NotBlank`, 1000 caractères au plus ; champ `collector_rejection[reason]` |

## Routes
| Méthode | URL | Nom |
|---|---|---|
| GET | `/admin/collectors` | `app_admin_collector_index` |
| GET | `/admin/collectors/{id}` | `app_admin_collector_show` |
| POST | `/admin/collectors/{id}/approve` | `app_admin_collector_approve` (jeton `collector_approve`, champ `_token`) |
| GET, POST | `/admin/collectors/{id}/reject` | `app_admin_collector_reject` |
| GET, POST | `/admin/collectors/{id}/withdraw` | `app_admin_collector_withdraw` |
| GET, POST | `/collector/profile/resubmit` | `app_collector_resubmit` |

- Contrôleur `Admin\CollectorController`. Après une décision : redirection 303 vers la fiche, message flash.
  Décision impossible (statut, compte non prêt) : même redirection, message d'erreur. Motif invalide : 422.
- `/collector/profile/resubmit` : profil non refusé → redirection vers le profil ; sans profil → candidature.
- `/collector/profile/edit` d'un profil refusé → redirection vers `/collector/profile/resubmit`.

## Interface (textes dans `translations/`)
- Menu admin : « Collecteurs », en premier, `admin_section = 'collector'`. Liste dans un Turbo Frame `collector_list` :
  nom, commune, date de candidature, compte de paiement, statut. Recette : `.claude/skills/make-listing/SKILL.md`.
- Fiche : boutons « Valider la candidature », « Refuser la candidature », « Retirer la validation » selon le statut.
  Badge de l'état du compte de paiement : composant `PayoutAccountStatusBadge`, extrait de `_payout_account.html.twig`.
- Profil : refusé → alerte avec le motif et lien « Corriger ma candidature » ; validé et compte non prêt → alerte.
  Le formulaire de renvoi réutilise les champs de `apply.html.twig` (partiel commun, pas de copie).
- Emails `collector_approved`, `collector_rejected`, `collector_withdrawn` (html et txt).

## Messenger
File `async` : `delay: 10000`, `multiplier: 4`, `max_retries: 7` → 10 s, 40 s, 2 min 40, 11 min, 43 min, 2 h 50, 11 h 20.
Aucune nouvelle file : la commande du worker ne change pas.

## Jeu d'essai (`AppStory`, `CollectorProfileFactory`)
- `collecteur@` : compte de paiement prêt, validé par `admin@`. `candidat@` : inchangé (compte à créer).
- `candidat-pret@pharenos.test` : En attente, compte prêt. `refuse@pharenos.test` : Refusé avec un motif.
- Identifiants Stripe fictifs `acct_demo_…` : les boutons Stripe de ces comptes afficheront « indisponible ».
- Factory : `validatedAt`, `validatedBy`, `rejectionReason`, états `readyForPayouts()` et `rejected(string $reason)`.

## Ordre
1. Données, entités, factory. 2. Service, journal, emails. 3. Liste et fiche. 4. Refus et retrait.
5. Renvoi de candidature et profil. 6. Messenger, jeu d'essai. 7. Documents.

## Documents
CDC §5 (table), §7.III.A (nouvelle candidature après refus, SIRET modifiable dans ce cas), §7.IV.C (retrait : motif, email) ;
DBML ; politique de confidentialité (motif d'un refus ou d'un retrait) ; `docs/deploiement.md` (reprises).

## Écarts
Aucun `Dialog` : le motif se saisit sur une page dédiée, qui sert de confirmation et marche sans JavaScript.
