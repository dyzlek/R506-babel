<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Événement « terminee » du canal recherche-reseau.{identifiant} (schéma EvenementTerminee) : toutes les tâches
 * sont finies. De quoi afficher le bilan « 7 pairs sur 9 ont répondu ».
 */
// Un événement diffusé : RechercheReseauTerminee::dispatch(...) l'envoie à Reverb, qui le pousse par
// WebSocket aux navigateurs abonnés au canal. Les trois méthodes disent où (broadcastOn), sous quel nom
// (broadcastAs) et quoi (broadcastWith).
class RechercheReseauTerminee implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @param  list<string>  $absents  sans réponse, occupés ou hors ligne */
    public function __construct(
        public string $identifiant,
        public int $interroges,
        public int $ontRepondu,
        public array $absents,
    ) {}

    public function broadcastOn(): Channel
    {
        // Channel : un canal public (pas d'authentification pour s'y abonner). PrivateChannel en demanderait une.
        return new Channel('recherche-reseau.'.$this->identifiant);
    }

    public function broadcastAs(): string
    {
        return 'terminee';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'identifiant' => $this->identifiant,
            'interroges' => $this->interroges,
            'ont_repondu' => $this->ontRepondu,
            'absents' => $this->absents,
        ];
    }
}
