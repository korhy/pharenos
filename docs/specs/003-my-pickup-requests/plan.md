# Plan — 003 Mes demandes et détail d'une demande

## Summary
Deux pages en lecture seule pour le particulier, sur le socle posé par 002 (entités, workflow,
`status_history`, `PickupRequestVoter`). **Mes demandes** (`GET /requests`) : liste paginée par 10 dans
une Turbo Frame, filtrée par un formulaire GET (statut, du / au, catégorie) lié à un DTO, la requête
dans `PickupRequestRepository`. **Détail** (`GET /requests/{id}`) : protégé par `VIEW`, il renvoie un
brouillon à son étape courante et affiche une frise construite par un service pur
`PickupRequestTimeline` à partir de l'historique des statuts. Aucune migration, aucun paquet, aucun
nouvel ADR.

## 🔒 Gate — V1 scope
| Élément | CDC §8 | Verdict |
|---|---|---|
| Mes demandes, filtres statut / date / catégorie | « mes demandes » (§7.II.B ; ces filtres ne sont pas les « filtres avancés » reportés, qui visent l'administration) | ✅ V1 |
| Détail, frise, créneau retenu, collecteur, point de collecte | « détail » (§7.II.C) | ✅ V1 |
| Modifier une demande publiée | absent de la liste V1 du §8 | ⏭ reporté (décision du 14/12) → CDC §8 mis à jour |
| Annuler avec motif | V1, partie (c) | ⏭ hors de ce lot |
| Photos des appareils, code de remise, photo de preuve | V1, autres fonctionnalités | ⏭ hors de ce lot |
| Confirmer, republier, signaler | lots clôture / expiration ; signalement post-V1 | ⏭ hors de ce lot |

## 🔒 Gate — Conformance
| Règle | Application |
|---|---|
| Voter (#2, security.md) | Détail : `#[IsGranted(PickupRequestVoter::VIEW, subject: 'pickupRequest')]` (propriétaire seulement, inchangé). Liste : `access_control ^/requests → ROLE_USER` + requête bornée au `requester` connecté (jamais d'id d'utilisateur venant de la requête). |
| Pas de logique ni de Doctrine dans les contrôleurs (#3, #4) | Contrôleur : formulaire de filtre → `PickupRequestRepository::createRequesterListQueryBuilder()` → paginator ; détail → `PickupRequestTimeline` + `StatusHistoryRepository`. Étape courante d'un brouillon via `PickupRequestDraftEditor::currentStep()` (réutilisé). |
| Validation (#9) | Filtre GET lié au DTO `PickupRequestFilter` (sans CSRF, lecture seule) : `EnumType` statut, `DateType` `single_text` du / au, `EntityType` catégorie (choix bornés aux catégories du particulier), contrainte `Callback` « du ≤ au ». Une valeur invalide rend le champ invalide et le filtre correspondant n'est pas appliqué. |
| Typage, enums (#5) | `PickupStatus` pour le statut ; montant en centimes affiché par le filtre Twig existant. |
| Pas de N+1 (database.md) | Page de liste : une requête de comptage + une requête de page + au plus une requête qui charge les appareils et catégories des demandes de la page (`fetch join` ou `IN (:ids)`). Détail : appareils, créneaux, paiement, collecteur et point chargés en un nombre fixe de requêtes. |
| Workflow (#11) | Lecture seule : aucune transition. La frise lit `status_history`. |
| Turbo vs Stimulus | Filtres et pagination dans `<turbo-frame id="pickup_request_list" data-turbo-action="advance">` ; liens vers le détail et « Reprendre » en `data-turbo-frame="_top"`. Aucun contrôleur Stimulus. |
| shadcn (#8) | Réutilise `Table`, `Badge`, `Button`, `Card`, `Field`, `Input`, `NativeSelect`, `Pagination`. La frise n'existe pas dans le kit : composant Twig `RequestTimeline` (liste ordonnée `<ol>`, `aria-current="step"`), sur les jetons du thème. |
| Accessibilité / mobile | Pas de défilement horizontal à 412 px : la ligne du tableau s'empile sous `md` (même balisage, classes responsives, pas de double rendu). `<caption>` sr-only, formulaire de filtre étiqueté, cibles `h-11 md:h-9`, statut en `Badge` avec texte. |
| Noms anglais (#7) | Routes `app_pickup_request_index`, `app_pickup_request_show` ; clés `my_requests.*`, `pickup_request.show.*`, `pickup_request.timeline.*`. |
| Migrations / DBML (#13) | Aucune modification de schéma. |
| Tests requis (testing.md) | Fonctionnels par contrôleur : anonyme → connexion, autre utilisateur → 403 sans fuite, liste, chaque filtre, combinaison, pagination, filtres invalides, brouillon → redirection. Unitaires : `PickupRequestTimeline`, contrainte « du ≤ au ». Dépôt : requête de liste (bornage au particulier, filtres, tri). E2E : le parcours « publier une demande » se termine par « Mes demandes » puis le détail. |

## ADR check
Aucun choix structurant (ni bundle, ni service externe, ni stockage). Pas d'ADR.

## Reuse check
| Besoin | Réutilisé / nouveau |
|---|---|
| Liste paginée filtrée | Modèle des listes admin (001) : DTO + `FilterType` GET + Turbo Frame + `knp_pagination_render` |
| Étape courante d'un brouillon | `PickupRequestDraftEditor::currentStep()` |
| Libellés de statut / état | `PickupStatus::label()`, `ItemCondition` |
| Montants | filtre Twig de `PricingExtension` |
| Historique | `StatusHistoryRepository` (nouvelle méthode `findForRequest()`, tri chronologique) |
| Catégories proposées au filtre | `DeviceCategoryRepository` (nouvelle méthode `findUsedByRequester()`) |
| Frise | **nouveau** composant Twig `RequestTimeline` + service `PickupRequestTimeline` (pas d'équivalent) |

Aucun nouveau paquet.

## Design

### Routes
| Méthode | URL | Nom | Accès |
|---|---|---|---|
| GET | `/requests` | `app_pickup_request_index` | `ROLE_USER` |
| GET | `/requests/{id}` (`\d+`) | `app_pickup_request_show` | `VIEW` ; brouillon → 302 vers `app_pickup_request_{étape}` |

Ajoutées à `PickupRequestController` (le contrôleur reste fin) ou à un `MyPickupRequestController` si le
premier dépasse une taille raisonnable — au choix du codeur, sans changer les routes.

### Filtre
- `src/Dto/PickupRequestFilter.php` : `?PickupStatus $status`, `?\DateTimeImmutable $createdFrom`,
  `?\DateTimeImmutable $createdTo`, `?DeviceCategory $category` ; contrainte `Callback` : `from > to`
  → violation sur `createdTo` (`my_requests.filter.date_range_invalid`).
- `src/Form/Filter/PickupRequestFilterType.php` : paramètres `status`, `from`, `to`, `category` ;
  `getBlockPrefix()` vide ; option `requester` pour borner les choix de catégorie.
- Règle d'application : le contrôleur passe au dépôt un filtre dont les champs invalides sont remis à
  `null` ; une date mal formée ou une plage « du » > « au » ignore **tout** le filtre de date (`from`
  et `to`), statut et catégorie restant appliqués (test-plan Q2). Un filtre invalide répond 200 (Q1).

### Dépôt
- `PickupRequestRepository::createRequesterListQueryBuilder(User $requester, PickupRequestFilter $filter): QueryBuilder`
  — `requester = :requester`, `status = :status`, `createdAt >= from 00:00`, `createdAt < (to + 1 jour) 00:00`
  (heure de Paris, fuseau par défaut de l'application), catégorie par `EXISTS` sur `PickupItem` ;
  tri `createdAt DESC, id DESC`.
- Chargement des appareils et catégories de la page sans N+1 (voir gate).
- `DeviceCategoryRepository::findUsedByRequester(User $requester): list<DeviceCategory>` (tri par nom).
- `StatusHistoryRepository::findForRequest(PickupRequest $request): list<StatusHistory>` (tri `createdAt, id`).

### Frise
- `src/PickupRequest/PickupRequestTimeline.php` (service sans état) :
  `build(PickupStatus $current, list<StatusHistory> $history): list<TimelineStep>`.
- `src/PickupRequest/TimelineStep.php` (readonly) : `PickupStatus $status`, `?\DateTimeImmutable $reachedAt`,
  `state` ∈ `done | current | upcoming` (enum `TimelineStepState`).
- Règles : étapes nominales Publiée → Acceptée → Collectée → Déposée → Clôturée ; la date d'une étape
  est celle de la **dernière** entrée vers ce statut ; les étapes au-delà du statut courant sont
  `upcoming` (même si l'historique contient un passage antérieur, cas du désistement) ; Annulée /
  Expirée : étapes franchies `done`, puis l'état final `current` daté, sans étapes `upcoming`.

### Templates
- `templates/pickup_request/index.html.twig` : titre, formulaire de filtre (statut, du, au,
  catégorie, « Filtrer », « Effacer les filtres »), Turbo Frame, tableau (référence ou « — »,
  date, « N appareils » + catégories, commune, `Badge` statut, lien), états vides distincts (FR-9).
- `templates/pickup_request/show.html.twig` : en-tête (référence, date, `Badge` statut, montant payé),
  `RequestTimeline`, carte « Appareils », carte « Lieu » (adresse, accès, téléphone, commentaire),
  carte « Créneaux » (retenu marqué), carte « Collecte » (prénom du collecteur, point de collecte)
  selon le statut, motif d'annulation, lien « Retour à mes demandes ».
- `templates/components/RequestTimeline.html.twig`.
- `templates/_header.html.twig` : lien « Mes demandes » (`aria-current` sur la page).
- `templates/pickup_request/payment_return.html.twig` : lien « Voir ma demande » (publiée).
- `translations/messages.fr.yaml` : nouvelles clés.

## Recipes
Liste : suivre `.claude/skills/make-listing/SKILL.md` (Turbo Frame, KnpPaginator, filtre GET).

## Implementation order
1. Dépôts : `findForRequest`, `findUsedByRequester`, `createRequesterListQueryBuilder`.
2. `PickupRequestFilter` + `PickupRequestFilterType` + contrainte de plage.
3. Route `index` + template + lien du menu (US-1, puis US-2).
4. `PickupRequestTimeline` + `TimelineStep` + composant `RequestTimeline`.
5. Route `show` + template + lien depuis le retour de paiement (US-3).
6. Traductions, docs.

## Docs to update
- CDC §8 : ajouter « Modification d'une demande publiée » à la colonne « Reporté après la mise en
  production ».
- DBML, `docs/workflow-demande.md`, ADR : rien.

## Complexity tracking
| Deviation | Why needed | Simpler alternative rejected because |
|---|---|---|
| — | | |
