# Plan de tests — 006 Compte de paiement du collecteur

| # | Test | Exigence |
|---|---|---|
| U1 | état du compte selon l'identifiant et l'aptitude ; un compte ne se remplace pas | US-1.1, 1.3, US-2 |
| U2 | requêtes envoyées à Stripe : compte (email seul, clé d'idempotence), liens ; panne → exception du domaine | US-1.2, FR-5 |
| U3 | « prêt » seulement si transferts et virements sont actifs et le compte ouvert | FR-3 |
| F1 | la page montre les trois états ; rien pour un profil refusé | US-1.1, 1.3, US-2.3, FR-1 |
| F2 | création : un compte, un identifiant, redirection ; reprise : même compte | US-1.2, 1.3, 1.4 |
| F3 | visiteur, sans profil, profil refusé, sans jeton CSRF : aucun compte créé | FR-1, FR-2 |
| F4 | Stripe en panne : message, rien d'enregistré | US-1.7 |
| F5 | retour et lien expiré : message, état inchangé | US-1.5, 1.6 |
| F6 | espace Stripe : compte prêt seulement | US-2.3 |
| F7 | 11e action de l'heure refusée | FR-2 |
| W1 | webhook : prêt, puis restreint | US-2.1, 2.2 |
| W2 | même événement deux fois : un effet | FR-4 |
| W3 | signature absente ou faite avec le secret des paiements : 400, aucun effet | FR-4 |
| W4 | compte inconnu ou autre type : acquitté, non enregistré | FR-4 |
| E1 | parcours complet, mobile et ordinateur : créer, revenir, webhook, prêt | US-1, US-2 |
