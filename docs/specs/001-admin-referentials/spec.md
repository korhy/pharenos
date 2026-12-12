# 001 — Référentiels d'administration : catégories d'appareils et points de collecte

- Date : 2026-12-12
- Status: Done
- Issue : #4
- Besoin : « Administration minimale (CDC §8, V1) : CRUD admin des catégories d'appareils avec leurs
  tarifs, et des points de collecte. Référentiels nécessaires avant le parcours « nouvelle demande ». »
- Sources : CDC §7.IV (en-tête, E, F), §3 (règles graphiques), §8 (périmètre V1), §9 (géocodage BAN) ;
  DBML `device_category`, `collection_point`, `collection_point_device_category`.

## Changelog
- 2026-12-12 — Création. Clarifications : géocodage par la Base Adresse Nationale dès maintenant ;
  journal des actions d'administration inclus ; désactivation seulement (pas de suppression) tant
  que les appareils et les demandes n'existent pas ; une issue GitHub est créée.
- 2026-12-12 — Plan approuvé (prix de 0,01 € à 10 000 €).
- 2026-12-12 — Questions du plan de tests : une création journalise les valeurs initiales ; un type
  inconnu dans l'URL est ignoré ; un enregistrement sans changement affiche le message de succès.

## User stories

### US-1 — Gérer les catégories d'appareils et leurs tarifs (P1)
- **Goal** : l'administrateur tient à jour les catégories proposées aux particuliers et leur prix.
- **Independent test** : un administrateur crée une catégorie, la modifie, la désactive ; elle
  apparaît dans la liste avec ses nouvelles valeurs.
- **Acceptance**
  1. Given un administrateur connecté, When il ouvre la liste des catégories, Then il voit pour
     chacune le nom, le prix, encombrant (oui/non) et active (oui/non), 10 par page, triées par nom.
  2. Given la liste, When il recherche « ordi », Then seules les catégories dont le nom contient
     « ordi » (sans tenir compte de la casse) sont listées.
  3. Given le formulaire d'ajout, When il saisit un nom, une description, un prix, encombrant et
     active, Then la catégorie est créée, un message de succès s'affiche et il revient à la liste.
  4. Given une catégorie « Ordinateur portable » existante, When il crée ou renomme une autre
     catégorie en « ordinateur portable », Then le formulaire est refusé avec une erreur sur le nom.
  5. Given une catégorie active, When il la modifie en décochant « active », Then elle est listée
     comme inactive et reste modifiable.

### US-2 — Gérer les points de collecte (P1)
- **Goal** : l'administrateur tient à jour les lieux où les collecteurs déposent les appareils.
- **Independent test** : un administrateur crée un point de collecte avec une adresse réelle ; le
  point est enregistré avec sa commune et ses coordonnées.
- **Acceptance**
  1. Given un administrateur connecté, When il ouvre la liste des points de collecte, Then il voit
     pour chacun le nom, le type, la commune et actif (oui/non), 10 par page, triés par nom.
  2. Given la liste, When il recherche un texte, Then seuls les points dont le nom ou la commune le
     contient sont listés ; When il filtre par type, Then seuls les points de ce type sont listés ;
     les deux se combinent.
  3. Given le formulaire d'ajout, When il saisit nom, type, adresse (voie, code postal, commune),
     horaires, au moins une catégorie acceptée et actif, Then l'adresse est géocodée, le point est
     créé avec ses coordonnées, un message de succès s'affiche.
  4. Given une adresse que le service de géocodage ne reconnaît pas, When il enregistre, Then le
     formulaire est refusé avec un message explicite sur l'adresse et rien n'est enregistré.
  5. Given le service de géocodage indisponible, When il enregistre, Then le formulaire est refusé
     avec un message indiquant de réessayer plus tard, et rien n'est enregistré.
  6. Given aucune catégorie cochée, When il enregistre, Then le formulaire est refusé avec une erreur
     sur les catégories acceptées.
  7. Given un point existant, When il modifie l'adresse, Then elle est géocodée à nouveau ; When il
     ne modifie que les horaires, Then aucun nouveau géocodage n'est nécessaire.

### US-3 — Journaliser les actions d'administration (P1)
- **Goal** : savoir qui a changé quoi, et quand, dans les référentiels (CDC §7.IV).
- **Independent test** : après la création puis la modification d'une catégorie, le journal contient
  deux entrées avec l'administrateur, l'action, l'élément visé, les champs modifiés et la date.
- **Acceptance**
  1. Given un administrateur, When il crée une catégorie ou un point de collecte, Then une entrée
     « création » est enregistrée avec son compte, le type et l'identifiant de l'élément, et la date.
  2. Given un administrateur, When il modifie un élément, Then une entrée « modification » est
     enregistrée avec la liste des champs modifiés, leur ancienne et leur nouvelle valeur.
  3. Given un formulaire refusé, When rien n'est enregistré, Then aucune entrée n'est écrite.
  4. Given une modification sans aucun changement, When il enregistre, Then aucune entrée n'est écrite.

### US-4 — Accéder à l'administration (P1)
- **Goal** : seul un administrateur entre dans l'espace administration, depuis le menu.
- **Acceptance**
  1. Given un administrateur, When il ouvre le menu, Then l'entrée « Administration » est visible ;
     elle mène à un espace avec un menu latéral sur bureau (Catégories, Points de collecte).
  2. Given un particulier ou un collecteur, Then l'entrée n'apparaît pas et toute page de
     l'administration lui répond « accès refusé » ; Given un visiteur, Then il est renvoyé à la
     connexion.

## Edge cases
- Nom de catégorie avec espaces en tête ou en fin : comparé et enregistré sans ces espaces.
- Prix saisi en euros avec une virgule (« 12,50 ») : accepté ; stocké au centime près.
- Désactiver une catégorie acceptée par des points de collecte : autorisé ; les points la gardent.
- Catégorie inactive : toujours proposée dans le formulaire d'un point de collecte (signalée inactive).
- Deux points de collecte au même nom : autorisé (le nom n'est pas unique dans le modèle).
- Pages, recherche et filtre combinés : la pagination conserve la recherche et le filtre.
- Type inconnu dans l'URL de la liste des points de collecte : le filtre est ignoré, la liste
  complète (recherche comprise) s'affiche.
- Enregistrement d'une modification sans aucun changement : message de succès habituel, pas
  d'entrée de journal.
- Modification concurrente par deux administrateurs : le dernier enregistrement l'emporte ; chacun
  est journalisé.

## Functional requirements
- **FR-1** L'espace administration (toutes ses pages) est réservé aux administrateurs.
- **FR-2** Liste des catégories : nom, prix, encombrant, active ; recherche par nom ; 10 par page ; tri par nom.
- **FR-3** Une catégorie a un nom (obligatoire, 100 caractères max., unique sans tenir compte de la
  casse ni des espaces de bord), une description (facultative), un prix (obligatoire), encombrant et
  active (oui/non).
- **FR-4** Le prix est saisi en euros et conservé en centimes entiers ; il est strictement positif et
  plafonné à 10 000 €.
- **FR-5** Liste des points de collecte : nom, type, commune, actif ; recherche par nom ou commune ;
  filtre par type ; 10 par page ; tri par nom.
- **FR-6** Un point de collecte a un nom (obligatoire, 150 caractères max.), un type (déchetterie,
  centre de recyclage, point d'apport volontaire), une adresse (voie, code postal à 5 chiffres,
  commune, obligatoires), des horaires (texte libre facultatif, 255 caractères max.), au moins une
  catégorie acceptée, et actif (oui/non).
- **FR-7** L'adresse d'un point de collecte est géocodée à l'enregistrement quand elle est nouvelle
  ou modifiée ; une adresse non reconnue ou un service indisponible refuse l'enregistrement avec un
  message explicite sur l'adresse.
- **FR-8** Ni les catégories ni les points de collecte ne se suppriment dans cette version ; on les
  désactive.
- **FR-9** Chaque création ou modification enregistrée dans l'administration écrit une entrée de
  journal : administrateur, action, type et identifiant de l'élément, champs modifiés (avant/après),
  date. Une création journalise les valeurs initiales (ancienne valeur vide). Pas d'entrée si rien
  n'est enregistré ou si rien n'a changé.
- **FR-10** Chaque enregistrement réussi affiche un message de succès ; chaque refus affiche une
  erreur par champ concerné.
- **FR-11** Le jeu de démonstration contient des catégories (dont une encombrante et une inactive)
  et des points de collecte de chaque type.

## Key entities
- **Catégorie d'appareil** : ce que le particulier déclare (ordinateur portable, lave-linge…), avec
  son prix et son caractère encombrant.
- **Point de collecte** : lieu de dépôt (déchetterie, centre de recyclage, point d'apport), avec son
  adresse localisée, ses horaires et les catégories qu'il accepte.
- **Entrée de journal d'administration** : trace d'une action d'un administrateur sur un élément.

## Success criteria
- Un administrateur crée une catégorie et un point de collecte complets sans quitter
  l'administration, sur mobile comme sur bureau.
- Aucune page de l'administration n'est accessible à un non-administrateur.
- Chaque création ou modification réussie est retrouvable dans le journal.
- Le parcours « nouvelle demande » peut s'appuyer sur les catégories actives et leurs prix.

## Assumptions / out of scope
- **Hypothèses** : le prix est strictement positif, plafonné à 10 000 € (le CDC ne fixe ni minimum
  ni maximum) ; le code postal est français à 5 chiffres ; les horaires sont un texte libre (modèle
  de données).
- **Hors périmètre (V1)** : suppression et colonne « nombre d'appareils liés » (arrivent avec les
  appareils des demandes) ; import en masse et carte (post-V1, CDC §8) ; écran de consultation du
  journal (le CDC ne le décrit pas) ; tableau de bord ; journalisation des autres écrans
  d'administration (le mécanisme sera réutilisé par eux).
