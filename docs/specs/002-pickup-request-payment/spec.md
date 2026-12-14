# 002 — Nouvelle demande de ramassage et paiement

- Date : 2026-12-13
- Status: Done
- Issue : #6
- Besoin : « Parcours particulier, partie (a) (CDC §8, V1) : création d'une nouvelle demande de
  ramassage (appareils par catégorie, adresse saisie dans la demande, créneaux de disponibilité, prix
  figé en centimes), cycle de vie de la demande (Workflow + status_history, brouillon → publiée), et
  paiement Stripe Checkout — la demande n'est publiée qu'à la confirmation du paiement par webhook
  signé et idempotent ; paiement abandonné ou échoué → reste en brouillon, reprenable. »
- Sources : CDC §5 (modèle, ajouts liés au paiement), §6 (rôles), §7 « Cycle de vie d'une demande »,
  §7.I.C (vérification de l'email), §7.II.A (nouvelle demande), §8 (périmètre V1), §9 « Paiement »,
  « Sécurité » ; ADR 0004 ; `docs/workflow-demande.md` ; DBML `pickup_request`, `pickup_item`,
  `availability_slot`, `status_history`, `payment`.

## Changelog
- 2026-12-13 — Création. Clarifications : commission de la plateforme de 20 % ; photos des appareils
  reportées à une fonctionnalité « envoi de fichiers » dédiée ; adresse saisie en champs et vérifiée
  par la Base Adresse Nationale (autocomplétion plus tard) ; issue #6 créée.
- 2026-12-13 — Plan approuvé (10 appareils et quantité 20 au plus, créneaux sur une journée, ADR 0008).
- 2026-12-14 — Ajout de FR-19 (une modification du brouillon invalide le paiement en attente),
  trou relevé à l'implémentation.
- 2026-12-13 — Plan de tests approuvé ; réponses Q1–Q8 consignées dans test-plan.md (créneaux en heure de Paris, borne des 30 jours incluse ; refus au paiement en 422).

## User stories

### US-1 — Composer une demande en trois étapes (P1)
- **Goal** : le particulier décrit ses appareils, le lieu et ses disponibilités, puis relit sa
  demande avant de payer.
- **Independent test** : un particulier vérifié remplit les étapes 1 et 2 ; le récapitulatif affiche
  ses appareils, son adresse, ses créneaux et le prix total ; la demande existe en brouillon.
- **Acceptance**
  1. Given un particulier connecté dont l'email est vérifié, When il ouvre « Nouvelle demande »,
     Then l'étape 1 s'affiche avec une ligne d'appareil (catégorie, désignation, quantité à 1, état).
  2. Given l'étape 1, When il ajoute une deuxième ligne et valide deux appareils complets, Then la
     demande est enregistrée en brouillon et l'étape 2 s'affiche.
  3. Given l'étape 1, When il valide sans aucun appareil ou avec une ligne incomplète, Then le
     formulaire est refusé avec un message par champ en erreur.
  4. Given l'étape 2, When il saisit une adresse reconnue, des informations d'accès, deux créneaux
     dans les 30 jours, un téléphone et un commentaire, Then l'adresse est vérifiée et localisée, le
     brouillon est mis à jour et le récapitulatif s'affiche.
  5. Given l'étape 2, When l'adresse n'est pas reconnue, Then le formulaire est refusé avec un
     message sur l'adresse ; When le service d'adresses est indisponible, Then le formulaire est
     refusé avec un message invitant à réessayer plus tard ; dans les deux cas le brouillon garde
     ses valeurs précédentes.
  6. Given l'étape 2, When il propose 0 créneau, plus de 5 créneaux, un créneau passé, un créneau
     au-delà de 30 jours ou un créneau qui finit avant de commencer, Then le formulaire est refusé
     avec un message sur les créneaux.
  7. Given le récapitulatif, Then il voit chaque appareil (catégorie, désignation, quantité, état,
     prix unitaire, sous-total), l'adresse, les informations d'accès, les créneaux, le téléphone, le
     commentaire et le prix total ; il peut revenir à l'étape 1 ou 2 pour modifier.

### US-2 — Payer pour publier (P1)
- **Goal** : le particulier paie par carte sur la page hébergée du prestataire ; sa demande n'est
  publiée qu'une fois le paiement confirmé côté serveur.
- **Independent test** : depuis le récapitulatif, le particulier coche l'effacement des données et
  lance le paiement ; à la confirmation du prestataire, la demande passe Publiée avec une référence,
  et un reçu part par email.
- **Acceptance**
  1. Given le récapitulatif, When il lance le paiement sans cocher « j'ai effacé mes données
     personnelles des appareils », Then il reste sur le récapitulatif avec une erreur sur la case.
  2. Given la case cochée, When il lance le paiement, Then les prix unitaires et le total sont figés,
     un paiement en attente est enregistré avec le montant, la commission (20 %) et la part du
     collecteur, et il est redirigé vers la page de paiement hébergée.
  3. Given un paiement réussi, When il revient sur l'application, Then une page indique que le
     paiement est en cours de confirmation ; la demande n'est pas encore publiée par ce seul retour.
  4. Given la confirmation de paiement reçue du prestataire, signée et valide, Then le paiement est
     marqué payé (avec sa date), la demande passe de Brouillon à Publiée, reçoit une référence
     unique et sa date de publication, une ligne d'historique Brouillon → Publiée est écrite, et un
     reçu est envoyé par email au particulier.
  5. Given la même confirmation reçue une deuxième fois, Then elle est acceptée sans effet : pas de
     seconde publication, pas de second historique, pas de second email.
  6. Given une confirmation dont la signature est absente ou fausse, Then elle est rejetée et rien
     ne change.

### US-3 — Reprendre un paiement abandonné ou échoué (P1)
- **Goal** : un paiement non abouti ne publie rien et ne perd rien ; le particulier peut reprendre.
- **Independent test** : un particulier abandonne la page de paiement ; sa demande est toujours en
  brouillon et il peut relancer le paiement depuis le récapitulatif.
- **Acceptance**
  1. Given la page de paiement hébergée, When il l'abandonne (retour), Then il revient au
     récapitulatif avec un message « paiement non finalisé » ; la demande reste en brouillon.
  2. Given un particulier qui a des brouillons, When il ouvre « Nouvelle demande », Then ses
     brouillons sont listés (date de création, nombre d'appareils, commune si saisie) avec un lien
     « Reprendre » vers l'étape où il s'était arrêté, et il peut aussi commencer une nouvelle
     demande.
  3. Given un brouillon dont un paiement a déjà été lancé, When il relance le paiement, Then la
     tentative précédente est invalidée et une nouvelle tentative est créée avec les prix en vigueur.
  4. Given un brouillon dont une catégorie a été désactivée entre-temps, When il ouvre le
     récapitulatif ou lance le paiement, Then le paiement est refusé avec un message l'invitant à
     modifier l'appareil concerné.

### US-4 — Règles d'accès et plafonds (P1)
- **Goal** : seuls les comptes autorisés publient, chacun ne touche qu'à ses propres brouillons, et
  le plafond de demandes ouvertes est respecté.
- **Independent test** : un compte non vérifié ne peut pas commencer de demande ; un autre
  particulier ne peut pas ouvrir le brouillon d'autrui ; un 6e paiement est refusé.
- **Acceptance**
  1. Given un visiteur non connecté, When il ouvre « Nouvelle demande », Then il est redirigé vers
     la connexion.
  2. Given un particulier dont l'email n'est pas vérifié, When il ouvre « Nouvelle demande », Then il
     voit un message lui demandant de vérifier son email, avec un lien pour renvoyer l'email ; aucun
     brouillon n'est créé.
  3. Given le brouillon d'un particulier A, When un particulier B (ou un collecteur) ouvre une de
     ses étapes, son récapitulatif ou lance son paiement, Then l'accès est refusé.
  4. Given un particulier qui a déjà 5 demandes ouvertes (Publiée, Acceptée, Collectée ou Déposée),
     When il lance le paiement d'un brouillon, Then le paiement est refusé avec un message sur le
     plafond ; il peut toujours composer des brouillons.
  5. Given une demande déjà publiée, When son propriétaire tente d'ouvrir ses étapes de modification
     de brouillon ou de relancer un paiement, Then c'est refusé (la modification d'une demande
     publiée n'est pas couverte ici).

## Edge cases
- Le particulier revient de la page de paiement avant que la confirmation n'arrive : la page « en
  cours de confirmation » le dit, sans erreur ; un rechargement ultérieur montre la demande publiée.
- La confirmation arrive alors que le particulier a entre-temps atteint 5 demandes ouvertes (autre
  onglet) : le paiement est encaissé, la demande est publiée quand même (le plafond est contrôlé au
  lancement du paiement, pas à la confirmation).
- Un tarif change entre le lancement du paiement et sa confirmation : le montant payé et les prix
  figés au lancement font foi.
- Une confirmation arrive pour une tentative invalidée (ancienne tentative) : elle ne publie rien et
  l'incident est journalisé pour traitement manuel.
- Une confirmation concerne un brouillon introuvable ou déjà publié : acceptée sans effet, journalisée.
- Le traitement d'une confirmation échoue (erreur temporaire) : il est rejoué automatiquement sans
  double effet.
- Créneaux en double (même début et même fin) : refusés.
- Quantité 0, négative ou supérieure à 20 : refusée.

## Functional requirements
- **FR-1** « Nouvelle demande » est réservée aux utilisateurs connectés dont l'email est vérifié ; un
  compte non vérifié voit un message et un lien de renvoi de l'email (CDC §7.I.C).
- **FR-2** Étape 1 : de 1 à 10 appareils ; chacun a une catégorie active (obligatoire), une
  désignation de 1 à 150 caractères (obligatoire), une quantité entière de 1 à 20 (1 par défaut) et
  un état « fonctionnel » ou « hors service » (obligatoire).
- **FR-3** Étape 2 : adresse française (voie, code postal à 5 chiffres, commune) vérifiée et
  localisée par le service d'adresses ; informations d'accès facultatives (255 caractères max) ;
  téléphone facultatif au format français ; commentaire facultatif (1 000 caractères max).
- **FR-4** Étape 2 : de 1 à 5 créneaux ; chacun commence dans le futur et au plus 30 jours après la
  saisie, finit le même jour après son début ; pas deux créneaux identiques.
- **FR-5** La demande est enregistrée en brouillon dès l'étape 1 validée ; chaque étape validée met à
  jour le brouillon ; une étape refusée ne modifie pas le brouillon.
- **FR-6** Le récapitulatif affiche le contenu complet et le prix total = Σ (prix de la catégorie ×
  quantité), en euros.
- **FR-7** Le lancement du paiement exige la case « données personnelles effacées » cochée, un
  brouillon complet (étapes 1 et 2), des catégories toutes actives, et moins de 5 demandes ouvertes
  pour ce particulier.
- **FR-8** Au lancement du paiement, le prix unitaire de chaque appareil et le montant total sont
  figés ; un paiement en attente est enregistré avec le montant, la commission de 20 % (arrondie au
  centime inférieur) et la part du collecteur (montant − commission), en euros ; toute tentative
  précédente du même brouillon est invalidée.
- **FR-9** Le paiement se fait par carte sur la page hébergée du prestataire ; aucune donnée de carte
  ne transite par l'application.
- **FR-10** Le retour du navigateur après paiement ne change aucun état ; il affiche « paiement en
  cours de confirmation » (ou l'état publié s'il est déjà confirmé). L'abandon ramène au
  récapitulatif avec un message.
- **FR-11** Seule une confirmation de paiement du prestataire dont la signature est valide fait
  passer le paiement à « payé » et la demande de Brouillon à Publiée ; une signature absente ou fausse
  est rejetée.
- **FR-12** Une même confirmation reçue plusieurs fois n'a d'effet qu'une fois.
- **FR-13** À la publication : référence unique lisible attribuée, date de publication enregistrée,
  ligne d'historique (de Brouillon à Publiée, sans auteur car automatique) écrite.
- **FR-14** Toute transition de statut d'une demande passe par le cycle de vie défini (CDC §7) et
  écrit une ligne d'historique (statut de départ, d'arrivée, auteur éventuel, date).
- **FR-15** Un reçu est envoyé par email au particulier à la publication : référence, appareils,
  montant payé, date.
- **FR-16** Seul le propriétaire d'un brouillon peut en voir et modifier les étapes, le récapitulatif
  et en lancer le paiement ; une demande qui n'est plus en brouillon ne peut plus passer par ces
  écrans.
- **FR-17** « Nouvelle demande » liste les brouillons du particulier avec un lien de reprise.
- **FR-18** Le menu principal du particulier connecté propose « Nouvelle demande ».
- **FR-19** Enregistrer l'étape 1 ou 2 d'un brouillon dont un paiement est en attente invalide cette
  tentative : elle ne peut plus publier la demande, et le prochain lancement en crée une nouvelle aux
  prix en vigueur.

## Key entities
- **Demande de ramassage** : appartient à un particulier ; statut (brouillon, publiée…), adresse
  copiée, informations d'accès, téléphone, commentaire, référence et date de publication.
- **Appareil** : ligne d'une demande ; catégorie, désignation, quantité, état, prix unitaire figé.
- **Créneau** : plage de disponibilité proposée par le particulier.
- **Historique de statut** : trace de chaque changement de statut d'une demande.
- **Paiement** : lié à une demande ; montant, commission, part du collecteur, devise, état (en
  attente, payé…), identifiants de la tentative chez le prestataire, date de paiement.
- **Événement de paiement reçu** : trace des confirmations déjà traitées, pour ne pas les traiter
  deux fois.

## Success criteria
- Un particulier vérifié publie une demande payée de bout en bout (parcours E2E « publier une
  demande », CDC §8), en mode test du prestataire.
- Aucun chemin ne publie une demande sans confirmation signée du prestataire.
- Rejouer une confirmation ne change rien ; une signature fausse est rejetée.

## Assumptions / out of scope
- **Hypothèses retenues** (non précisées par le CDC, validées au plan) : 10 appareils et quantité 20
  au plus par demande ; créneau sur une seule journée ; commission 20 % arrondie au centime inférieur ;
  la référence est attribuée à la publication (CDC §7.II.A) ; le plafond de 5 compte les statuts
  Publiée, Acceptée, Collectée et Déposée, pas les brouillons.
- **Hors périmètre** : photos des appareils (fonctionnalité « envoi de fichiers » à venir) ;
  autocomplétion et carnet d'adresses (post-V1 pour le carnet) ; « Mes demandes » et le détail
  (partie b) ; modification d'une demande publiée, annulation et remboursement (partie c) ;
  suppression d'un brouillon ; acceptation, expiration, clôture et versement (parcours collecteur et
  tâches planifiées).
