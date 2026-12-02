<?php

/*
 * CORS : quels sites ont le droit de LIRE les réponses de notre serveur depuis un navigateur.
 *
 * Notre front Angular (localhost:4200 en développement) n'a pas la même origine que le serveur
 * (localhost:8000). Il envoie son jeton dans « Authorization: Bearer … », jamais un cookie (contrat) :
 * supports_credentials reste donc à faux, et on nomme quand même l'origine au lieu de mettre une étoile.
 *
 * Les autres bibliothèques ne sont pas concernées : elles appellent notre API de serveur à serveur,
 * et un serveur n'applique pas CORS. Seul notre front a besoin d'être nommé ici.
 */

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    // L'adresse du front vient de la configuration (FRONTEND_URL dans le .env), jamais de la requête.
    'allowed_origins' => [config('app.frontend_url')],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    // Par défaut, un navigateur cache ces en-têtes au JavaScript d'une autre origine : le délai à attendre
    // après un 429, et le nom du fichier d'export (M11).
    'exposed_headers' => ['Retry-After', 'Content-Disposition'],

    'max_age' => 0,

    'supports_credentials' => false,

];
