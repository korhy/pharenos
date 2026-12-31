# Plan de tests — 007 Validation des collecteurs

| # | Test | Exigence |
|---|---|---|
| U1 | `CollectorProfile` : valider, refuser, retirer, renvoyer changent statut, validation et motif ; chaque transition interdite → `\LogicException`, rien ne change | US-2.1, 3.1, 3.2, 4.2, 4.4 |
| U2 | `User` : donner puis retirer `ROLE_COLLECTOR` laisse `ROLE_ADMIN` ; donner deux fois ne crée pas de doublon | FR-7 |
| U3 | `CollectorProfileVoter::RESUBMIT` : titulaire d'un profil Refusé seulement ; refusé pour En attente, Validé, autre compte, visiteur | FR-5, US-4.4 |
| U4 | `AdminControllersSecurityTest` étendu à `Admin\CollectorController` | FR-1 |
| F1 | `AdminAccessTest` étendu aux URL de liste, fiche, refus et retrait : visiteur → connexion, particulier et collecteur → 403 ; POST de validation, refus et retrait par un particulier : 403, profil, rôles et journal intacts | FR-1 |
| F2 | liste : En attente par défaut, plus ancienne candidature d'abord, 10 par page, la 11e en page 2 | US-1.1 |
| F3 | filtre par statut et « Tous » ; le lien de page 2 garde le filtre ; aucun résultat → message | US-1.2, 1.3 |
| F4 | fiche dans les trois statuts : données du candidat et état du compte de paiement ; Validé → date et auteur ; Refusé → motif ; seules les décisions possibles sont proposées | US-1.4 |
| F5 | valider : statut, date (`MockClock`), auteur, `ROLE_COLLECTOR`, redirection 303 vers la fiche, message | US-2.1, FR-2 |
| F6 | compte de paiement à créer ou à compléter : explication, pas de bouton ; POST avec un jeton valide → message, rien ne change | US-2.2, FR-4 |
| F7 | refuser (même sans compte prêt), puis retirer sur un profil Validé : statut Refusé, motif enregistré ; le retrait efface date et auteur et retire `ROLE_COLLECTOR` | US-3.1, 3.2 |
| F8 | motif vide, d'espaces ou de 1001 caractères, au refus et au retrait → 422, message sur le champ, rien ne change ; 1000 caractères acceptés | US-3.3 |
| F9 | jeton CSRF absent ou faux, pour les trois décisions : rien ne change, ni journal ni email ; GET sur `/approve` → 405 | FR-2 |
| F10 | journal : une seule entrée par décision, avec admin, action (`approved`, `rejected`, `withdrawn`), profil, date, statut avant et après, motif | FR-3 |
| F11 | emails : un seul par décision, au seul candidat ; motif au refus et au retrait ; reconnexion annoncée à la validation | US-2.1, 3.1, 3.2, cas limites |
| F12 | décision impossible, dont la même envoyée deux fois et le retrait d'un profil En attente : retour à la fiche, « déjà traitée » ; aucun second email, aucune seconde entrée de journal | cas limites |
| F13 | `CollectorReviewer` avec une entité périmée (base modifiée par DBAL après lecture) : statut déjà changé → `ReviewNotAllowed` ; compte devenu non prêt → `PayoutAccountNotReady` ; compte devenu prêt → validé | FR-4, cas limites |
| F14 | session : un collecteur connecté dont la validation est retirée n'a plus `ROLE_COLLECTOR` à la requête suivante | US-3.2 |
| F15 | collecteur aussi administrateur : après le retrait, il garde `ROLE_ADMIN` en base et ouvre `/admin/collectors` | FR-7 |
| F16 | motif `<script>alert(1)</script><b>x</b>` : échappé sur la fiche, le profil du candidat et l'email HTML ; tel quel dans l'email texte | FR-6 |
| F17 | profil Refusé : motif et lien de correction ; formulaire prérempli sauf la charte ; `/collector/profile/edit` → `/collector/profile/resubmit` | US-4.1 |
| F18 | renvoi avec son propre SIRET, puis avec un nouveau : En attente, nouvelle date (`MockClock`), position recalculée, motif effacé, compte de paiement conservé | US-4.2, 4.3 |
| F19 | renvoi refusé → 422, message sur le champ, profil intact : SIRET d'un autre compte, charte non cochée, commune introuvable, jeton CSRF faux | US-4.2, 4.3, FR-2 |
| F20 | renvoi (GET et POST) d'un profil En attente ou Validé → redirection vers le profil, SIRET inchangé ; sans profil → candidature ; visiteur → connexion | US-4.4, FR-5 |
| F21 | `CollectorProfileEditor::resubmit` : pendant le géocodage, statut changé → `ReviewNotAllowed` ; SIRET pris par un autre compte → `SiretAlreadyUsed` ; rien d'écrit | US-4.3, 4.4 |
| F22 | profil Validé, compte plus prêt : statut et rôle gardés, alerte sur sa page ; pas d'alerte si le compte est prêt | US-5.1 |
| F23 | stratégie de reprise de `async` lue dans le conteneur : 7 reprises acceptées, la 8e refusée ; 10, 40, 160, 640, 2560, 10240 et 40960 s, à 10 % près (aléa de Symfony) | US-6.1 |
| F24 | `AppStoryTest` étendu : `collecteur@` Validé par `admin@`, compte prêt ; `candidat@` En attente, sans compte ; `candidat-pret@` En attente, compte prêt ; `refuse@` Refusé avec motif ; journal toujours vide | plan, jeu d'essai |
| E1 | `tests/e2e/collector-review.spec.js`, mobile et ordinateur : un candidat au compte prêt (webhook signé) est refusé avec un motif, le lit, corrige et renvoie ; l'admin valide ; le candidat se voit Validé ; l'admin retire la validation ; le candidat lit le nouveau motif. Sans défilement horizontal | US-1 à US-4 |

## Tests obligatoires (testing.md)
- Autorisation : U3, U4, F1, F14, F15, F20. Règles métier : U1, U2, F6, F13.
- Paiement, webhooks, workflow et `status_history`, adresse d'une demande : non touchés par ce lot.

## Choix
- Deux admins simultanés : simulés par une entité périmée (F13). Le blocage réel entre deux connexions n'est pas
  testé : chaque test tourne dans une seule transaction (DAMA).
- Un motif fait seulement d'espaces compte comme vide.
- « Déjà traitée » vaut pour toute décision que le statut ne permet plus ou pas.
- Un renvoi de candidature n'est pas une décision d'administrateur : ni journal ni email attendus, non testé.
- E1 utilise deux sessions, admin et candidat, et des comptes propres à chaque projet Playwright. Le candidat peut
  s'y reconnecter après la validation, comme la spec le permet.
