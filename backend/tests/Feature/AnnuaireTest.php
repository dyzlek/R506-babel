<?php

/*
 * L'annuaire et le contrôle des pairs (#34, A9). Les deux commandes tournent toutes les 5 minutes
 * (routes/console.php) ; ici, l'annuaire et les pairs sont simulés avec Http::fake().
 */

use App\Enums\EtatBibliotheque;
use App\Models\Bibliotheque;
use Babel\Moteur\Moteur;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Bibliotheque::factory()->locale()->create(['identifiant' => 'babel-test']);
    config([
        'bibliotheque.annuaire' => 'https://annuaire.test/babel',
        'bibliotheque.secret_annonce' => 'secret-de-test',
        'app.url' => 'https://nous.test/',
    ]);
});

/** Une entrée « pairs » de la réponse de l'annuaire. */
function pairAnnonce(string $identifiant, array $avec = []): array
{
    return [
        'identifiant' => $identifiant,
        'nom' => ucfirst($identifiant),
        'url' => "https://$identifiant.test",
        'empreinte_cle' => hash('sha256', $identifiant),
        'contrat' => '1.1.0',
        'en_ligne' => true,
        'derniere_annonce_le' => now()->subMinute()->toIso8601String(),
        ...$avec,
    ];
}

function reponseAnnuaire(array $pairs, array $avertissements = []): array
{
    return ['bibliotheque' => pairAnnonce('babel-test'), 'pairs' => $pairs, 'annonce_suivante_s' => 300, 'avertissements' => $avertissements];
}

describe('reseau:annoncer', function () {
    it('s\'annonce avec le secret et notre URL publique, et range les pairs', function () {
        Http::fake(['annuaire.test/*' => Http::response(reponseAnnuaire([pairAnnonce('voisine'), pairAnnonce('babel-test')]))]);

        $this->artisan('reseau:annoncer')->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->url() === 'https://annuaire.test/babel/api/v1/annonce'
            && $r->hasHeader('Authorization', 'Bearer secret-de-test')
            && $r['url'] === 'https://nous.test'); // sans barre finale
        $voisine = Bibliotheque::query()->where('identifiant', 'voisine')->sole();
        expect($voisine)
            ->url_actuelle->toBe('https://voisine.test')
            ->etat->toBe(EtatBibliotheque::Inconnu) // pas encore contrôlé
            ->vue_annuaire_le->not->toBeNull()
            ->and(Bibliotheque::query()->count())->toBe(2); // nous-mêmes, dans la liste, ne sommes pas recopiés
    });

    it('note un changement de clé (A9) et oublie l\'état d\'une ancienne URL', function () {
        $voisine = Bibliotheque::factory()->create([
            'identifiant' => 'voisine', 'url_actuelle' => 'https://ancienne.test', 'etat' => EtatBibliotheque::HorsLigne,
            'echecs_consecutifs' => 3, 'empreinte_cle' => hash('sha256', 'ancienne'), 'cle_changee_le' => null,
        ]);
        Http::fake(['annuaire.test/*' => Http::response(reponseAnnuaire([pairAnnonce('voisine')]))]);

        $this->artisan('reseau:annoncer')->assertSuccessful();

        expect($voisine->refresh())
            ->cle_changee_le->not->toBeNull()
            ->empreinte_cle->toBe(hash('sha256', 'voisine'))
            ->etat->toBe(EtatBibliotheque::Inconnu)
            ->echecs_consecutifs->toBe(0);
    });

    it('ignore une entrée mal formée', function () {
        Http::fake(['annuaire.test/*' => Http::response(reponseAnnuaire([
            pairAnnonce('Pas Valide'),
            pairAnnonce('sans-url', ['url' => 'javascript:alert(1)']),
        ]))]);

        $this->artisan('reseau:annoncer')->assertSuccessful();

        expect(Bibliotheque::query()->count())->toBe(1);
    });

    it('affiche les avertissements de l\'annuaire sur notre /identite', function () {
        Http::fake(['annuaire.test/*' => Http::response(reponseAnnuaire([], ['application_web doit être une URL']))]);

        $this->artisan('reseau:annoncer')
            ->expectsOutputToContain('application_web doit être une URL')
            ->assertSuccessful();
    });

    it('échoue sans secret, ou si l\'annuaire refuse, sans jamais afficher le secret', function () {
        Http::fake(['annuaire.test/*' => Http::response(['erreurs' => [['code' => 'ERR_INVALID_ANNOUNCE_SECRET', 'champ' => null, 'message' => 'Secret faux.']]], 401)]);

        $this->artisan('reseau:annoncer')
            ->expectsOutputToContain('ERR_INVALID_ANNOUNCE_SECRET')
            ->doesntExpectOutputToContain('secret-de-test')
            ->assertFailed();

        config(['bibliotheque.secret_annonce' => null]);
        $this->artisan('reseau:annoncer')->expectsOutputToContain('BABEL_SECRET_ANNONCE')->assertFailed();
    });
});

describe('reseau:controler', function () {
    /** Une identité valide (schéma Identite), comme la publie un pair. */
    function identite(string $identifiant, array $avec = []): array
    {
        return [
            'identifiant' => $identifiant, 'nom' => 'La '.$identifiant, 'description' => '', 'empreinte_cle' => hash('sha256', 'cle'),
            'algorithme' => Moteur::ALGORITHME, 'contrat' => '1.1.0', 'application_web' => null, ...$avec,
        ];
    }

    it('appelle chaque pair, même hors ligne, et met à jour son état', function () {
        $alpha = Bibliotheque::factory()->create(['identifiant' => 'alpha', 'url_actuelle' => 'https://alpha.test', 'etat' => EtatBibliotheque::HorsLigne, 'echecs_consecutifs' => 3, 'empreinte_cle' => hash('sha256', 'cle')]);
        $beta = Bibliotheque::factory()->create(['identifiant' => 'beta', 'url_actuelle' => 'https://beta.test', 'etat' => EtatBibliotheque::EnLigne, 'echecs_consecutifs' => 2]);
        $gamma = Bibliotheque::factory()->create(['identifiant' => 'gamma', 'url_actuelle' => 'https://gamma.test', 'etat' => EtatBibliotheque::EnLigne, 'echecs_consecutifs' => 0]);
        Http::fake([
            'alpha.test/api/v1/identite' => Http::response(identite('alpha', ['nom' => 'Alpha renommée'])),
            'beta.test/*' => Http::failedConnection(),
            // Une autre bibliothèque répond à cette URL : ce n'est pas gamma.
            'gamma.test/*' => Http::response(identite('intruse')),
        ]);

        $this->artisan('reseau:controler')->expectsOutputToContain('1 pair(s) ont répondu, 2 en échec')->assertSuccessful();

        expect($alpha->refresh())->etat->toBe(EtatBibliotheque::EnLigne)->echecs_consecutifs->toBe(0)->nom->toBe('Alpha renommée')
            ->cle_changee_le->toBeNull()
            ->and($beta->refresh())->etat->toBe(EtatBibliotheque::HorsLigne)->echecs_consecutifs->toBe(3)
            ->and($gamma->refresh())->echecs_consecutifs->toBe(1);
    });

    it('note la date d\'un changement de clé', function () {
        $alpha = Bibliotheque::factory()->create(['identifiant' => 'alpha', 'url_actuelle' => 'https://alpha.test', 'empreinte_cle' => hash('sha256', 'ancienne')]);
        Http::fake(['alpha.test/*' => Http::response(identite('alpha'))]);

        $this->artisan('reseau:controler')->assertSuccessful();

        expect($alpha->refresh())->cle_changee_le->not->toBeNull()->empreinte_cle->toBe(hash('sha256', 'cle'));
    });
});
