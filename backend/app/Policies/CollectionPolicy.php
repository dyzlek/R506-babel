<?php

namespace App\Policies;

use App\Models\Collection;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Autorisation des collections du membre (M4, M5). auth:sanctum dit QUI (401), cette Policy dit
 * s'il a le DROIT. Refus en 404 et pas en 403 (contrat) : « interdit » avouerait que la collection existe.
 *
 * Ici, seul l'auteur voit, modifie et supprime sa collection, publique ou non. Les autres lisent les
 * collections publiques (V13, B3) par des routes à part, qui n'en montrent jamais une privée ou masquée.
 */
class CollectionPolicy
{
    public function view(User $user, Collection $collection): Response
    {
        return $collection->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Collection $collection): Response
    {
        return $collection->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function delete(User $user, Collection $collection): Response
    {
        return $collection->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
