# 01 · Installer l'API et Sanctum (issue #6)

## Ce qui est fait

`php artisan install:api` a ajouté :

- `routes/api.php`, chargé par `bootstrap/app.php` avec le groupe de middlewares `api` (sans session ni CSRF). Le préfixe était `/api` ; c'est **`/api/v1`** depuis le contrat commun (`apiPrefix: 'api/v1'`), et `/api/v1/app` pour l'application web ;
- **Sanctum 4** et la table `personal_access_tokens` ;
- le trait `HasApiTokens` sur `User` (méthode `createToken()`).

Toutes nos routes sont dans un groupe `Route::name('api.')` : leurs noms commencent par `api.` (`api.pages.show`…).

## Pourquoi

- **Une API JSON, pas des pages Blade** : le front est en Angular, et les neuf autres bibliothèques appellent la même API. Blade ne sert qu'au back-office (Filament).
- **Préfixer les noms de routes** : `routes/web.php` a aussi des routes nommées (`home`, `auth.github.*`). Sans préfixe, deux routes du même nom s'écraseraient sans prévenir.
- **Une version dans le chemin** (`v1`) : si le contrat change un jour en cassant les clients, une `v2` pourra vivre à côté de la `v1` le temps que tout le monde suive.
- **Sanctum plutôt que Passport** : Sanctum donne des jetons simples, ce que demande le contrat. Passport (OAuth 2 complet) servirait si des applications tierces devaient demander l'accès au compte d'un membre. Ce n'est pas notre cas.
- Avant Laravel 11, ces réglages étaient dans `app/Http/Kernel.php`. Ils sont maintenant dans `bootstrap/app.php`.

## Pour l'oral

- *Où voir toutes les routes ?* `php artisan route:list --path=api`. C'est la première chose à faire devant une 404.
- *Pourquoi pas de CSRF sur l'API ?* Le navigateur envoie un cookie tout seul, même depuis un autre site : c'est ce qui rend une attaque CSRF possible. Un jeton dans `Authorization`, lui, n'est envoyé que par le code qui le possède. L'API n'accepte aucun cookie (voir [11](11-comptes.md)).
