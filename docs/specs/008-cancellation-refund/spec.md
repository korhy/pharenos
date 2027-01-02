# 008 — Annulation par le particulier avec remboursement

- Date : 2027-01-02
- Status: Tests written
- Issue : #22
- Besoin : depuis le détail de sa demande, le particulier l'annule avec un motif tant que les appareils ne sont pas
  collectés ; il est remboursé en entier et le collecteur éventuel est prévenu.
- Sources : CDC §7 (cycle de vie, règles de paiement, détail d'une demande), §8 ; réponses de Clément du 2027-01-02.

## Changelog
- 2027-01-02 — Création. Clément a accepté que les arrêts de validation (spec, plan, tests) soient sautés : les choix
  pris par Claude sont marqués « choix » et rappelés dans la PR.

## User stories

### US-1 — Annuler sa demande (P1)
1. Given une demande Publiée ou Acceptée, When son auteur ouvre le détail, Then il peut choisir « Annuler la demande ».
2. When il l'ouvre, Then une page rappelle la référence et le montant remboursé, demande un motif et sert de
   confirmation (choix).
3. When il confirme avec un motif, Then la demande passe à Annulée, avec la date et le motif, l'historique a une
   ligne de plus à son nom, et le détail affiche le motif.
4. Given un motif vide, fait d'espaces ou de plus de 255 caractères, Then un message l'explique et rien ne change.
5. Given une demande dans un autre statut, Then l'action n'est pas proposée ; une requête envoyée quand même ne
   change rien et ramène au détail avec un message.

### US-2 — Être remboursé (P1)
1. Given une demande annulée, Then le détail affiche « Remboursement en cours » avec le montant.
2. When Stripe confirme le remboursement intégral, Then le détail affiche le montant remboursé et la date, et le
   particulier reçoit un email.
3. Given Stripe indisponible, Then la demande reste annulée et le remboursement est repris 7 fois, sur une quinzaine
   d'heures.
4. Given un message de Stripe reçu deux fois, Then il n'a d'effet qu'une fois : un seul remboursement, un seul email.

### US-3 — Savoir qu'un remboursement a échoué (P1)
1. Given toutes les reprises épuisées, ou un refus définitif de Stripe, ou un échec annoncé après coup, Then le détail
   dit que le remboursement n'a pas abouti et invite à écrire à l'adresse de contact avec la référence.
2. Then un seul email d'alerte part à l'adresse de contact, avec la référence, le montant et les identifiants Stripe.
3. Given un remboursement échoué, When il est refait à la main dans Stripe et confirmé, Then le détail passe à
   « remboursé » et le particulier reçoit l'email.

### US-4 — Prévenir le collecteur (P2)
1. Given une demande Acceptée, When elle est annulée, Then son collecteur reçoit un email avec la référence et la
   commune. Le motif du particulier n'y figure pas (choix).
2. Given une demande Publiée, Then aucun email ne part à un collecteur.

## Cas limites
- Double clic ou deux onglets : une seule annulation, un seul remboursement.
- Annulation au moment où un collecteur accepte ou confirme la remise : la première action compte, l'autre lit le
  nouvel état.
- « Échoué » reçu avant « réussi » pour le même remboursement : il reste échoué.
- Un remboursement réussi peut échouer ensuite : le détail repasse à « n'a pas abouti », l'alerte part.
- Un remboursement partiel, ou d'une demande non annulée, fait à la main dans Stripe : rien ne change, le journal
  technique le signale.

## Exigences
- FR-1 : seul l'auteur de la demande l'annule ; visiteur → connexion, autre compte (collecteur, administrateur) → 403.
- FR-2 : l'annulation est un POST avec jeton CSRF.
- FR-3 : annulation, historique, demande de remboursement et email au collecteur sont enregistrés ensemble, ou pas
  du tout.
- FR-4 : le remboursement est intégral, du montant figé au paiement, et porte une clé d'idempotence tirée de la
  référence.
- FR-5 : le paiement ne devient « remboursé » que sur un message signé de Stripe.
- FR-6 : le motif est affiché comme du texte, jamais interprété.
- FR-7 : l'alerte ne contient ni nom, ni email, ni adresse du particulier.

## Critères de succès
- Une demande annulée n'est jamais remboursée deux fois, ni laissée « en cours » sans reprise ni alerte après un refus.

## Hors lot
Annulation et remboursement par l'administrateur, remboursement partiel, expiration à 30 jours, désistement, parcours
collecteur (une demande Acceptée n'existe encore que dans les tests).
