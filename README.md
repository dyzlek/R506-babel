# La Bibliothèque de Babel en réseau

[![tests](https://github.com/dyzlek/R506-babel/actions/workflows/tests.yml/badge.svg)](https://github.com/dyzlek/R506-babel/actions/workflows/tests.yml)

Projet fil rouge du BUT MMI 3, parcours Développement web et dispositifs interactifs, IUT de Béziers.

## Le projet

Inspirée de la nouvelle de Borges, la bibliothèque contient **toutes les pages possibles** de 3 200 caractères, écrites avec 29 symboles (a à z, espace, virgule, point). Rien n'est stocké : un moteur calcule la page à partir de son adresse, et retrouve l'adresse d'une page qui contient un texte donné.

Chaque étudiant code sa propre bibliothèque, avec sa propre clé : la même adresse n'affiche pas le même texte d'une bibliothèque à l'autre. Les bibliothèques se parlent par une **API publique commune**, pour chercher un texte sur tout le réseau, lire une page chez une autre bibliothèque ou partager les textes bannis.

## Stack

| Partie | Technologies | Module |
|---|---|---|
| Serveur | Laravel 13, PHP 8.3+ avec GMP, SQLite, Sanctum, Filament, Reverb, Pest | R5.06 |
| Application web | Angular, TypeScript, Tailwind CSS, Echo | R5.05 |
| Moteur (fourni) | [`but-mmi-beziers/babel-moteur`](https://github.com/BUT-MMI-Beziers/moteur-bibliotheque-babel) | |

## Où on en est

Le suivi détaillé est sur le [tableau du projet](https://github.com/users/dyzlek/projects/4), avec les [issues](https://github.com/dyzlek/R506-babel/issues) rangées par [milestone](https://github.com/dyzlek/R506-babel/milestones).

- [x] Cahier des charges final (15 novembre 2026)
- [x] Moteur installé, fonctions du serveur (normaliser, valider, page au hasard)
- [x] Les 14 tables, comptes, contenus des membres, modération
- [x] Back-office Filament
- [x] Contrat d'API commun v1.1.0 : les 55 routes, comparées au contrat dans les tests ; testeur de l'annuaire 62/62
- [x] Réseau : annuaire, contrôle des pairs, recherche sur les pairs, textes bannis partagés, temps réel (Reverb)
- [x] Rendu R5.06 : tag `r506`
- [ ] Application web Angular

## Démarrer

Prérequis : PHP 8.3+ avec les extensions `gmp`, `intl` et `mbstring`, Composer, Node.js 22+.

Trois commandes, **depuis la racine du dépôt** :

```bash
git clone https://github.com/dyzlek/R506-babel.git
cd R506-babel
composer install                     # installe backend/, puis prépare .env, APP_KEY, BABEL_KEY et la base SQLite
php artisan migrate:fresh --seed     # base neuve et données de démo
php artisan test                     # sans npm ni build
```

Le projet Laravel est dans `backend/` (le front Angular viendra dans `frontend/`). À la racine, `composer.json` ne fait que l'installer, et `artisan` relaie les commandes vers `backend/`. `composer install` lance `php artisan babel:preparer`, qui **n'écrase jamais rien** : il crée `.env` s'il manque, tire `APP_KEY` et `BABEL_KEY` si elles sont vides (une `BABEL_KEY` remplacée changerait le texte de toutes les adresses déjà partagées) et crée la base SQLite. `php artisan babel:verifier` doit finir par « Tout est prêt ».

Pour voir le serveur : `php artisan serve`, puis http://localhost:8000 (accueil) et http://localhost:8000/admin (back-office). Pas de `npm` : le serveur n'a pas de front à construire.

Sur un serveur ouvert, sans les comptes de démo (mot de passe « password ») : `php artisan migrate`, puis `php artisan babel:admin vous@exemple.fr --pseudo=vous` crée le premier administrateur (mot de passe demandé sans écho, deux fois) ou promeut un compte existant. Le détail est dans [`backend/README.md`](backend/README.md).

> La clé `BABEL_KEY` ne se commite jamais. Seule son empreinte se publie.

## Organisation du dépôt

| Dossier | Contenu |
|---|---|
| [`backend/`](backend/) | serveur Laravel : moteur, API interne et publique, back-office, tâches de fond |
| [`bruno/`](bruno/) | collection [Bruno](https://www.usebruno.com/) pour essayer l'API (environnement `local`) |
| [`frontend/`](frontend/) | application web Angular (à venir) |
| [`docs/contrat/`](docs/contrat/) | contrat d'API commun (il fait foi), annuaire, testeur et évaluation |
| [`docs/plan-du-code.md`](docs/plan-du-code.md) | où trouver quoi dans `backend/`, et le chemin de trois requêtes de bout en bout |
| [`docs/ecarts-au-contrat.md`](docs/ecarts-au-contrat.md) | ce qui est à côté du contrat (back-office, connexion GitHub sans route en plus) et pourquoi |
| [`docs/fonctionnalites/`](docs/fonctionnalites/) | une fiche par fonctionnalité : ce qui est fait, pourquoi, comment c'est testé |
| [`docs/cahier-des-charges.md`](docs/cahier-des-charges.md) | cahier des charges final : stories, fonctions du moteur, modèle de données, architecture |
| [`docs/atelier/`](docs/atelier/) | énoncé de l'atelier et livrables du groupe (5 novembre) : user stories, MLD, architecture C4 |

## Calendrier

| Date | Serveur (R5.06) | Application web (R5.05) |
|---|---|---|
| Mar 17 nov | Moteur et plateforme, API REST, OAuth | |
| Ven 20 nov | Tests automatisés, intégration continue | |
| Mer 2 déc | Réseau : requêtes parallèles, cache, WebSocket | |
| Jeu 3 déc, 23 h 59 | **Rendu du code** : tag `r506` | |
| Ven 4 déc | **Oral R5.06** | Angular, TypeScript, Tailwind |
| Mer 16 déc | | Services, signals, formulaires réactifs |
| Jeu 17 déc | | Authentification côté front |
| Ven 8 jan | | Recherche réseau, temps réel, SSR |
| Jeu 21 jan | | **Évaluation** : démo et oral |
