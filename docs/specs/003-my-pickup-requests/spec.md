# 003 — Mes demandes et détail d'une demande

- Date : 2026-12-14
- Status: Done
- Issue : #9
- Besoin : « Parcours particulier, partie (b) (CDC §8, V1) : page « Mes demandes » (liste paginée et
  filtrée des demandes du particulier) et page « Détail d'une demande » (suivi complet d'une
  demande). »
- Sources : CDC §7 (règles communes, « Cycle de vie d'une demande »), §7.II.B (Mes demandes),
  §7.II.C (Détail d'une demande), §8 (périmètre V1) ; `docs/workflow-demande.md` ; DBML
  `pickup_request`, `pickup_item`, `availability_slot`, `status_history`, `payment` ; spec 002.

## Changelog
- 2026-12-14 — Création. Clarifications : les brouillons figurent dans « Mes demandes » avec un lien
  « Reprendre » ; l'action « Modifier » d'une demande publiée est reportée ; filtre de date en
  « du / au » ; issue #9 créée.
- 2026-12-14 — Plan approuvé (aucune migration, aucun paquet, pas d'ADR).
- 2026-12-14 — Plan de tests approuvé ; réponses Q1–Q6 consignées dans test-plan.md (filtre invalide
  en 200, une date mal formée ignore tout le filtre de date).

## User stories

### US-1 — Retrouver ses demandes (P1)
- **Goal** : le particulier voit toutes ses demandes, les plus récentes en premier, et ouvre celle
  qui l'intéresse.
- **Independent test** : un particulier qui a un brouillon et deux demandes publiées ouvre « Mes
  demandes » ; il voit trois lignes, la plus récente en haut, chacune avec ses informations et un
  lien.
- **Acceptance**
  1. Given un particulier connecté qui a des demandes, When il ouvre « Mes demandes » depuis le menu
     principal, Then il voit ses demandes, les plus récemment créées en premier, 10 par page.
  2. Given une ligne de demande publiée (ou au-delà), Then elle affiche la référence, la date de
     création, le nombre d'appareils et leurs catégories, la commune, le statut et un lien
     « Voir le détail ».
  3. Given une ligne de brouillon, Then elle affiche « Brouillon » comme statut, aucune référence,
     la date de création, les appareils, la commune si elle est connue et un lien « Reprendre » qui
     mène à l'étape où le particulier s'était arrêté.
  4. Given plus de 10 demandes, When il passe à la page 2, Then il voit les suivantes ; la
     navigation entre pages garde les filtres.
  5. Given un particulier sans aucune demande, Then la page l'indique et propose de créer une
     demande.
  6. Given un autre particulier qui a des demandes, Then elles n'apparaissent jamais dans la liste.

### US-2 — Filtrer ses demandes (P2)
- **Goal** : le particulier restreint la liste par statut, par date de création et par catégorie
  d'appareil.
- **Independent test** : avec des demandes de statuts, dates et catégories variés, chaque filtre
  seul puis combiné ne garde que les demandes qui y répondent.
- **Acceptance**
  1. Given la liste, When il choisit un statut, Then seules les demandes de ce statut restent
     (« Brouillon » compris).
  2. Given la liste, When il saisit une date « du », une date « au » ou les deux, Then seules les
     demandes créées entre ces deux jours inclus (heure de Paris) restent.
  3. Given la liste, When il choisit une catégorie, Then seules les demandes qui contiennent au moins
     un appareil de cette catégorie restent.
  4. Given des filtres combinés, Then une demande doit répondre à tous.
  5. Given des filtres qui ne gardent aucune demande, Then la page l'indique et propose d'effacer les
     filtres.
  6. Given une date « du » postérieure à la date « au », Then un message l'indique sur le champ et le
     filtre de date n'est pas appliqué ; given une valeur de statut ou de catégorie inconnue dans
     l'adresse de la page, Then ce filtre est ignoré.

### US-3 — Suivre une demande (P1)
- **Goal** : le particulier voit le suivi complet d'une de ses demandes.
- **Independent test** : un particulier ouvre le détail d'une demande publiée ; il voit sa
  référence, son statut, la frise des étapes, ses appareils, son adresse et ses créneaux.
- **Acceptance**
  1. Given une demande publiée du particulier, When il ouvre son détail, Then il voit la référence,
     la date de création, le statut, le montant payé, et la frise des étapes avec la date de chaque
     étape franchie.
  2. Given le détail, Then il voit chaque appareil (catégorie, désignation, quantité, état),
     l'adresse complète, les informations d'accès, le téléphone de contact, le commentaire et les
     créneaux proposés.
  3. Given une demande acceptée ou au-delà, Then le détail indique aussi le créneau retenu et le
     prénom du collecteur ; given une demande déposée ou au-delà, Then il indique le point de
     collecte.
  4. Given une demande annulée ou expirée, Then la frise montre les étapes franchies puis l'état
     final avec sa date ; given une demande annulée, Then le motif d'annulation est affiché.
  5. Given un brouillon, When il ouvre l'adresse du détail, Then il est renvoyé à l'étape où il
     s'était arrêté.
  6. Given la demande d'un autre particulier, When il ouvre son détail, Then l'accès est refusé ;
     given un visiteur non connecté, Then il est invité à se connecter.
  7. Given la page de retour de paiement d'une demande publiée, Then elle propose un lien vers le
     détail de la demande.

## Edge cases
- Une demande dont une catégorie a été désactivée depuis : elle reste listée, filtrable et affichée
  avec le nom de la catégorie.
- Un brouillon sans adresse : la commune est vide dans la liste.
- Une demande sans créneau retenu (avant acceptation) : aucun créneau n'est marqué comme retenu.
- Un numéro de page au-delà de la dernière page : la liste est vide, sans erreur.
- Des dates « du » ou « au » mal formées : message sur le champ, filtre de date non appliqué.

## Functional requirements
- **FR-1** Seul un particulier connecté accède à « Mes demandes » ; un visiteur est renvoyé vers la
  connexion.
- **FR-2** La liste ne contient que les demandes dont le particulier connecté est l'auteur, tous
  statuts confondus, brouillons compris.
- **FR-3** La liste est triée par date de création décroissante et paginée par 10.
- **FR-4** Chaque ligne affiche : référence (absente pour un brouillon), date de création, nombre
  total d'appareils (somme des quantités), catégories distinctes, commune, statut, et un lien
  (« Voir le détail » ou, pour un brouillon, « Reprendre » vers l'étape courante).
- **FR-5** Filtre par statut parmi les huit statuts ; une valeur inconnue est ignorée.
- **FR-6** Filtre par date de création « du » et « au », bornes incluses, jours calendaires en heure
  de Paris ; « du » après « au » ou une date mal formée → message sur le champ, filtre de date
  ignoré.
- **FR-7** Filtre par catégorie d'appareil parmi les catégories présentes dans les demandes du
  particulier ; garde les demandes contenant au moins un appareil de cette catégorie ; une valeur
  inconnue est ignorée.
- **FR-8** Les filtres se combinent (ET) et sont conservés dans l'adresse de la page et à travers la
  pagination.
- **FR-9** Liste vide : message distinct selon qu'il n'existe aucune demande (lien « Nouvelle
  demande ») ou qu'aucune ne répond aux filtres (lien « Effacer les filtres »).
- **FR-10** Le menu principal d'un particulier connecté contient « Mes demandes ».
- **FR-11** Le détail n'est accessible qu'à l'auteur de la demande ; tout autre utilisateur connecté
  reçoit un refus d'accès sans aucune information sur la demande ; un visiteur est renvoyé vers la
  connexion.
- **FR-12** Le détail d'un brouillon renvoie vers l'étape courante du brouillon.
- **FR-13** Le détail affiche la référence, la date de création, le statut et le montant total payé.
- **FR-14** La frise des étapes suit le parcours Publiée → Acceptée → Collectée → Déposée →
  Clôturée ; chaque étape franchie porte sa date (prise dans l'historique des statuts) ; l'étape en
  cours est mise en évidence ; une demande annulée ou expirée montre les étapes franchies puis l'état
  final daté. Après un désistement (retour à Publiée), la frise reflète le statut courant.
- **FR-15** Le détail affiche les appareils (catégorie, désignation, quantité, état), l'adresse
  complète, les informations d'accès, le téléphone de contact, le commentaire et les créneaux
  proposés (jour, heure de début et de fin, heure de Paris).
- **FR-16** À partir d'Acceptée, le détail indique le créneau retenu et le prénom du collecteur.
- **FR-17** À partir de Déposée, le détail indique le nom et la commune du point de collecte.
- **FR-18** Une demande annulée affiche son motif d'annulation.
- **FR-19** La page de retour de paiement d'une demande publiée propose un lien vers son détail.
- **FR-20** Aucune action de modification n'est proposée sur le détail dans cette version.

## Key entities
- **Demande de ramassage** : référence, statut, dates de chaque étape, adresse copiée, motif
  d'annulation, collecteur, point de collecte.
- **Appareil** : catégorie, désignation, quantité, état.
- **Créneau** : début, fin, retenu ou non.
- **Historique des statuts** : une ligne par changement de statut, avec sa date.
- **Paiement** : montant total payé.

## Success criteria
- Un particulier retrouve n'importe laquelle de ses demandes en deux actions au plus depuis le menu
  (ouvrir « Mes demandes », filtrer ou paginer, ouvrir le détail).
- Aucune demande d'un autre particulier n'est visible, ni dans la liste ni dans un détail.
- Les pages s'affichent correctement sur téléphone et sur ordinateur.

## Assumptions / out of scope
- **Reporté** : modifier une demande publiée (CDC §7.II.C, hors liste V1 du §8) ; annuler avec motif
  (partie c) ; confirmer la bonne fin, republier, signaler (fonctionnalités ultérieures).
- **Hors périmètre de cette partie** : photos des appareils (fonctionnalité « envoi de fichiers ») ;
  code de remise et photo de preuve de dépôt (affichés avec le parcours collecteur qui les crée).
- Le montant payé est affiché bien que le CDC §7.II.C ne le cite pas : il reprend le prix figé déjà
  montré au récapitulatif.
- L'administrateur ne passe pas par ces pages (sa vue « Demandes » est une autre fonctionnalité).
