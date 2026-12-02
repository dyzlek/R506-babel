# 29 · L'état du réseau dans le back-office (issue #32, partie écran : A9)

## Ce qui est fait

Page Filament **État du réseau** (`/admin/reseau`, `app/Filament/Resources/Bibliotheques/`), **en lecture seule** : une ligne par bibliothèque de la table `bibliotheques`.

Colonnes : identifiant, nom, « ici » (notre bibliothèque), **état** (en ligne en vert, hors ligne en rouge, inconnu en gris), **échecs de suite**, dernier contact (« il y a 5 minutes »), URL, **clé changée le** (en rouge). Filtre par état.

## Pourquoi

- **A9** demande trois choses : le lien avec l'annuaire, les bibliothèques qui répondent, les clés qui ont changé. Les colonnes viennent du MLD (règle 6) : `etat`, `echecs_consecutifs`, `dernier_contact_le`, `cle_changee_le`.
- **Une clé changée est grave** : les adresses enregistrées vers cette bibliothèque ne désignent plus les mêmes textes. D'où la couleur.
- **Pas de bouton « bloquer »** : le CDC écarte toute liste blanche ou noire, le réseau est ouvert en lecture.
- **Lecture seule** : ces lignes sont écrites par des tâches automatiques (annuaire, contrôle des pairs), pas à la main.

## Qui remplit ces lignes (2 décembre)

Deux tâches planifiées toutes les 5 minutes, décrites dans la [fiche 32](32-reseau.md) :

- **#31 l'annonce** (`reseau:annoncer`) : la liste des pairs, leur URL, leur empreinte, la date de leur dernière annonce (`vue_annuaire_le`) ;
- **#32 le contrôle** (`reseau:controler`) : l'identité de chaque pair, en parallèle, 2 secondes au plus ; hors ligne au **3e** échec de suite, un 429 ne compte pas ; `cle_changee_le` daté si l'empreinte change.

Les appels faits pour l'application web (lire une page, chercher) comptent aussi leurs échecs, avec les mêmes règles (`App\Reseau\ClientPair`).
