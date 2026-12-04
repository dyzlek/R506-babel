<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * L'événement d'essai du cours WebSocket : un message envoyé à un seul membre, sur son channel privé.
 * Il sert à vérifier toute la chaîne (Laravel → file → Reverb → Echo dans Angular), rien d'autre.
 *
 * ShouldBroadcast (et non ShouldBroadcastNow) : l'envoi passe par la file d'attente (QUEUE_CONNECTION=database),
 * il faut donc « php artisan queue:work » (ou « composer run dev », qui le lance). La requête HTTP répond tout de
 * suite, sans attendre Reverb. Les événements de la recherche réseau, eux, partent déjà depuis une tâche en file :
 * ils sont en ShouldBroadcastNow pour ne pas repasser par la file une deuxième fois.
 */
class TestEvent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** Les paramètres de dispatch() sont ceux de ce constructeur. */
    public function __construct(
        public User $user,
        public string $message,
    ) {}

    /**
     * Sur quel channel l'événement part : le channel privé du membre. Le droit d'écouter est vérifié dans
     * routes/channels.php, au moment où le front s'abonne (/api/broadcasting/auth).
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('App.Models.User.'.$this->user->id),
        ];
    }

    /**
     * Ce qui part au front. Sans cette méthode, toutes les propriétés publiques partiraient, dont le modèle User
     * entier (email, rôle…) : on choisit. Notre table users a « pseudo » à la place de « name ».
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'message' => $this->message,
            'user' => $this->user->only(['id', 'pseudo']),
        ];
    }

    /** Le nom court que le front écoute, avec un point devant : listen('.TestEvent', …). */
    public function broadcastAs(): string
    {
        return 'TestEvent';
    }
}
