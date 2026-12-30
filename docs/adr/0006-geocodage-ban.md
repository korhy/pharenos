# 0006. Géocodage par la Base Adresse Nationale (Géoplateforme IGN)

- Statut : Accepté
- Date : 2026-12-12

## Contexte
Les points de collecte (CDC §7.IV F), puis les adresses des demandes et la commune de départ des
collecteurs (§7.I, §7.III) doivent être géocodés à l'enregistrement : la recherche par distance
(§7.III B, dépôt §7.III D) en dépend. Une adresse non reconnue est refusée avec un message explicite.
Le CDC §9 impose le service de la Base Adresse Nationale, appelé côté serveur via HttpClient, derrière
une interface pour pouvoir en changer.

## Décision
- Interface `App\Geo\Geocoder` : `geocode(voie, code postal, commune): GeoPoint`, qui lève
  `AddressNotFound` (adresse non reconnue) ou `GeocodingUnavailable` (service injoignable).
- Implémentation `BanGeocoder` sur l'API de géocodage de la **Géoplateforme IGN**
  (`https://data.geopf.fr/geocodage/search`), successeur officiel de `api-adresse.data.gouv.fr`.
  Client HTTP dédié, URL dans `GEOCODER_BASE_URI`, délai de 5 s.
- Un résultat n'est retenu que s'il est de type `housenumber` ou `street`, avec un score ≥ 0,6 et le
  même code postal que la saisie ; sinon l'adresse est refusée.
- La commune de départ d'un collecteur passe par `geocodeCity(code postal, commune)` (ajout du
  2026-12-30) : résultat de type `municipality`, score ≥ 0,6. Le code postal filtre la recherche mais
  celui du résultat n'est pas comparé, car une commune peut en avoir plusieurs.
- Les coordonnées sont stockées en `DECIMAL(10,7)` et manipulées via le value object `GeoPoint`.
- En test (PHPUnit et Playwright), un `InMemoryGeocoder` remplace l'implémentation : aucun test ne
  dépend du réseau. `BanGeocoder` est testé avec un `MockHttpClient`.

## Alternatives écartées
- **Saisie manuelle des coordonnées** : source d'erreurs, inutilisable pour les particuliers.
- **Nominatim (OpenStreetMap)** : politique d'usage restrictive (1 requête/s, pas d'usage intensif
  sans instance propre), moins précis sur les adresses françaises.
- **Google / Mapbox** : payants, clé à gérer, données envoyées à un tiers hors UE.
- **Géocodage côté navigateur** : le résultat ne serait pas fiable (coordonnées falsifiables).

## Conséquences
- Service public gratuit, sans clé ; limite de débit par IP (50 requêtes/s) très au-dessus du besoin.
- Une indisponibilité de l'API bloque l'enregistrement d'une adresse (message « réessayez plus
  tard ») ; les données déjà enregistrées ne sont pas touchées.
- France uniquement, ce qui correspond au périmètre.
- L'autocomplétion d'adresse (CDC §9) réutilisera le même client lorsqu'elle sera ajoutée.
