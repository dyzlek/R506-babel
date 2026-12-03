<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Événement « resultat » du canal recherche-reseau.{identifiant} (schéma EvenementResultat) : un pair a répondu,
 * ou a échoué. Publié par le serveur temps réel (Reverb, protocole Pusher) ; sans lui (BROADCAST_CONNECTION=log
 * ou null), l'application web relit GET /app/recherches-reseau/{identifiant}.
 *
 * Canal public : l'identifiant est un UUID v4 tiré par l'application web, impossible à deviner.
 * ShouldBroadcastNow : publié tout de suite, depuis la tâche du pair, sans repasser par la file.
 */
// Un événement diffusé par WebSocket : voir RechercheReseauTerminee pour les trois méthodes.
class ResultatRechercheReseau implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @param  array<string, mixed>  $resultat  schéma ResultatPair */
    public function __construct(
        public string $identifiant,
        public array $resultat,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel('recherche-reseau.'.$this->identifiant);
    }

    public function broadcastAs(): string
    {
        return 'resultat';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['identifiant' => $this->identifiant, 'resultat' => $this->resultat];
    }
}
