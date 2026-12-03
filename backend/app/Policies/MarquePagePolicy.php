<?php

namespace App\Policies;

use App\Models\MarquePage;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Autorisation (règle 7 : un marque-page est privé). auth:sanctum dit QUI envoie la requête (401) ;
 * cette Policy dit s'il a le DROIT. Refus en 404 et pas en 403 (contrat) : « interdit » avouerait que ce
 * marque-page existe. Laravel trouve la Policy tout seul : App\Policies\{Modèle}Policy.
 *
 * Pas d'exception pour l'administrateur : il modère ce qui est publié, et un marque-page ne l'est jamais.
 */
class MarquePagePolicy
{
    // $user : le membre connecté, donné par Laravel ; $marquePage : celui de l'URL. Response::allow() laisse passer.
    public function update(User $user, MarquePage $marquePage): Response
    {
        return $marquePage->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function delete(User $user, MarquePage $marquePage): Response
    {
        return $marquePage->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
