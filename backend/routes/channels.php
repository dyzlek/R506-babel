<?php

use Illuminate\Support\Facades\Broadcast;

/*
| Les channels PRIVÉS du temps réel, et qui a le droit de les écouter. Quand le front s'abonne à un channel privé,
| Echo appelle /api/broadcasting/auth avec le jeton du membre (déclaré dans bootstrap/app.php, withBroadcasting) ;
| Laravel cherche ici le channel et appelle la fonction : true = abonnement signé, false = 403.
|
| Un channel public (la recherche réseau, « recherche-reseau.{identifiant} ») n'a rien à faire ici : tout le monde
| peut l'écouter, son identifiant aléatoire suffit.
*/

// Un channel par membre (créé par install:broadcasting) : seul le membre lui-même l'écoute. $user est le membre
// reconnu par auth:sanctum ; $id vient du nom du channel. Comparés en texte : l'un est un entier, l'autre une chaîne.
Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});
