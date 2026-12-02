<?php

/*
 * Issue #28 (M8, règle 12) : l'historique des recherches d'un membre.
 * Issue #30 (A11, règle 21) : les compteurs par jour et les statistiques du back-office.
 * Issue #26 (A10) : la limite de débit de l'API publique, réglable.
 */

use App\Babel\Statistiques;
use App\Enums\EtatBibliotheque;
use App\Enums\StatutTexteBanni;
use App\Filament\Widgets\EtatDuReseau;
use App\Filament\Widgets\StatistiquesBibliotheque;
use App\Models\ActiviteJour;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\LienCourt;
use App\Models\Recherche;
use App\Models\Reglage;
use App\Models\TexteBanni;
use App\Models\User;

beforeEach(function () {
    $this->ici = Bibliotheque::factory()->locale()->create();
    $this->membre = User::factory()->create();
});

describe('M8 : historique des recherches', function () {
    test('la recherche d\'un membre est gardée, normalisée, sans l\'adresse', function (string $mode, string $texte, string $garde) {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson('/api/v1/app/recherches', ['texte' => $texte, 'mode' => $mode])
            ->assertOk();

        $this->actingAs($this->membre, 'sanctum')
            ->getJson('/api/v1/app/moi/recherches')
            ->assertOk()
            ->assertJsonPath('elements.0.texte', $garde)
            ->assertJsonPath('elements.0.mode', $mode)
            ->assertJsonPath('elements.0.portee', 'locale')
            ->assertJsonMissingPath('elements.0.adresse');
    })->with([
        'exact' => ['exact', 'La Bibliothèque', 'la bibliotheque'],
        'bruit' => ['bruit', 'La Bibliothèque', 'la bibliotheque'],
        'page' => ['page', str_repeat('a', 3200), str_repeat('a', 3200)],
    ]);

    test('celle d\'un visiteur ne laisse qu\'un compteur', function () {
        $this->postJson('/api/v1/app/recherches', ['texte' => 'babel', 'mode' => 'exact'])->assertOk();

        expect(Recherche::query()->count())->toBe(0)
            ->and(ActiviteJour::query()->find(now()->toDateString())?->recherches)->toBe(1);
    });

    test('celle d\'un pair ne laisse rien du tout, même avec un jeton de membre', function () {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson('/api/v1/recherches', ['texte' => 'babel', 'mode' => 'exact'])->assertOk();

        expect(Recherche::query()->count())->toBe(0)
            ->and(ActiviteJour::query()->count())->toBe(0);
    });

    test('je n\'efface que mes recherches, une par une', function () {
        $mienne = Recherche::factory()->for($this->membre)->create();
        $autre = Recherche::factory()->create();
        $effacer = fn (string|int $id) => $this->actingAs($this->membre, 'sanctum')
            ->deleteJson("/api/v1/app/moi/recherches/{$id}");

        $effacer($autre->id)->assertNotFound()->assertJsonPath('erreurs.0.champ', 'id');
        $effacer('abc')->assertNotFound();
        $effacer($mienne->id)->assertNoContent();

        expect(Recherche::query()->pluck('id')->all())->toBe([$autre->id]);
    });

    test('vider mon historique ne touche pas à celui des autres', function () {
        Recherche::factory()->count(2)->for($this->membre)->create();
        $autre = Recherche::factory()->create();

        foreach (range(1, 2) as $i) { // la deuxième fois, il est déjà vide : 204 aussi
            $this->actingAs($this->membre, 'sanctum')->deleteJson('/api/v1/app/moi/recherches')->assertNoContent();
        }

        expect(Recherche::query()->pluck('id')->all())->toBe([$autre->id]);
    });
});

describe('A11 : statistiques', function () {
    test('lire une page ajoute 1 au compteur du jour, par une porte ou l\'autre ; tirer au hasard, non', function () {
        $this->getJson('/api/v1/pages/0-w1-s1-v1:1')->assertOk();
        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:2')->assertOk();
        $this->getJson('/api/v1/app/hasard')->assertOk();

        expect(ActiviteJour::query()->count())->toBe(1)
            ->and(ActiviteJour::query()->find(now()->toDateString())?->pages_lues)->toBe(2);
    });

    test('les chiffres du tableau de bord', function () {
        ActiviteJour::query()->create(['jour' => now()->subDays(2)->toDateString(), 'pages_lues' => 10, 'recherches' => 4]);
        ActiviteJour::query()->create(['jour' => now()->subDays(30)->toDateString(), 'pages_lues' => 999, 'recherches' => 999]);
        $this->membre->forceFill(['derniere_connexion_le' => now()])->save();
        $page = Adresse::enregistrer($this->ici, '0-w1-s1-v1:1');
        LienCourt::factory()->parUnMembre($this->membre)->for($page)->create(['visites' => 12]);

        $stats = app(Statistiques::class);

        expect($stats->comptes())->toBe(1)
            ->and($stats->membresActifs())->toBe(1)
            ->and($stats->pagesLues())->toBe(10) // la ligne d'il y a 30 jours n'entre pas dans les 7 jours
            ->and($stats->recherches())->toBe(4)
            ->and($stats->pagesLuesParJour())->toBe([0.0, 0.0, 0.0, 0.0, 10.0, 0.0, 0.0])
            ->and($stats->pagesLesPlusPartagees()->first()?->ecriture())->toBe('0-w1-s1-v1:1');
    });

    test("A7, A9 : l'état du réseau ne compte que les pairs de l'annuaire", function () {
        $vu = ['vue_annuaire_le' => now()];
        Bibliotheque::factory()->create([...$vu, 'etat' => EtatBibliotheque::EnLigne]);
        Bibliotheque::factory()->create([...$vu, 'etat' => EtatBibliotheque::EnLigne, 'cle_changee_le' => now()]);
        $eteinte = Bibliotheque::factory()->create([...$vu, 'etat' => EtatBibliotheque::HorsLigne]);
        Bibliotheque::factory()->create(['vue_annuaire_le' => null, 'etat' => EtatBibliotheque::EnLigne]); // jamais vue dans l'annuaire
        $propose = TexteBanni::factory()->for($eteinte, 'origine')->create(['texte' => 'a examiner', 'empreinte' => hash('sha256', 'a examiner')]);
        $propose->forceFill(['statut' => StatutTexteBanni::Propose, 'decide_le' => null])->save();
        TexteBanni::factory()->for($this->ici, 'origine')->create(['texte' => 'deja applique', 'empreinte' => hash('sha256', 'deja applique')]);

        $stats = app(Statistiques::class);

        expect($stats->reseau())->toBe(['connus' => 3, 'en_ligne' => 2, 'hors_ligne' => 1, 'cles_changees' => 1])
            ->and($stats->textesBannisAExaminer())->toBe(1);
    });

    test('le tableau de bord du back-office affiche les chiffres de la bibliothèque et du réseau', function () {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSeeLivewire(StatistiquesBibliotheque::class)
            ->assertSeeLivewire(EtatDuReseau::class);
    });
});

/** Use les 60 requêtes d'une minute, le minimum que le contrat promet. */
function epuiserLeQuota(array $entetes = []): void
{
    foreach (range(1, 60) as $i) {
        test()->getJson('/api/v1/identite', $entetes)->assertOk();
    }
}

describe('A10 : limite de débit', function () {
    test('le quota se règle, mais jamais en dessous des 60 requêtes par minute du contrat', function () {
        Reglage::ecrire(Reglage::QUOTA_API, '3');

        epuiserLeQuota();
        $this->getJson('/api/v1/collections') // toutes les routes de la porte réseau partagent ce compteur
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('erreurs.0.code', 'ERR_TOO_MANY_REQUESTS');
    });

    test('la porte application a son propre compteur, et un membre a le sien', function () {
        Reglage::ecrire(Reglage::QUOTA_API, '60');

        epuiserLeQuota();
        $this->getJson('/api/v1/identite')->assertTooManyRequests();

        $this->getJson('/api/v1/app/hasard')->assertOk();
        $this->actingAs($this->membre, 'sanctum')->getJson('/api/v1/identite')->assertOk();
    });

    test('derrière notre tunnel (ngrok), chaque pair est compté avec sa vraie adresse IP', function () {
        Reglage::ecrire(Reglage::QUOTA_API, '60');

        // La requête arrive de 127.0.0.1 (le tunnel), l'adresse du pair est dans X-Forwarded-For.
        epuiserLeQuota(['X-Forwarded-For' => '203.0.113.1']);

        $this->getJson('/api/v1/identite', ['X-Forwarded-For' => '203.0.113.1'])->assertTooManyRequests();
        $this->getJson('/api/v1/identite', ['X-Forwarded-For' => '203.0.113.2'])->assertOk();
    });

    test('sans tunnel, X-Forwarded-For est ignoré : l\'inventer ne contourne pas la limite', function () {
        Reglage::ecrire(Reglage::QUOTA_API, '60');
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7']);

        epuiserLeQuota(['X-Forwarded-For' => '203.0.113.1']);

        $this->getJson('/api/v1/identite', ['X-Forwarded-For' => '203.0.113.2'])->assertTooManyRequests();
    });

    test('les routes des membres (/app/moi) ne sont pas sous ce quota', function () {
        Reglage::ecrire(Reglage::QUOTA_API, '60');

        foreach (range(1, 61) as $i) {
            $this->actingAs($this->membre, 'sanctum')->getJson('/api/v1/app/moi/marque-pages')->assertOk();
        }
    });
});
