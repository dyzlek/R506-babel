<?php

/*
| Notre bibliothèque dans le réseau.
|
| L'identifiant, le nom et la description ne servent qu'à créer la ligne locale de la table BIBLIOTHEQUE
| (Bibliotheque::locale()). Ensuite, la base fait foi : l'administrateur y change le nom et la description (A8).
|
| env() seulement dans ce dossier : après « php artisan config:cache », il renvoie null partout ailleurs.
| La clé du moteur n'est pas ici : elle reste dans BABEL_KEY, et seule son empreinte est publiée.
*/

// Un fichier de config rend un tableau. Ailleurs, on lit une valeur par config('bibliotheque.nom') :
// le nom du fichier, un point, puis la clé. env('X', défaut) lit la variable X du .env.
return [
    // Identifiant stable, donné par l'annuaire (2 à 32 caractères). Chaque étudiant a le sien : cette valeur
    // de départ est à remplacer dans le .env AVANT de créer la base.
    'identifiant' => env('BIBLIOTHEQUE_IDENTIFIANT', 'babel-3'),

    'nom' => env('BIBLIOTHEQUE_NOM', env('APP_NAME', 'Bibliothèque de Babel')),

    'description' => env('BIBLIOTHEQUE_DESCRIPTION'),

    // Adresse publique de notre application web, publiée dans l'identité pour que les pairs puissent y
    // renvoyer (V16, V21). Vide : null dans la réponse, nous n'en avons pas en ligne.
    'application_web' => env('BIBLIOTHEQUE_APPLICATION_WEB') ?: null,

    // A6 · B5 : jeton réseau, commun à toutes les bibliothèques, remis par la plateforme. Seulement dans le
    // .env, jamais dans le dépôt ni en base. Vide : la route des textes bannis refuse tout le monde.
    'jeton_reseau' => env('BABEL_JETON_RESEAU'),

    // L'annuaire (un carnet d'adresses : aucune page ni recherche ne passe par lui) et le secret d'annonce,
    // qui prouve que c'est bien notre bibliothèque qui s'annonce. Le secret ne circule jamais entre pairs.
    'annuaire' => env('BABEL_ANNUAIRE', 'https://web-mmi2.iutbeziers.fr/~damien.marill/babel'),
    'secret_annonce' => env('BABEL_SECRET_ANNONCE'),

    // Le contrat d'API commun : les réponses des pairs y sont comparées avant d'être utilisées.
    'fichier_contrat' => env('BABEL_FICHIER_CONTRAT', base_path('../docs/contrat/openapi.yaml')),

    // Règle 11 : un lien court créé sans compte expire toujours. C'est la durée maximale, au choix de chaque
    // bibliothèque : 30 jours (issue #21).
    'jours_avant_expiration_lien_visiteur' => (int) env('LIEN_VISITEUR_JOURS', 30),
];
