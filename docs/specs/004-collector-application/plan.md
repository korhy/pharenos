# Plan — 004 Profil collecteur, lot 1 : candidature

## Summary
Une entité `CollectorProfile` (1-1 avec `User`), deux formulaires (candidature, modification) qui
partagent leurs champs, un service `CollectorProfileEditor` qui géocode la commune et enregistre, et
trois pages. Le géocodeur gagne une méthode pour les communes. Une migration, aucun paquet.

## 🔒 Gate — V1 scope
| Élément | CDC §8 | Verdict |
|---|---|---|
| Profil collecteur avec SIRET | V1 | ✅ |
| Compte de paiement, validation admin | V1, lots 2 et 3 | ⏭ hors de ce lot |
| Mise en pause | post-V1 | ⏭ |

## 🔒 Gate — Conformance
| Règle | Application |
|---|---|
| Sécurité (#2) | `access_control ^/collector/ → ROLE_USER` ; `CollectorProfileVoter::APPLY` (sujet `User` : soi-même et email vérifié). Le profil est toujours lu par `findOneByUser(compte connecté)` : aucun identifiant dans l'URL. `ROLE_COLLECTOR` n'est jamais posé. |
| Contrôleur fin (#3, #4) | Formulaire → `CollectorProfileEditor` ; requêtes dans `CollectorProfileRepository`. |
| Validation (#9) | DTO + Form Types ; SIRET : `NotBlank`, `Regex`, `Luhn` en `Sequentially`. 422 si invalide, 303 après succès, CSRF. |
| Typage, enums (#5) | `CollectorStatus`, `VehicleType`. Rayon : entier parmi `CollectorProfile::RADII_KM`. |
| Migrations / DBML (#13) | Une migration `collector_profile`, DBML et CDC mis à jour. |
| shadcn (#8), accessibilité | `Card`, `Field`, `Input`, `NativeSelect`, `Checkbox`, `Badge`, `Alert`, `Button`. |
| Anglais (#7) | Voir les noms ci-dessous ; textes dans `translations/*.fr.xlf`. |
| Tests requis | Autorisation : anonyme → connexion, non vérifié refusé, aucun rôle accordé, chacun son profil. |

## ADR check
Pas de nouvel ADR : l'ADR 0006 est complété (géocodage d'une commune).

## Reuse check
| Besoin | Réutilisé / nouveau |
|---|---|
| Géocodage | `Geocoder` + méthode `geocodeCity()` |
| Erreurs de géocodage sur un champ | même traitement que `PickupRequestController::location` |
| SIRET | contraintes Symfony `Regex` + `Luhn` |
| Invitation à vérifier l'email | même page que `pickup_request/verify_email_required`, texte propre |

## Design

### Données
`src/Entity/CollectorProfile.php`, table `collector_profile` : `user` (1-1 unidirectionnel, non nul,
unique — pas de côté inverse sur `User`, Doctrine le chargerait à chaque lecture d'un compte),
`status` (défaut `pending`), `siret` (14, unique), `vehicle_type`, `radius_km` (smallint),
`base_postal_code` (10), `base_city` (120), `base_latitude` / `base_longitude` DECIMAL(10,7),
`applied_at`, `charter_accepted_at`. Index `status` et `(base_latitude, base_longitude)`.
`validated_by`, `validated_at`, `payment_account_id`, `payouts_enabled` restent dans le DBML et
arrivent avec les lots 2 et 3.

- Le constructeur exige toutes les valeurs ; statut En attente ; `charterAcceptedAt = appliedAt`.
- `setBase(code postal, commune, GeoPoint)` change la commune et sa position ensemble ; `setRadiusKm()`,
  `setVehicleType()`, `getGeoPoint()`. `setStatus()` sert aux factories et au lot 3.
- `src/Enum/CollectorStatus.php` (`pending`, `approved`, `rejected`), `src/Enum/VehicleType.php`
  (`cargo_bike`, `car`, `van`), avec `label()` → clés `collector_status.*`, `vehicle_type.*`.

### Géocodage
`Geocoder::geocodeCity(string $postalCode, string $city): GeoPoint`, mêmes exceptions que
`geocode()`. `BanGeocoder` : `GET search?q=<cp> <commune>&postcode=<cp>&type=municipality&autocomplete=0&limit=1`,
retenu si `type = municipality` et score ≥ 0,6. `q` contient le code postal car l'API refuse
moins de 3 caractères (Eu, Us, Y). Le code postal filtre aussi la recherche ; celui du résultat
n'est pas comparé, car une commune peut en avoir plusieurs. `InMemoryGeocoder` : commune contenant
« introuvable » → `AddressNotFound`, « indisponible » → `GeocodingUnavailable`, sinon
`GeoPoint(48.8566, 2.3522)`.

### Formulaires et DTO
- `src/Dto/CollectorSettingsData.php` : `postalCode`, `city`, `?int radiusKm`, `?VehicleType
  vehicleType`, `fromProfile()`.
- `src/Dto/CollectorApplicationData.php` (étend le précédent) : `siret` (espaces retirés),
  `bool charterAccepted` (`IsTrue`), `UniqueEntity` sur `siret`. En cas d'envois simultanés, l'index
  unique tranche et l'éditeur lève `SiretAlreadyUsed`, affiché sur le champ.
- `src/Form/CollectorSettingsType.php` (bloc `collector_settings`) et
  `src/Form/CollectorApplicationType.php` (bloc `collector_application`, `getParent()` = le précédent).
  Noms de champs = propriétés des DTO.
- Clés d'erreur (`validators`) : `collector_profile.postal_code.{not_blank,invalid}`,
  `.city.{not_blank,too_long,not_found,geocoding_unavailable}`, `.radius.{not_blank,invalid}`,
  `.vehicle_type.not_blank`, `.siret.{not_blank,invalid,already_used}`, `.charter.must_be_accepted`.

### Service
`src/Collector/CollectorProfileEditor.php`, construit avec `(Geocoder $geocoder,
CollectorProfileRepository $profiles, EntityManagerInterface $entityManager, ClockInterface $clock)` :
- `apply(User $user, CollectorApplicationData $data): CollectorProfile` — géocode, puis enregistre ;
  lève `App\Collector\Exception\AlreadyApplied` si un profil existe (contrôle, puis contrainte unique
  en cas d'envois simultanés).
- `update(CollectorProfile $profile, CollectorSettingsData $data): void` — géocode **avant** de modifier
  l'entité, et seulement si la commune ou le code postal change.

### Routes — `src/Controller/CollectorProfileController.php`
| Méthode | URL | Nom | Comportement |
|---|---|---|---|
| GET, POST | `/collector/apply` | `app_collector_apply` | profil existant → 303 vers le profil (prioritaire) ; non vérifié → page d'invitation (200 en GET, 403 en POST) |
| GET | `/collector/profile` | `app_collector_profile` | sans profil → 302 vers la candidature |
| GET, POST | `/collector/profile/edit` | `app_collector_profile_edit` | sans profil → 302 vers la candidature |
| GET | `/collector-charter` | `app_collector_charter` | public |

Messages flash : `flash.collector.applied`, `flash.collector.updated`.

### Templates
`templates/collector/{apply,profile,edit,charter,verify_email_required}.html.twig`, `_settings_fields.html.twig`.
Lien « Espace collecteur » dans `_header.html.twig`.

### Textes attendus
- Titres : « Devenir collecteur », « Mon profil collecteur », « Modifier mon profil collecteur »,
  « Charte du collecteur ».
- Champs : « Code postal », « Commune de départ », « Rayon d’intervention » (« 5 km »…),
  « Véhicule » (« Vélo cargo », « Voiture », « Utilitaire »), « Numéro SIRET », « J’accepte la charte
  du collecteur ».
- Boutons : « Envoyer ma candidature », « Modifier », « Enregistrer ». Statut : « En attente ».
- Charte : « Texte à venir ».

### Jeu de démonstration
`CollectorProfileFactory` (défaut En attente, `approved()`), `collecteur@pharenos.test` validé, nouveau
compte `candidat@pharenos.test` En attente.

## Implementation order
1. Enums, entité, repository, migration, factory, DBML. 2. Géocodeur. 3. DTO, formulaires, service.
4. Voter, contrôleur, templates, menu, traductions. 5. Jeu de démonstration, CDC, ADR 0006.

## Docs to update
- CDC §5 (table `collector_profile`), §7.III.A (code postal, SIRET non modifiable) ; DBML ; ADR 0006.

## Complexity tracking
| Deviation | Why needed | Simpler alternative rejected because |
|---|---|---|
| Colonnes du DBML non créées (validation, paiement) | Rien ne les lit dans ce lot | Colonnes mortes et valeurs par défaut non testées |
