# 10 · L'intégration continue (issue #14)

## Ce qui est fait

`.github/workflows/tests.yml`, **à la racine du dépôt**, se lance à chaque push sur `main` et à chaque pull request :

1. PHP 8.5 avec **gmp** et **intl** ;
2. un `.env` neuf avec une `APP_KEY` et une `BABEL_KEY` **jetables** (`php artisan babel:cle` dans le job) ;
3. `composer ci:check` : **Pint** (style), **PHPStan niveau 7** (types), **Pest** (tests) ;
4. build Vite, **après** les tests : si un test avait besoin du build, la CI le montrerait. Le correcteur, lui, lance les tests sans build.

Dependabot met à jour les actions épinglées.

## Pourquoi

- **À la racine** : GitHub ne lit que `.github/` à la racine. Celui du starter kit (`backend/.github/`) a été déplacé.
- **Clé jetable, jamais la vraie** : la vraie `BABEL_KEY` ne doit sortir ni du serveur ni du gestionnaire de mots de passe. Pas même dans un secret GitHub : la CI n'a besoin que d'une clé, pas de *la* clé.
- **La même chaîne en local** : `composer test` dans `backend/` avant de pousser. Si ça passe chez soi, ça passe en CI.
- **PHPStan** attrape avant l'exécution ce que les tests ne couvrent pas (propriété inexistante, mauvais type). Exemple : il a repéré des `$recherche->mode->value` sans le type de l'enum déclaré sur le modèle.

## Les tests marchent après un simple clone

`phpunit.xml` et `tests/TestCase.php` fournissent tout ce dont les tests ont besoin :

- une **`BABEL_KEY` de test**, écrite en clair et jetable, qui n'est jamais celle de la bibliothèque ;
- **`withoutVite()`** : les pages Blade s'affichent sans les fichiers construits par Vite ;
- **`memory_limit` à 512 Mo**, pour les tests seulement. Chaque test redémarre Laravel avec Filament : la suite entière prend environ 122 Mo (mesuré), trop près des 128 Mo par défaut de PHP ;
- la langue française, quel que soit le `.env`.

## Pour l'oral

*Que se passe-t-il si un test échoue ?* La PR est marquée en rouge sur GitHub, on ne fusionne pas.
