# Pharenos — Cahier des charges

Dernière mise à jour : 30 décembre 2026

## 1. Objectifs du projet

Pharenos met en relation des particuliers qui veulent se débarrasser d'appareils électroniques avec des collecteurs tiers qui viennent les chercher à domicile et les déposent en déchetterie ou en centre de recyclage à proximité.

Le particulier publie une demande de ramassage en quelques minutes : appareils concernés, photos, adresse, créneaux de disponibilité. Les collecteurs voient les demandes autour d'eux, en acceptent une, récupèrent les appareils puis prouvent leur dépôt dans un point de collecte référencé. Chaque étape est tracée, du dépôt de la demande à la clôture.

Le service est payant pour le particulier, qui règle en ligne à la publication. Le montant est partagé entre le collecteur et la plateforme ; le collecteur n'est rémunéré qu'une fois le dépôt prouvé.

La plateforme vise trois résultats :

- **Simplifier le geste de tri** pour les particuliers sans véhicule, à mobilité réduite ou sans point de collecte proche.
- **Garantir la traçabilité** : on sait qui a pris quoi, quand, et où l'appareil a été déposé.
- **Protéger les utilisateurs** : l'adresse exacte et le téléphone ne sont révélés qu'au collecteur qui a accepté la demande.

La V1 est une application web responsive, pensée mobile d'abord : le collecteur l'utilise sur le terrain depuis son téléphone.

## 2. Organisation du projet

La première mise en production est visée le lundi 4 janvier 2027. L'application mise en ligne est une démonstration : les paiements passent par Stripe en mode test, aucun argent réel ne circule. Ce délai impose un périmètre réduit pour la première version, décrit en section 8.

Méthode de travail :

- Backlog et suivi des bugs dans GitHub Issues, regroupés par jalon (section 8).
- Une branche par ticket et une pull request, fusionnée seulement si la CI est verte.
- Déploiement en production automatisé dès la première semaine, pour livrer tôt et souvent.
- Une fonctionnalité est terminée quand elle est testée et déployée ; les parcours qui touchent au paiement ont un test automatisé.
- Les décisions d'architecture structurantes sont consignées dans le dépôt sous forme d'ADR (`docs/adr`).

## 3. Arborescence

Le site s'organise en quatre espaces, un par profil ; chaque pavé est une entrée de menu.

```mermaid
flowchart LR
  subgraph public["Espace non connecté · sans compte"]
    direction TB
    p1[Accueil]
    p2[Inscription]
    p3[Connexion]
    p4[Mot de passe oublié]
  end
  subgraph particulier["Espace particulier · tout compte connecté"]
    direction TB
    u1[Nouvelle demande]
    u2[Mes demandes]
    u3[Mes adresses]
    u4[Mon compte]
    u5[Devenir collecteur]
    u6[Déconnexion]
  end
  subgraph collecteur["Espace collecteur · en plus, pour un collecteur validé"]
    direction TB
    c1[Demandes à proximité]
    c2[Mes collectes]
    c3[Points de collecte]
    c4[Mon profil collecteur]
  end
  subgraph admin["Espace administration · administrateurs uniquement"]
    direction TB
    a1[Tableau de bord]
    a2[Utilisateurs]
    a3[Collecteurs à valider]
    a4[Demandes]
    a5[Catégories d'appareils]
    a6[Points de collecte]
    a7[Signalements]
  end
```

Un collecteur validé garde l'espace particulier et voit en plus l'espace collecteur. Les pages de détail (détail d'une demande, fiche d'un utilisateur) s'ouvrent depuis les listes et n'ont pas d'entrée de menu.

## 4. Wireframe, maquettage et spécifications graphiques

Les maquettes sont réalisées sur Figma et font référence pour l'intégration : [Pharenos — Maquettes](https://www.figma.com/design/IB5yYuLvuuqoe8WRBBlmDx), 64 écrans.

| Rangée du fichier | Format | Écrans | Contenu |
| --- | --- | --- | --- |
| Pages communes | Mobile 390 px, accueil aussi en bureau | 11 | Accueil public, connexion, inscription, vérification de l'email, mot de passe oublié et nouveau mot de passe, états d'erreur, gabarit de page légale |
| Espace particulier | Mobile 390 px | 20 | Nouvelle demande en trois étapes, retours de paiement, mes demandes, détail d'une demande dans chaque statut, mes adresses, mon compte, états vides |
| Espace collecteur | Mobile 390 px | 17 | Devenir collecteur, demandes à proximité, détail à chaque étape, déclaration du dépôt, mes collectes, points de collecte, états vides |
| Administration | Bureau 1280 px | 11 | Tableau de bord, utilisateurs, collecteurs à valider, demandes, catégories et tarifs, points de collecte, signalements, avec leurs fiches |
| Espaces connectés en bureau | Bureau 1280 px | 5 | Mes demandes, nouvelle demande, détail d'une demande, demandes à proximité, détail d'une collecte |

Les données affichées (noms, adresses, prix, répartition du paiement) sont fictives et ne valent pas spécification.

### Règles graphiques

- Les écrans sont conçus mobile d'abord (390 px). Sur bureau (1280 px), la barre de navigation basse est remplacée par une barre en haut de page ; l'administration utilise un menu latéral.
- Le fichier contient sept composants locaux : Button (Primary, Outline, Destructive), Input, Badge et deux barres de navigation. À l'intégration, ils correspondent aux composants du kit shadcn de Symfony UX Toolkit, qui fournit aussi Card, Dialog, Table et Pagination.
- La police est Inter. Le thème est clair uniquement ; le thème sombre est un bonus.
- Le texte des boutons principaux est vert très foncé et non blanc : sur la couleur principale, le blanc n'atteint pas le contraste AA.
- Accessibilité : contrastes AA, navigation complète au clavier, libellés de formulaire explicites, cibles tactiles de 44 px minimum. Le référentiel visé est le RGAA.
- Chaque statut a une couleur fixe dans tous les espaces : vert pour Acceptée, Collectée et Déposée, neutre pour Publiée et Clôturée, ambre pour Expirée, Annulée et En attente.

### Jetons de couleur

Les douze couleurs sont des variables Figma (collection « Pharenos »), à reprendre sous les mêmes noms dans le thème Tailwind 4 (`@theme`).

| Variable | Valeur | Usage |
| --- | --- | --- |
| `bg` | \#FFFFFF | Fond des pages et des cartes |
| `fg` | \#18181B | Texte principal |
| `muted` | \#F4F4F5 | Fonds secondaires, en-têtes de tableau |
| `muted-fg` | \#71717A | Texte secondaire, icônes discrètes |
| `border` | \#E4E4E7 | Bordures et séparateurs |
| `primary` | \#7D9C65 | Boutons principaux, éléments actifs |
| `primary-fg` | \#17210F | Texte sur la couleur principale |
| `primary-soft` | \#EEF3EA | Fonds mis en avant, badges positifs |
| `primary-strong` | \#4F6B3C | Liens, textes et icônes verts sur fond clair |
| `destructive` | \#B93636 | Actions destructrices, erreurs |
| `warning` | \#B45309 | Texte des alertes et des badges d'attente |
| `warning-soft` | \#FEF3C7 | Fond des alertes et des badges d'attente |

### Hors maquettes

Ne sont pas maquettés : le format tablette, la version bureau des écrans connectés autres que les cinq listés (ils s'en déduisent), les emails transactionnels et le prototype cliquable. Le logo est provisoire : un « P » dans un carré vert à côté du nom.

## 5. Modèle logique de données

Le modèle complet (types, index, relations) est dans [`modele-de-donnees.dbml`](modele-de-donnees.dbml), à ouvrir dans dbdiagram.io ou drawDB pour obtenir le schéma.

Le modèle tourne autour de la demande de ramassage (`pickup_request`), reliée à son demandeur, à son collecteur, à ses appareils et au point de collecte où ils sont déposés.

| Table | Champs principaux | Relations |
| --- | --- | --- |
| `user` | id, email (unique), password, roles (json), first_name, last_name, phone, is_verified, status, created_at, last_login_at | 1-1 `collector_profile`, 1-N `address`, 1-N `pickup_request` |
| `collector_profile` | id, status (en attente / validé / refusé), vehicle_type, radius_km, base_postal_code, base_city, base_latitude, base_longitude, applied_at, charter_accepted_at, validated_at, rejection_reason | N-1 `user` (unique), N-1 `user` (validé par) |
| `address` | id, label, street, postal_code, city, latitude, longitude, access_info | N-1 `user` |
| `device_category` | id, name (unique), description, is_bulky, is_active | 1-N `pickup_item`, N-N `collection_point` |
| `collection_point` | id, name, type (déchetterie / centre de recyclage / point d'apport), street, postal_code, city, latitude, longitude, opening_hours, source, is_active | N-N `device_category` |
| `pickup_request` | id, reference (unique), status, comment, handover_code (haché), deposit_proof_file, created_at, accepted_at, collected_at, deposited_at, closed_at, cancelled_at, cancel_reason | N-1 `user` (demandeur), N-1 `user` (collecteur, nul tant que non acceptée), N-1 `address`, N-1 `collection_point` (nul avant dépôt) |
| `pickup_item` | id, label, quantity, condition (fonctionnel / hors service), photo_file | N-1 `pickup_request`, N-1 `device_category` |
| `availability_slot` | id, start_at, end_at, is_selected | N-1 `pickup_request` |
| `status_history` | id, from_status, to_status, created_at | N-1 `pickup_request`, N-1 `user` (auteur) |
| `report` | id, reason, description, status, created_at, resolved_at | N-1 `pickup_request`, N-1 `user` (auteur), N-1 `user` (traité par) |

Ajouts liés au paiement :

| Table | Champs ajoutés ou nouveaux | Relations |
| --- | --- | --- |
| `payment` (nouvelle) | id, amount_cents, platform_fee_cents, collector_amount_cents, currency, status (en attente / payé / versé / remboursé), checkout_session_id, payment_intent_id, transfer_id, refund_id, paid_at, transferred_at, refunded_at, refund_requested_at, refund_failed_at | 1-1 `pickup_request` |
| `collector_profile` | siret, payment_account_id, payouts_enabled |  |
| `device_category` | price_cents |  |
| `pickup_item` | unit_price_cents (prix figé au lancement du paiement) |  |

Les montants sont des entiers en centimes. La commission de la plateforme est de 20 % du total, arrondie à l’inférieur au centime ; le reste revient au collecteur. Le prix et la répartition sont figés dans `payment` au moment du paiement : un changement de tarif ou de commission ne modifie jamais une demande déjà payée.

Règles de modélisation :

- Un utilisateur a un seul compte ; le profil collecteur est une extension optionnelle du compte, soumise à validation.
- L'adresse d'une demande est copiée dans la demande au moment de la publication : modifier ou supprimer une adresse du carnet ne change pas les demandes passées.
- Les coordonnées sont stockées en `DECIMAL(10,7)`. La recherche par rayon combine un filtre par boîte englobante sur index et un calcul de distance (`ST_Distance_Sphere`).
- Le statut de la demande est une énumération PHP ; toute transition passe par le composant Workflow et écrit une ligne dans `status_history`.
- Les suppressions de comptes sont des anonymisations : les demandes clôturées restent pour les statistiques, sans donnée personnelle.
- Le schéma est versionné avec Doctrine Migrations ; aucune modification manuelle de la base.

## 6. Rôles de la plateforme

La plateforme distingue quatre profils : le visiteur, le particulier, le collecteur et l'administrateur.

| Profil | Rôle technique | Ce qu'il peut faire |
| --- | --- | --- |
| Visiteur | aucun (non connecté) | Consulter les pages publiques, s'inscrire, se connecter |
| Particulier | `ROLE_USER` | Publier des demandes de ramassage, les suivre, les annuler, confirmer la remise et signaler un problème |
| Collecteur | `ROLE_COLLECTOR` | Tout ce que fait un particulier, plus : consulter les demandes à proximité, en accepter, les collecter et prouver le dépôt |
| Administrateur | `ROLE_ADMIN` | Valider les collecteurs, modérer les demandes, traiter les signalements, gérer les référentiels |

Définition des rôles :

- Tout inscrit est particulier. Il devient collecteur en complétant un profil collecteur, actif seulement après validation par un administrateur. Le collecteur est un indépendant : il déclare un numéro SIRET et dispose d'un compte de paiement vérifié pour recevoir sa rémunération.
- Une demande appartient à un seul particulier et n'est prise en charge que par un seul collecteur à la fois.
- Un collecteur ne peut pas accepter sa propre demande.
- Tant qu'une demande n'est pas acceptée, les collecteurs n'en voient que la commune, la distance approximative et le contenu. L'adresse exacte, les informations d'accès et le téléphone ne sont visibles que du collecteur qui l'a acceptée, et seulement jusqu'à la clôture.
- Les comptes administrateur sont créés en ligne de commande ou par un autre administrateur, jamais par inscription publique.
- Chaque contrôle d'accès à une demande passe par un Voter Symfony (`PickupRequestVoter`) : le rôle seul ne suffit pas, on vérifie le lien entre l'utilisateur et la demande.

## 7. Spécifications fonctionnelles

Règles valables pour tous les écrans : les listes sont paginées par 10 éléments, les formulaires sont validés côté serveur avec un message d'erreur par champ, et toute suppression demande une confirmation.

### Cycle de vie d'une demande

Une demande suit un parcours unique, de la publication à la clôture ; chaque transition est déclenchée par un acteur précis.

```mermaid
stateDiagram-v2
  state "Publiée" as publiee
  state "Acceptée" as acceptee
  state "Collectée" as collectee
  state "Déposée" as deposee
  state "Clôturée" as cloturee
  state "Annulée" as annulee
  state "Expirée" as expiree
  [*] --> publiee: paiement confirmé
  publiee --> acceptee: un collecteur accepte
  acceptee --> publiee: désistement du collecteur
  acceptee --> collectee: code de remise saisi
  collectee --> deposee: dépôt déclaré, photo de preuve
  deposee --> cloturee: confirmation ou 7 jours
  publiee --> expiree: 30 jours sans collecteur
  publiee --> annulee: annulation avant la collecte
  acceptee --> annulee: annulation avant la collecte
  cloturee --> [*]
  annulee --> [*]
  expiree --> [*]
```

| Statut | Déclencheur | Effet |
| --- | --- | --- |
| Publiée | Le particulier valide sa demande et le paiement est confirmé | Visible des collecteurs validés dont le rayon couvre l'adresse |
| Acceptée | Un collecteur accepte et choisit un créneau | Adresse exacte et téléphone révélés au collecteur ; code de remise à 4 chiffres affiché au particulier |
| Collectée | Le collecteur saisit le code de remise donné par le particulier | La demande ne peut plus être annulée |
| Déposée | Le collecteur choisit le point de collecte et joint une photo de preuve | Le particulier est invité à confirmer |
| Clôturée | Le particulier confirme, ou 7 jours passent sans réaction | Rémunération versée au collecteur ; données de contact masquées |
| Annulée | Le particulier annule avant la collecte, avec un motif | Le particulier est remboursé ; le collecteur éventuel est prévenu |
| Expirée | Aucune acceptation 30 jours après publication | Le particulier est remboursé et peut republier |

Cas particuliers :

- Un collecteur peut se désister avant la collecte : la demande redevient Publiée et le particulier est prévenu.
- Si deux collecteurs acceptent en même temps, seul le premier l'emporte (verrou en base) ; le second voit un message clair.
- Un signalement peut être ouvert par l'une ou l'autre partie à partir du statut Acceptée ; il ne change pas le statut mais bloque la clôture automatique.
- Chaque changement de statut envoie un email à l'autre partie.

### I. Pages communes

#### A. Menu principal

Le menu reprend l'arborescence de la section 3 et s'adapte au profil connecté. L'entrée Collectes n'apparaît que pour un collecteur validé, l'entrée Administration que pour un administrateur. Sur mobile, le menu devient une barre de navigation basse.

#### B. Accueil public

La page présente le service en trois étapes, les types d'appareils acceptés et deux appels à l'action : « Faire enlever un appareil » et « Devenir collecteur ». Elle renvoie vers les pages Comment ça marche et FAQ.

Sur toutes les pages, un pied de page mène aux mentions légales, aux conditions d'utilisation, à la politique de confidentialité, à la page Accessibilité et au plan du site. Un bandeau annonce que le site est une démonstration, sans paiement ni collecte réels.

#### C. Inscription

Le formulaire demande :

- Prénom et nom (obligatoires)
- Adresse email (obligatoire, unique)
- Mot de passe et confirmation (obligatoires) : 12 caractères minimum, refus des mots de passe présents dans des fuites connues
- Acceptation des conditions d'utilisation (obligatoire), lisibles avec la politique de confidentialité depuis le formulaire

Un email de vérification est envoyé ; le compte ne peut ni publier ni accepter de demande tant que l'adresse n'est pas vérifiée.

#### D. Connexion

La connexion se fait par email et mot de passe, avec une option « Se souvenir de moi ». Le message d'erreur est identique que l'email existe ou non. Après 5 échecs en 15 minutes, les tentatives sont temporairement bloquées.

#### E. Mot de passe oublié

L'utilisateur saisit son email et reçoit un lien de réinitialisation à usage unique, valable 1 heure. La page affiche le même message de confirmation que l'email soit connu ou non.

### II. Espace particulier

#### A. Nouvelle demande

Cette page permet de publier une demande de ramassage. Le formulaire se déroule en trois étapes.

Étape 1, les appareils (au moins un) :

- Catégorie (obligatoire)
- Désignation libre, par exemple « Téléviseur 42 pouces » (obligatoire)
- Quantité (obligatoire, 1 par défaut)
- État : fonctionnel ou hors service (obligatoire)
- Photo (facultative, JPEG, PNG ou WebP, 5 Mo maximum)

Étape 2, le lieu et les disponibilités :

- Adresse : choisie dans le carnet ou saisie avec autocomplétion (obligatoire)
- Informations d'accès : étage, digicode, ascenseur (facultatif)
- Créneaux de disponibilité : de 1 à 5 créneaux dans les 30 jours à venir (obligatoire)
- Téléphone (facultatif, révélé seulement après acceptation)
- Commentaire (facultatif)

Étape 3, le récapitulatif : l'utilisateur relit, coche qu'il a effacé ses données personnelles des appareils concernés (téléphones, ordinateurs, disques), puis publie.

À la publication, la demande reçoit une référence unique, passe au statut Publiée et la date est enregistrée. Un particulier a au maximum 5 demandes ouvertes en même temps.

Paiement : le récapitulatif affiche le prix total, calculé à partir des catégories et des quantités. Le particulier paie par carte sur la page de paiement hébergée par le prestataire. La demande n'est publiée qu'à la confirmation du paiement reçue côté serveur ; si le paiement échoue ou est abandonné, elle reste en brouillon et peut être reprise. Un reçu est envoyé par email.

Remboursement : intégral et automatique si la demande est annulée avant la collecte ou si elle expire. Après la collecte, un remboursement passe par un signalement et une décision de l'administrateur.

Le détail de la demande affiche « Remboursement en cours » jusqu'à la confirmation du prestataire, puis le montant et la date ; le particulier reçoit alors un email. Si le prestataire est indisponible, le remboursement est repris automatiquement (7 fois, sur une quinzaine d'heures). S'il est refusé ou si les reprises sont épuisées, le détail l'indique avec l'adresse de contact, et un email d'alerte sans donnée personnelle part à cette adresse : le remboursement est alors refait à la main dans Stripe.

L'annulation demande un motif (255 caractères au plus). Le collecteur éventuel reçoit un email avec la référence et la commune, sans le motif.

#### B. Mes demandes

Cette page liste les demandes du particulier, les plus récentes en premier. Filtres : statut, date de création, catégorie d'appareil.

Le tableau affiche :

- La référence
- La date de création
- Le nombre d'appareils et leurs catégories
- La commune
- Le statut
- Un lien vers le détail

#### C. Détail d'une demande

Cette page affiche le suivi complet d'une demande :

- La référence, la date de création et le statut, avec la frise des étapes franchies
- Les appareils et leurs photos
- L'adresse, les créneaux proposés et le créneau retenu
- Le prénom du collecteur une fois la demande acceptée
- Le code de remise, à communiquer au collecteur au moment de l'enlèvement
- Le point de collecte et la photo de preuve une fois le dépôt effectué

Actions selon le statut : modifier (Publiée uniquement), annuler avec motif (avant Collectée), confirmer la bonne fin (Déposée), republier (Expirée), signaler un problème (à partir d'Acceptée).

#### D. Mes adresses

Le particulier gère un carnet d'adresses : ajout, modification, suppression. Chaque adresse est géocodée à l'enregistrement ; une adresse non reconnue est refusée avec un message explicite.

#### E. Mon compte

L'utilisateur modifie son prénom, son nom, son téléphone et son mot de passe (mot de passe actuel, nouveau, confirmation). Changer d'email déclenche une nouvelle vérification. La page permet aussi d'exporter ses données et de supprimer son compte ; la suppression est refusée tant qu'une demande est en cours.

### III. Espace collecteur

#### A. Devenir collecteur

Tout particulier dont l'adresse email est vérifiée peut demander à devenir collecteur en renseignant :

- Commune de départ et son code postal, géocodés (obligatoires)
- Rayon d'intervention : 5, 10, 20 ou 50 km (obligatoire)
- Type de véhicule : vélo cargo, voiture, utilitaire (obligatoire)
- Acceptation de la charte du collecteur (obligatoire)

Le candidat renseigne aussi son numéro SIRET (obligatoire, format et clé de contrôle vérifiés, un seul compte par SIRET, modifiable seulement après un refus) puis crée son compte de paiement via le parcours hébergé par le prestataire, qui vérifie son identité et son compte bancaire. La plateforme ne stocke ni pièce d'identité ni IBAN.

La page Mon profil collecteur affiche l'état de ce compte : à créer, à compléter (inscription inachevée, ou informations redemandées par le prestataire) ou prêt. Un compte prêt donne accès à l'espace du collecteur chez le prestataire. Cet état ne change que sur un webhook signé.

La charte fixe aussi des engagements que l'application ne contrôle pas : déposer les appareils dans les 7 jours après l'enlèvement, ne pas les vendre, les donner ni les garder, et ne demander aucun supplément. Le collecteur peut refuser sur place un appareil dangereux ou non conforme à la description. Pharenos lui demande sa version des faits avant de trancher un signalement qui le concerne.

Le profil passe au statut En attente. Un administrateur le valide ou le refuse avec un motif ; le demandeur est prévenu par email. Un profil ne peut être validé que si son compte de paiement est apte à recevoir des versements.

Le candidat refusé lit le motif sur sa page et peut corriger puis renvoyer sa candidature, SIRET compris, en acceptant de nouveau la charte : elle repasse En attente avec une nouvelle date de candidature, et le compte de paiement est conservé. Un collecteur validé dont le compte de paiement n'est plus prêt garde son statut et son accès ; sa page lui demande de compléter ce compte.

#### B. Demandes à proximité

Cette page liste les demandes Publiées situées dans le rayon du collecteur, en liste et sur une carte. Filtres : distance, catégorie d'appareil, appareils encombrants ou non, date de créneau.

Pour chaque demande, on affiche :

- La commune et la distance arrondie au kilomètre
- Le nombre d'appareils et leurs catégories
- Le prochain créneau disponible
- Un lien vers le détail

Sur la carte, la position est volontairement imprécise (centre de la commune ou décalage aléatoire de quelques centaines de mètres).

#### C. Détail d'une demande

Avant acceptation, le collecteur voit les appareils, les photos, la commune, la distance et les créneaux. Il accepte en choisissant un créneau.

Après acceptation, il voit en plus l'adresse exacte, les informations d'accès, le téléphone s'il est renseigné, et un lien d'itinéraire. Les actions suivent le cycle de vie :

1.  Confirmer l'enlèvement en saisissant le code de remise. Après 5 codes erronés, la saisie est bloquée et un signalement est ouvert.
2.  Déclarer le dépôt : choix du point de collecte parmi ceux qui acceptent les catégories concernées, triés par distance, et photo de preuve obligatoire.
3.  Se désister avec motif, tant que l'enlèvement n'est pas confirmé.

Un collecteur a au maximum 3 demandes acceptées et non déposées en même temps.

#### D. Mes collectes

Cette page liste les demandes prises en charge par le collecteur, avec deux onglets : en cours et terminées. Filtres : statut, date. Le tableau affiche la référence, la commune, le créneau retenu, le statut, la rémunération avec son état (en attente ou versée) et un lien vers le détail.

Rémunération : avant d'accepter une demande, le collecteur voit le montant qu'il touchera. Le versement est déclenché à la clôture, donc après le dépôt prouvé et la confirmation du particulier ou 7 jours sans réaction. Un signalement ouvert suspend le versement jusqu'à la décision de l'administrateur. La page affiche le total versé et le total en attente.

#### E. Points de collecte

Cette page affiche, en liste et sur une carte, les points de collecte actifs autour du collecteur. Pour chacun : nom, type, adresse, horaires, catégories acceptées, distance.

#### F. Mon profil collecteur

Le collecteur modifie sa commune de départ, son rayon et son véhicule. Il peut se mettre en pause : il ne voit alors plus de nouvelles demandes mais termine celles en cours.

### IV. Espace administration

Cet espace est réservé aux administrateurs. Dans chaque liste, un bouton permet d'ajouter un élément et un autre d'accéder à sa modification. Chaque action d'administration est journalisée (qui, quoi, quand).

#### A. Tableau de bord

La page d'accueil affiche les compteurs utiles au quotidien : collecteurs en attente de validation, signalements ouverts, demandes publiées depuis plus de 7 jours sans collecteur, demandes déposées en attente de confirmation.

#### B. Utilisateurs

Liste : nom, prénom, email, profils, statut, date d'inscription. Recherche par nom, prénom ou email ; filtre par profil et par statut.

Fiche : consultation des informations et de l'historique des demandes. L'administrateur peut suspendre ou réactiver un compte, avec un motif. Un compte suspendu ne peut plus se connecter.

Suppression : elle anonymise le compte. Elle est impossible tant qu'une demande est en cours.

#### C. Collecteurs à valider

Liste des profils collecteur En attente, les plus anciens en premier. La fiche affiche les informations déclarées. L'administrateur valide ou refuse avec un motif obligatoire en cas de refus. Il peut aussi retirer une validation déjà accordée, avec un motif obligatoire : le profil passe à Refusé, l'accès collecteur est coupé et le collecteur reçoit le motif par email. Chaque décision (validation, refus, retrait) est journalisée ; la première compte, une seconde sur la même candidature est signalée comme déjà traitée.

#### D. Demandes

Liste de toutes les demandes. Filtres : statut, période, commune, catégorie. Recherche par référence.

Fiche : toutes les informations de la demande et son historique de statuts. L'administrateur peut annuler une demande ou la retirer à son collecteur, avec un motif ; les deux parties sont prévenues. L'annulation et le remboursement par l'administrateur font l'objet d'un lot à part.

La fiche affiche aussi le paiement : montant, part du collecteur, commission, état, dates. L'administrateur peut rembourser le particulier, en tout ou partie, et débloquer ou annuler le versement au collecteur après un signalement.

#### E. Catégories d'appareils

Liste : nom, encombrant (oui/non), active (oui/non), nombre d'appareils liés. Recherche par nom.

Ajout et modification : nom (unique, obligatoire), description, encombrant, active.

Suppression : impossible si des appareils y sont liés ; on désactive alors la catégorie.

#### F. Points de collecte

Liste : nom, type, commune, actif (oui/non). Recherche par nom ou commune ; filtre par type.

Ajout et modification : nom, type, adresse géocodée, horaires, catégories acceptées (au moins une), actif. Les points peuvent aussi être importés en masse depuis un fichier CSV ou une source ouverte, par une commande console.

Suppression : impossible si des demandes y ont été déposées ; on désactive alors le point.

#### G. Signalements

Liste : référence de la demande, auteur, motif, statut (ouvert, en cours, résolu), date. Filtre par statut.

Fiche : description, demande concernée, historique. L'administrateur ajoute une note interne, change le statut, et peut suspendre un compte ou clôturer la demande depuis cette fiche.

## 8. Livrables

La V1 est livrée quand l'application tourne en préproduction, CI verte, avec ses deux parcours clés couverts par des tests de bout en bout. La première mise en production est visée le lundi 04/01/2027, avec le périmètre réduit décrit plus bas. C'est une application de démonstration : Stripe reste en mode test, et le site l'annonce clairement aux visiteurs.

Le site est adapté aux formats téléphone, tablette et bureau.

| Livrable | Contenu attendu |
| --- | --- |
| Dépôt GitHub | Code source, historique propre, protections de branche sur `main` |
| Application en préproduction | Environnement accessible à l'équipe, avec un jeu de données de démonstration |
| Jeu d'essai | Fixtures rejouables : comptes de chaque profil, demandes dans chaque statut, catégories, points de collecte |
| Tests automatisés | PHPUnit (unitaires et fonctionnels) et Playwright sur les parcours « publier une demande » et « accepter, collecter, déposer » |
| Documentation technique | README d'installation en une commande, schéma d'architecture, ADR, description du workflow des demandes, procédure de déploiement |
| Guide utilisateur | Un guide par profil : particulier, collecteur, administrateur |
| Documents légaux | Mentions légales, conditions d'utilisation, politique de confidentialité, accessibilité, plan du site, charte du collecteur |
| Registre RGPD | Traitements, durées de conservation, procédure d'export et de suppression |

### Périmètre de la première mise en production

Le délai ne couvre pas toute la section 7 : la première version livre le parcours payé de bout en bout, et reporte le reste.

| Dans la première version | Reporté après la mise en production |
| --- | --- |
| Inscription, vérification d'email, connexion, mot de passe oublié | Carnet d'adresses (l'adresse est saisie dans la demande) |
| Nouvelle demande, paiement, mes demandes, détail, annulation avec remboursement | Carte des demandes et des points de collecte (liste triée par distance seulement) |
| Profil collecteur avec SIRET et compte de paiement | Formulaire de signalement (une adresse email de contact le remplace) |
| Demandes à proximité en liste, acceptation, code de remise, dépôt avec photo | Tableau de bord d'administration, filtres avancés, import en masse |
| Clôture, versement au collecteur, expiration à 30 jours | Export des données en libre-service (traité sur demande par email) |
| Administration minimale : valider les collecteurs, catégories et tarifs, points de collecte, remboursement | Mise en pause du collecteur, désistement en libre-service |
| Pages légales, emails de changement de statut | Guides utilisateur détaillés, thème Figma |
|  | Modification d'une demande publiée |
|  | Suppression des catégories et des points de collecte, et colonne « appareils liés » (désactivation seulement d'ici là, jusqu'à l'arrivée des demandes) |

Plan initial, sur 14 jours :

1.  Jours 1 et 2 : socle (projet, CI, déploiement automatisé, authentification, kit shadcn) et ouverture du compte de paiement plateforme.
2.  Jours 3 à 5 : parcours particulier (demande, paiement, mes demandes, détail, annulation et remboursement).
3.  Jours 6 à 9 : parcours collecteur (profil et compte de paiement, liste à proximité, acceptation, code de remise, dépôt avec preuve).
4.  Jours 10 et 11 : clôture, versement, expiration, emails, administration minimale.
5.  Jours 12 à 14 : tests des parcours, pages légales, mise en production, recette avec un paiement de bout en bout (carte de test Stripe).

## 9. Contraintes techniques

L'application est un monolithe Symfony rendu côté serveur, sur les dernières versions stables de chaque brique au démarrage du développement.

### Stack imposée

| Domaine | Technologies | Version cible et remarques |
| --- | --- | --- |
| Back-end | PHP, Symfony, Doctrine ORM | PHP 8.5 et Symfony 8.2 (montée depuis 8.1 le 14/12/2026). PHP 8.6 est sorti le 19/11/2026 : passer à PHP 8.6 quand toutes les dépendances la supportent. Doctrine ORM 3 avec attributs. |
| Base de données | MySQL ou MariaDB | Choisir un seul moteur, identique en développement, CI et production. Encodage `utf8mb4`. |
| Front-end | Twig, Tailwind 4, Stimulus, Turbo | Turbo Drive partout, Turbo Frames pour les filtres et la pagination, Turbo Streams pour les mises à jour de statut. |
| Composants UI | Symfony UX Toolkit, kit shadcn | Composants installés à la demande (`ux:install <composant> --kit=shadcn`) et versionnés dans le dépôt. |
| Build | Webpack Encore | Tailwind 4 branché via PostCSS (`@tailwindcss/postcss`). |
| Qualité | PHP-CS-Fixer (@Symfony), Twig-CS-Fixer, ESLint, Prettier | Exécutés en local par un hook de pre-commit et en CI. |
| Tests | PHPUnit, dama/doctrine-test-bundle, Faker, Playwright | Base de test isolée par transaction ; Playwright sur une application construite comme en production. |
| CI | GitHub Actions | Linters, PHPUnit et Playwright à chaque push ; fusion bloquée si un job échoue. |

Symfony 8.2 n'est maintenue que jusqu'en juillet 2027 (passage à 8.3 à sa sortie en mai 2027) : les versions non LTS imposent une montée de version mineure tous les six mois, à prévoir dans le planning.

Sources des versions : [calendrier Symfony](https://versionlog.com/symfony/), [calendrier PHP 8.6](https://php.watch/versions/8.6/releases), [kit shadcn de UX Toolkit](https://ux.symfony.com/toolkit/kits/shadcn).

### Briques complémentaires proposées

| Besoin | Proposition |
| --- | --- |
| Cycle de vie des demandes | Composant Symfony Workflow (machine à états), transitions protégées par des gardes |
| Authentification | Symfony Security, `symfonycasts/verify-email-bundle`, `symfonycasts/reset-password-bundle`, limitation des tentatives de connexion |
| Emails et tâches différées | Symfony Mailer et Messenger (transport Doctrine) ; Symfony Scheduler pour l'expiration à 30 jours et la clôture automatique à 7 jours |
| Géocodage et autocomplétion d'adresse | Service de géocodage de la Base Adresse Nationale, appelé côté serveur via HttpClient, derrière une interface pour pouvoir en changer |
| Cartes | Symfony UX Map avec Leaflet et un fond OpenStreetMap |
| Envoi de photos | VichUploaderBundle et Flysystem (disque local puis stockage objet), miniatures avec LiipImagineBundle |
| Jeu d'essai | DoctrineFixturesBundle et Zenstruck Foundry (fabriques basées sur Faker) |
| Analyse statique | PHPStan avec les extensions Symfony et Doctrine, niveau élevé dès le départ |
| Environnement de développement | Docker Compose : PHP, base de données, Mailpit |
| En-têtes de sécurité | NelmioSecurityBundle (CSP, HSTS, Referrer-Policy) |

### Paiement

Le paiement s'appuie sur Stripe Connect en mode « paiements et transferts séparés » : le particulier paie la plateforme, puis la part du collecteur lui est transférée à la clôture. Ce mode convient car le collecteur n'est pas connu au moment du paiement et les fonds doivent être retenus jusqu'à la preuve du dépôt ([documentation Stripe](https://docs.stripe.com/connect/marketplace/tasks/accept-payment/separate-charges-and-transfers)).

- Paiement sur la page hébergée Stripe Checkout et inscription des collecteurs par le parcours hébergé de Connect : aucune donnée de carte, d'identité ou d'IBAN ne transite par l'application.
- L'état d'un paiement ne change que sur réception d'un webhook dont la signature est vérifiée, jamais sur le retour du navigateur.
- Les webhooks sont traités de façon idempotente (identifiant d'événement enregistré) et passés à Messenger pour être rejoués en cas d'erreur.
- Chaque transfert et chaque remboursement porte une clé d'idempotence dérivée de la demande, et le transfert référence le paiement d'origine : un double clic ou une tâche relancée ne paie jamais deux fois.
- Le versement est déclenché par la transition Clôturée du workflow, refusée si un signalement est ouvert ou si le compte du collecteur n'est pas apte à recevoir des fonds.
- Les clés d'API et le secret de webhook sont dans le coffre de secrets, distincts entre préproduction et production ; toute la V1, production comprise, utilise le mode test (démonstration).
- Un test fonctionnel couvre : paiement confirmé, paiement abandonné, remboursement sur annulation, versement unique à la clôture.

### Architecture et qualité

- Respect des PSR et des bonnes pratiques Symfony ; contrôleurs fins, logique métier dans des services testés unitairement.
- Les statuts, types et motifs sont des énumérations PHP, jamais des chaînes libres.
- Aucune requête N+1 sur les listes : jointures explicites dans les repositories, vérifiées dans le profiler.
- Index sur les colonnes filtrées : statut, dates, latitude et longitude, clés étrangères.
- Tous les libellés passent par le composant Translation, même si la V1 n'est qu'en français.
- La CI exécute aussi `lint:twig`, `lint:yaml`, `lint:container`, `doctrine:schema:validate`, `composer audit` et `npm audit`.

### Sécurité et données personnelles

- Contrôle d'accès par Voters sur chaque demande ; un test fonctionnel vérifie qu'un collecteur tiers ne peut jamais lire l'adresse d'une demande qu'il n'a pas acceptée.
- Protection CSRF sur tous les formulaires et sur les actions qui changent un statut (requêtes POST uniquement).
- Mots de passe hachés avec l'algorithme par défaut de Symfony ; code de remise haché et comparé en temps constant.
- Limitation de débit sur la connexion, l'inscription, le mot de passe oublié et la saisie du code de remise.
- Fichiers envoyés : type réel et taille vérifiés, nom régénéré, stockage hors de la racine web, métadonnées EXIF supprimées (elles peuvent contenir une position GPS).
- RGPD : collecte minimale, durées de conservation définies, export et suppression du compte, masquage des coordonnées après clôture, bandeau de consentement seulement si des traceurs non essentiels sont ajoutés.
- Secrets hors du dépôt (coffre de secrets Symfony ou variables d'environnement) ; HTTPS obligatoire, cookies `Secure`, `HttpOnly` et `SameSite`.

### Outils de travail

Le code est hébergé sur GitHub, qui sert aussi à la gestion du projet : découpage du backlog, attribution des tâches, suivi des bugs, documentation fonctionnelle et technique.

## 10. Bonus

Ces fonctionnalités sont hors périmètre de la V1 et classées par priorité ; elles ne doivent pas retarder les parcours de la section 7.

1.  **Préférences de notification** : chaque utilisateur choisit les emails qu'il reçoit ; le collecteur peut être alerté dès qu'une demande est publiée dans son rayon.
2.  **Rappels automatiques** : email la veille du créneau retenu, au particulier et au collecteur.
3.  **Messagerie par demande** : fil de discussion entre le particulier et le collecteur, ouvert de l'acceptation à la clôture, mis à jour en direct avec Turbo Streams et Mercure.
4.  **Évaluation** : note et commentaire laissés par le particulier à la clôture, visibles sur le profil du collecteur.
5.  **Statistiques** : nombre de demandes par statut et par mois, appareils collectés par catégorie, délai moyen entre publication et dépôt, sous forme de graphiques (Symfony UX Chart.js).
6.  **Tournées** : un collecteur regroupe plusieurs demandes proches sur un même créneau, avec un itinéraire conseillé.
7.  **Application installable (PWA)** : icône sur l'écran d'accueil et notifications push pour le collecteur.
8.  **Thème sombre**.
9.  **Assurance du collecteur** : le formulaire de candidature permet de déclarer une assurance de responsabilité civile professionnelle, que la charte exige alors.
