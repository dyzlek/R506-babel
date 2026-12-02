# backend : serveur de la bibliothèque (R5.06)

Laravel 13, PHP 8.3+ avec les extensions **GMP** et **intl**, SQLite. API REST qui suit le [contrat commun](../docs/contrat/openapi.yaml), jetons Sanctum, back-office Filament, tests Pest, client réseau, temps réel avec Reverb. Moteur fourni : `but-mmi-beziers/babel-moteur`.

Créé le 17 novembre 2026 avec la commande du tuto :

```bash
laravel new backend --livewire --pest --no-boost --npm --database=sqlite
```

## Installer le projet après un clone

Depuis la racine du dépôt (voir le [README principal](../README.md)) : `composer install`, `php artisan migrate:fresh --seed`, `php artisan test`. Ou bien ici, dans `backend/` :

```bash
composer install
php artisan babel:preparer           # .env, APP_KEY, BABEL_KEY, base SQLite : crée ce qui manque, n'écrase rien
php artisan migrate:fresh --seed     # attention : efface la base si elle existe déjà
php artisan babel:verifier           # doit finir par « Tout est prêt »
php artisan test
```

- Le seed crée les comptes `admin@example.com` et `test@example.com` (mot de passe `password`). **À changer avant de rendre le serveur accessible de l'extérieur.**
- Les tests n'ont besoin ni de la clé du `.env` : `phpunit.xml` a une clé de test, jetable.
- `composer test` lance Pint, PHPStan puis les tests, comme la CI.

Pour voir le serveur : `php artisan serve`, puis http://localhost:8000/admin (back-office). Pas de `npm` : l'application web est en Angular (dans `frontend/`), le serveur n'a que l'API et le back-office Filament.

**Pas de starter kit Blade.** Le projet est parti du starter kit Livewire (commande ci-dessus), mais ses pages (tableau de bord, réglages, connexion Blade, double authentification, passkeys) ne servaient pas à Babel : elles ont été retirées le 2 décembre, avec Fortify, Flux et Vite. Il reste l'API (`/api/v1`), le back-office (`/admin`, sa propre connexion) et la connexion GitHub (`/auth/github/…`).

## La clé du moteur

`BABEL_KEY` n'est que dans le `.env`, jamais dans Git. **Chaque étudiant a la sienne.** Une fois des adresses partagées, ne jamais relancer `babel:cle --force` : elles donneraient d'autres textes. La garder dans un gestionnaire de mots de passe, car une clé perdue, c'est une bibliothèque perdue. En production, la recopier telle quelle.

## Rejoindre le réseau

Dans le `.env`, **avant** de créer la base :

- `BIBLIOTHEQUE_IDENTIFIANT` : l'identifiant donné par l'annuaire (la valeur d'exemple est à remplacer) ;
- `BABEL_JETON_RESEAU` : le jeton réseau, remis par la plateforme ;
- `BABEL_SECRET_ANNONCE` : le secret d'annonce de ta bibliothèque, affiché une seule fois par l'annuaire ;
- `APP_URL` : l'URL publique du serveur (ngrok), celle que l'annuaire appellera.

Puis, en plus du serveur (`php artisan serve`) :

```bash
php artisan reseau:annoncer   # s'annoncer tout de suite, et recevoir la liste des pairs
php artisan queue:work        # les tâches de fond : recherche réseau (une tâche par pair), conversion des imports
php artisan schedule:work     # annonce et contrôle des pairs (5 min), relevé des textes bannis des pairs (15 min)
php artisan reverb:start      # le temps réel (WebSocket, port 8080) : résultats de la recherche réseau au fil de l'eau
```

Sans `queue:work`, une recherche réseau reste « en cours ». Sans `reverb:start`, elle marche quand même : l'application web relit son état (`GET /app/recherches-reseau/{identifiant}`). Sans `schedule:work`, les pairs ne sont plus vus en ligne au bout de 15 minutes. Le détail : [fiche 32](../docs/fonctionnalites/32-reseau.md).

Avant d'ouvrir le serveur avec ngrok : `APP_DEBUG=false`, sinon les erreurs 500 montrent des détails du serveur, et un nouveau mot de passe pour les comptes de démo.

Pour accepter les imports de 10 Mo du contrat, mettre `post_max_size=12M` dans le `php.ini`. La valeur par défaut de PHP est 8 Mo.

## Pour s'y retrouver

- [`docs/fonctionnalites/`](../docs/fonctionnalites/README.md) : une fiche par fonctionnalité ;
- [fiche 27](../docs/fonctionnalites/27-contrat-api-commun.md) : ce qui suit le contrat, ce qui reste à faire ;
- [`docs/correspondance-mld.md`](../docs/correspondance-mld.md) : du modèle de données aux tables.
