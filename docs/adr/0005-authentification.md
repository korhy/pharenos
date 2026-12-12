# 0005. Authentification : Symfony Security, bundles SymfonyCasts et limitation de débit

- Statut : Accepté
- Date : 2026-12-11

## Contexte
Le CDC (§7.I C à E, §9 « Sécurité ») impose : inscription avec vérification de l'email, connexion
email + mot de passe avec « Se souvenir de moi », mot de passe oublié par lien à usage unique valable
1 heure, mots de passe de 12 caractères minimum refusés s'ils figurent dans une fuite connue,
blocage après 5 échecs en 15 minutes, limitation de débit sur l'inscription et le mot de passe
oublié, et les mêmes messages que l'email existe ou non (connexion, mot de passe oublié). Les comptes
administrateur ne se créent jamais par inscription.

## Décision
- **Symfony Security** : un seul pare-feu `main`, `form_login` avec CSRF, fournisseur d'utilisateurs
  sur `User.email` (normalisé en minuscules), hachage `auto`.
- **`symfonycasts/verify-email-bundle`** pour le lien de vérification signé. Le lien porte l'id de
  l'utilisateur et fonctionne sans être connecté (ouvert sur un autre appareil). C'est un **GET qui
  modifie l'état** (`is_verified`), exception assumée à la règle « POST uniquement » : la signature
  fait office de preuve et l'opération est idempotente.
- **`symfonycasts/reset-password-bundle`** : sélecteur + jeton haché en base
  (`reset_password_request`), durée de vie 3600 s, un email par compte toutes les 15 minutes. Le
  jeton est retiré de l'URL (stocké en session) avant l'affichage du formulaire.
- **« Se souvenir de moi » par cookie signé** (pas de table) : la signature inclut le mot de passe
  haché, donc un changement de mot de passe invalide tous les cookies.
- **Limitation de débit** (`symfony/rate-limiter`) : `login_throttling` (5 / 15 min, par email + IP
  et par IP), `registration` (5 / h par IP), `password_reset` (5 / 15 min par IP),
  `verification_email` (3 / h par compte). Stockage : le cache applicatif (un seul conteneur
  aujourd'hui).
- **Comptes suspendus ou anonymisés** refusés par un `UserChecker`, **après** la vérification du mot
  de passe : le statut n'est jamais révélé à qui ne connaît pas le mot de passe ; un compte anonymisé
  répond comme des identifiants invalides.
- **Énumération des comptes** : la connexion et le mot de passe oublié répondent à l'identique. À
  l'**inscription**, une adresse déjà utilisée produit une erreur sur le champ, comme le demande le
  CDC ; ce risque d'énumération est accepté et limité par le débit d'inscription.
- **Administrateurs** : commande `app:user:create-admin` (compte vérifié, mot de passe saisi en
  masqué et soumis aux mêmes règles).
- La déconnexion est un **POST avec jeton CSRF**.

## Alternatives écartées
- **Authentification maison** (contrôleur + session) : réinvente ce que Security fournit (CSRF,
  throttling, remember-me, user checker) et sort des bonnes pratiques Symfony.
- **Remember-me persistant en base** (`rememberme_token`) : une table de plus sans bénéfice ici ; la
  révocation globale passe déjà par le changement de mot de passe.
- **Inscription toujours silencieuse** (« consultez votre messagerie » et email au titulaire si
  l'adresse existe déjà) : supprime l'énumération, mais change le comportement décrit par le CDC.
  Réévaluable si le risque augmente.
- **Lien de vérification exigeant d'être connecté** : plus strict, mais casse le cas courant du lien
  ouvert sur un autre appareil.

## Conséquences
- Deux bundles SymfonyCasts et `symfony/rate-limiter` à suivre lors des montées de version.
- Le stockage des limiteurs devra passer sur un cache partagé (Redis…) si l'application tourne un
  jour sur plusieurs conteneurs.
- `NotCompromisedPassword` appelle l'API Have I Been Pwned (k-anonymat, seuls 5 caractères du hash
  SHA-1 partent) ; désactivé en test, il laisse passer le mot de passe si l'API ne répond pas.
- Publier ou accepter une demande devra vérifier `User::isVerified()` (voter / garde du workflow),
  lorsque ces fonctionnalités arriveront.
