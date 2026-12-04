<?php

use App\Events\TestEvent;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;

/*
| Cours WebSocket : la route d'autorisation des channels privés (/api/broadcasting/auth, avec un jeton Bearer),
| le channel privé de chaque membre, et l'événement d'essai TestEvent. Aucun serveur Reverb n'est lancé : on
| vérifie ce que Laravel décide et ce qu'il enverrait, pas le transport.
*/

/**
 * phpunit.xml met BROADCAST_CONNECTION=null, et le pilote « null » accepte tout sans rien vérifier. Pour tester
 * la vraie décision, on passe sur le pilote reverb avec des clés jetables (signer un abonnement ne contacte
 * aucun serveur), puis on recharge routes/channels.php sur ce nouveau pilote.
 */
function avecReverb(): void
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'cle-de-test',
        'broadcasting.connections.reverb.secret' => 'secret-de-test',
        'broadcasting.connections.reverb.app_id' => '1',
    ]);
    Broadcast::forgetDrivers();
    require base_path('routes/channels.php');
}

/** Ce qu'Echo envoie pour s'abonner à un channel privé. */
function abonnement(int $id): array
{
    return ['socket_id' => '1234.5678', 'channel_name' => 'private-App.Models.User.'.$id];
}

describe('route d\'autorisation des channels privés', function () {
    beforeEach(fn () => avecReverb());

    it('est sous /api, avec auth:sanctum', function () {
        $route = collect(app('router')->getRoutes()->getRoutes())
            ->first(fn ($route) => $route->uri() === 'api/broadcasting/auth');

        expect($route)->not->toBeNull()
            ->and($route->gatherMiddleware())->toContain('api', 'auth:sanctum');
    });

    it('refuse un visiteur sans jeton (401)', function () {
        $this->postJson('/api/broadcasting/auth', abonnement(1))->assertUnauthorized();
    });

    it('signe l\'abonnement d\'un membre à son propre channel', function () {
        $membre = User::factory()->create();

        $this->withToken($membre->createToken('test')->plainTextToken)
            ->postJson('/api/broadcasting/auth', abonnement($membre->id))
            ->assertOk()
            ->assertJsonStructure(['auth']);
    });

    it('refuse le channel d\'un autre membre (403)', function () {
        $membre = User::factory()->create();
        $autre = User::factory()->create();

        $this->withToken($membre->createToken('test')->plainTextToken)
            ->postJson('/api/broadcasting/auth', abonnement($autre->id))
            ->assertForbidden();
    });
});

describe('TestEvent', function () {
    it('part sur le channel privé du membre, sous le nom court TestEvent', function () {
        $membre = User::factory()->create();
        $evenement = new TestEvent($membre, 'Bonjour');

        expect($evenement->broadcastOn())->toEqual([new PrivateChannel('App.Models.User.'.$membre->id)])
            ->and($evenement->broadcastAs())->toBe('TestEvent');
    });

    it('n\'envoie que le message, l\'id et le pseudo (jamais l\'email)', function () {
        $membre = User::factory()->create();

        expect((new TestEvent($membre, 'Bonjour'))->broadcastWith())->toBe([
            'message' => 'Bonjour',
            'user' => ['id' => $membre->id, 'pseudo' => $membre->pseudo],
        ]);
    });

    it('est envoyé par POST /api/v1/app/ws-test au membre connecté', function () {
        Event::fake([TestEvent::class]);
        $membre = User::factory()->create();

        $this->actingAs($membre, 'sanctum')->postJson('/api/v1/app/ws-test')->assertNoContent();

        Event::assertDispatched(TestEvent::class, fn (TestEvent $e) => $e->user->is($membre)
            && $e->message === 'Hello depuis Laravel !');
    });

    it('refuse /api/v1/app/ws-test sans jeton (401)', function () {
        Event::fake([TestEvent::class]);

        $this->postJson('/api/v1/app/ws-test')->assertUnauthorized();

        Event::assertNotDispatched(TestEvent::class);
    });
});
