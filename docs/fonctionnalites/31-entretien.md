# 31 · Entretien : liens expirés, avatar local, tâches planifiées

## Nettoyer les liens courts expirés

- Commande **`php artisan liens-courts:nettoyer`** (`app/Console/Commands/NettoyerLiensCourts.php`) : efface les liens **de visiteurs** expirés **depuis plus de 30 jours**.
- Lancée **chaque nuit** (`routes/console.php`).
- **Pourquoi** : un lien expiré ne mènera plus jamais nulle part (règle 11). On ne l'efface pas tout de suite, car le contrat demande de répondre **410** (« a expiré ») et non 404 (« n'existe pas »). Au bout de 30 jours, le garder ne sert plus à rien. Ses signalements partent avec lui (cascade).
- **Jamais les liens des membres** : le contrat leur permet de choisir une date d'expiration, mais le lien reste à eux, avec son nombre de visites. Avant le 1er décembre, la commande effaçait tous les liens expirés. C'était sans conséquence tant que les liens des membres n'expiraient pas ; c'est devenu un bug avec le contrat, trouvé en relisant la commande. Un test le vérifie.

## Avatar du back-office dessiné ici

- `App\Filament\AvatarInitiales` : un rond avec les initiales du pseudo, en SVG dans une URL `data:`, branché par `->defaultAvatarProvider()` dans `AdminPanelProvider`.
- **Pourquoi** : par défaut, Filament demande l'image à ui-avatars.com en lui envoyant le nom de l'administrateur. Un pseudo est une donnée personnelle : on ne l'envoie pas à un tiers pour un dessin.
- Le pseudo passe par `htmlspecialchars` : un membre ne peut pas injecter du SVG par son pseudo.

## Les tâches planifiées

| Tâche | Quand | Fiche |
|---|---|---|
| `ReverifierPublications` (textes bannis, étape 2) | chaque nuit, et à chaque texte appliqué | [28](28-textes-bannis.md) |
| `liens-courts:nettoyer` | chaque nuit | ici |

Pour qu'elles tournent :

- **le planificateur** : `php artisan schedule:run` chaque minute (une tâche cron en production ; `php artisan schedule:work` en local) ;
- **la file d'attente** : `php artisan queue:work` (`QUEUE_CONNECTION=database`).

`php artisan schedule:list` montre ce qui est prévu.

## Tests

`tests/Feature/ModerationTest.php` : la commande efface les liens de visiteurs expirés et garde les autres ; l'avatar est une image `data:` avec les initiales.
