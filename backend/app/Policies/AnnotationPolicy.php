<?php

namespace App\Policies;

use App\Models\Annotation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Règle 9 : une annotation appartient à un membre. Lui seul la modifie ou la supprime. Pour les autres,
 * 404 et pas 403 (contrat) : « interdit » avouerait que cette annotation existe. Les annotations publiques
 * se lisent avec la page (GET /app/pages/{adresse}, V14), qui n'en montre jamais une privée ou masquée.
 * Pas d'exception pour l'admin : il masque (Filament, A4), il ne réécrit pas.
 */
class AnnotationPolicy
{
    /**
     * Une méthode par action. Laravel l'appelle tout seul grâce à #[Authorize('update', 'annotation')] sur le
     * contrôleur, en lui passant le membre connecté et l'annotation de l'URL. allow() laisse passer ;
     * denyAsNotFound() arrête la requête par un 404.
     */
    public function update(User $user, Annotation $annotation): Response
    {
        // condition ? si vrai : si faux. === compare valeur ET type (deux entiers ici).
        return $annotation->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function delete(User $user, Annotation $annotation): Response
    {
        return $annotation->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
