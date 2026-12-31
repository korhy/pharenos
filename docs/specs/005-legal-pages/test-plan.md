# Plan de tests — 005 Pages légales

`tests/Functional/Controller/LegalControllerTest.php`

| ID | Cas testé | Exigence |
|---|---|---|
| F1 | Chaque texte (data provider) : 200 sans connexion, `h1` attendu, aucun passage « à compléter » | FR-1 |
| F2 | Accueil, connexion (visiteur) et administration (admin) : le pied de page mène aux cinq textes, le bandeau annonce la démonstration | FR-2 |
| F3 | Mentions légales : éditeur, hébergeur, adresse de contact | FR-3 |
| F4 | Plan du site, visiteur : inscription et connexion, aucune page réservée | FR-4 |
| F5 | Plan du site, compte connecté : ses pages, sans connexion ni inscription ; administrateur : pas de lien `/admin` | FR-4 |
| F6 | Tous les liens internes du plan répondent pour la personne qui les voit | FR-4 |
| F7 | L'inscription mène aux conditions et à la politique de confidentialité, dans un nouvel onglet | FR-5 |

Pas de parcours E2E : pages statiques. Affichage, défilement horizontal et accessibilité automatique
(axe) sont contrôlés une fois à la main, sur téléphone et ordinateur.
