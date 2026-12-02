# 26 · Statistiques par jour (issue #30 : A11, règle 21)

## Ce qui est fait

**Les compteurs** : `ActiviteJour::compter('pages_lues' | 'recherches')`, appelé par :

- lire une page, par une porte ou l'autre (`GET /api/v1/pages/{adresse}`, `GET /api/v1/app/pages/{adresse}`) → `pages_lues`. Tirer une page au hasard ne compte pas : c'est la lecture qui suit qui compte ;
- `POST /api/v1/app/recherches` → `recherches` (membres et visiteurs). Les recherches des pairs, sur la porte réseau, ne comptent pas.

**Les chiffres** : `App\Babel\Statistiques` :

| Méthode | Source |
|---|---|
| `comptes()` | `users` |
| `membresActifs()` | connectés dans les 30 derniers jours (`derniere_connexion_le`) |
| `pagesLues(7)`, `recherches(7)`, `pagesLuesParJour(7)` | `activites_jour` |
| `signalementsEnAttente()` | `signalements` |
| `pagesLesPlusPartagees(5)` | adresses dont les liens courts ont le plus de visites |

**L'écran** : sur le tableau de bord de `/admin`, trois widgets Filament :

- `StatistiquesBibliotheque` : comptes et membres actifs, pages lues et recherches sur 7 jours (avec un petit graphique), signalements en attente ;
- `EtatDuReseau` (ajouté le 2 décembre, A7 et A9) : pairs en ligne sur pairs connus, pairs hors ligne, clés changées, textes bannis relevés chez les pairs et encore à examiner (lien vers `/admin/textes-bannis`). Les chiffres viennent de ce que tiennent l'annonce et le contrôle des pairs : afficher le tableau de bord n'appelle aucun pair ;
- `PagesLesPlusPartagees` (tableau).

## Pourquoi

- **Règle 21 : des compteurs par jour, pas une ligne par lecture.** Une ligne par page lue ferait des millions de lignes, et des données personnelles (qui a lu quoi) pour rien.
- **`upsert` pour compter** : **une** requête qui crée la ligne du jour si elle manque, sinon fait `+ 1` dans la base. Deux lectures simultanées ne perdent pas de visite, ce qui arriverait avec « lire 41, écrire 42 » fait à deux.
- **Une page au hasard compte comme une page lue** : le visiteur la lit.
- **« Actif » = connecté dans les 30 derniers jours** : le CDC ne le définit pas. **Choix du groupe**, une constante (`Statistiques::JOURS_ACTIF`).
- **« Pages les plus partagées » = visites des liens courts** : un lien court est la seule trace d'un partage, et `visites` existe déjà (règle 11).
- **Le calcul à part des widgets** : on teste les chiffres sans écran, l'écran ne fait qu'afficher.

## Tests

`tests/Feature/Api/HistoriqueEtStatistiquesTest.php`, bloc « A11 » : lire une page ajoute 1 au compteur du jour sans créer d'autre ligne ; les chiffres du tableau de bord (la ligne d'il y a 30 jours n'entre pas dans les 7 jours).
