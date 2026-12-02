<?php

/*
 * Le réseau (#33, #34, #36) : le client réseau, POST /lectures, GET /app/infos, les bibliothèques du réseau,
 * la lecture chez un pair et la recherche réseau (V15).
 *
 * Aucun vrai pair : chaque appel sortant est simulé avec Http::fake() (TestCase interdit les autres). Les
 * réponses de NOTRE serveur sont, comme partout, comparées au contrat par TestCase::call().
 */

use App\Babel\Contrat;
use App\Babel\FormatExport;
use App\Babel\Validateur;
use App\Enums\EtatBibliotheque;
use App\Enums\PorteeRecherche;
use App\Events\RechercheReseauTerminee;
use App\Events\ResultatRechercheReseau;
use App\Jobs\ConvertirAdressesImportees;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\Reglage;
use App\Models\TexteBanni;
use App\Models\User;
use Babel\Moteur\Moteur;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->ici = Bibliotheque::factory()->locale()->create(['identifiant' => 'babel-test']);
});

/** Un pair de l'annuaire, en ligne, joignable à https://{identifiant}.test. */
function pair(string $identifiant = 'voisine', array $avec = []): Bibliotheque
{
    return Bibliotheque::factory()->create([
        'identifiant' => $identifiant,
        'url_actuelle' => "https://$identifiant.test",
        'etat' => EtatBibliotheque::EnLigne,
        'echecs_consecutifs' => 0,
        'vue_annuaire_le' => now(),
        ...$avec,
    ]);
}

/** Un texte de page valide (3 200 caractères parmi les 29 symboles), pour les réponses simulées des pairs. */
function texteDePage(string $adresse = '7-w2-s3-v4:5'): string
{
    return app(Moteur::class)->lire($adresse);
}

/** Un mot de la page (sans espace) : un texte banni qu'elle contient. */
function motDe(string $texte): string
{
    preg_match('/[a-z]{5,}/', $texte, $m);

    return $m[0];
}

describe('POST /lectures (B1)', function () {
    it('lit chaque adresse à sa place, avec ses erreurs pour une adresse refusée, toujours en 200', function () {
        $moteur = app(Moteur::class);

        $this->postJson('/api/v1/lectures', ['adresses' => ['0-w1-s1-v1:1', '0-w1-s1-v33:1', 'pas une adresse', '1-w2-s3-v4:5']])
            ->assertOk()
            ->assertJsonPath('bibliotheque', 'babel-test')
            ->assertJsonPath('elements.*.adresse', ['0-w1-s1-v1:1', '0-w1-s1-v33:1', 'pas une adresse', '1-w2-s3-v4:5'])
            ->assertJsonPath('elements.0.texte', $moteur->lire('0-w1-s1-v1:1'))
            ->assertJsonPath('elements.0.erreurs', null)
            ->assertJsonPath('elements.1.texte', null)
            ->assertJsonPath('elements.1.erreurs.0.code', 'ERR_OUT_OF_BOUNDS')
            ->assertJsonPath('elements.2.erreurs.0.code', 'ERR_INVALID_ADDRESS_SYNTAX')
            ->assertJsonPath('elements.3.texte', $moteur->lire('1-w2-s3-v4:5'));
    });

    it('refuse une liste vide, absente, de plus de 50 adresses, ou qui contient autre chose que du texte', function (mixed $adresses) {
        $this->postJson('/api/v1/lectures', ['adresses' => $adresses])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PARAMETER');
    })->with([
        'vide' => [[]],
        'absente' => [null],
        '51 adresses' => [array_fill(0, Contrat::LECTURES_MAX + 1, '0-w1-s1-v1:1')],
        'un nombre' => [[12]],
    ]);
});

describe('GET /app/infos', function () {
    it('donne l\'identité, les constantes du moteur et les limites du contrat', function () {
        $this->getJson('/api/v1/app/infos')
            ->assertOk()
            ->assertJsonPath('identifiant', 'babel-test')
            ->assertJsonPath('empreinte_cle', app(Moteur::class)->empreinte())
            ->assertJsonPath('constantes.alphabet', Moteur::ALPHABET)
            ->assertJsonPath('constantes.dernier_hexagone', Validateur::dernierHexagone())
            ->assertJsonPath('limites.duree_lien_visiteur_jours', 30)
            ->assertJsonPath('reseau.delai_pair_ms', 2000)
            ->assertJsonPath('temps_reel', null);
    });

    it('donne les paramètres de Reverb quand le temps réel est branché, sans jamais le secret', function () {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'cle-publique',
            'broadcasting.connections.reverb.secret' => 'secret-qui-ne-sort-pas',
            'broadcasting.connections.reverb.options.host' => 'babel.example.org',
            'broadcasting.connections.reverb.options.port' => 443,
            'broadcasting.connections.reverb.options.scheme' => 'https',
        ]);

        $reponse = $this->getJson('/api/v1/app/infos')
            ->assertOk()
            ->assertJsonPath('temps_reel', ['protocole' => 'pusher', 'cle' => 'cle-publique', 'hote' => 'babel.example.org', 'port' => 443, 'tls' => true]);

        expect($reponse->getContent())->not->toContain('secret-qui-ne-sort-pas');
    });

    it('dit si les inscriptions sont fermées (A8)', function () {
        Reglage::ecrire(Reglage::INSCRIPTIONS_OUVERTES, '0');

        $this->getJson('/api/v1/app/infos')->assertOk()->assertJsonPath('inscriptions_ouvertes', false);
    });
});

describe('GET /app/bibliotheques', function () {
    it('donne la nôtre en premier, toujours en ligne, puis les pairs connus, sans appel réseau', function () {
        pair('zeta', ['etat' => EtatBibliotheque::HorsLigne, 'dernier_contact_le' => now()->subHour()]);
        pair('alpha', ['cle_changee_le' => now()]);
        // Cité par un import, absent de l'annuaire : ni proposé, ni interrogé.
        Bibliotheque::factory()->create(['identifiant' => 'inconnue', 'vue_annuaire_le' => null]);

        $this->getJson('/api/v1/app/bibliotheques')
            ->assertOk()
            ->assertJsonPath('elements.*.identifiant', ['babel-test', 'alpha', 'zeta'])
            ->assertJsonPath('elements.0.est_locale', true)
            ->assertJsonPath('elements.0.etat', 'en_ligne')
            ->assertJsonPath('elements.2.etat', 'hors_ligne');

        Http::assertNothingSent();
    });
});

describe('le client réseau (lecture d\'une page chez un pair, V16, M13)', function () {
    it('lit la page chez le pair et y ajoute ce que nos membres ont laissé', function () {
        $voisine = pair();
        Http::fake(['voisine.test/api/v1/pages/*' => Http::response([
            'bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1', 'texte' => texteDePage(),
        ])]);

        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine')
            ->assertOk()
            ->assertJsonPath('bibliotheque', 'voisine')
            ->assertJsonPath('texte', texteDePage());

        Http::assertSent(fn (Request $r) => $r->url() === 'https://voisine.test/api/v1/pages/0-w1-s1-v1:1'
            && $r->hasHeader('ngrok-skip-browser-warning'));
        expect($voisine->refresh())
            ->etat->toBe(EtatBibliotheque::EnLigne)
            ->dernier_contact_le->not->toBeNull();
    });

    it('refuse une réponse hors contrat (502) et compte un échec', function (array $reponse) {
        $voisine = pair();
        Http::fake(['voisine.test/*' => Http::response($reponse)]);

        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine')
            ->assertStatus(502)
            ->assertJsonPath('erreurs.0.code', 'ERR_PEER_UNREACHABLE');

        expect($voisine->refresh()->echecs_consecutifs)->toBe(1);
    })->with([
        'texte trop court' => [['bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1', 'texte' => 'abc']],
        'champ en trop' => [['bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1', 'texte' => str_repeat('a', 3200), 'pub' => 1]],
        'pas de JSON attendu' => [['message' => 'bonjour']],
    ]);

    it('refuse une page qui n\'est pas celle demandée', function () {
        pair();
        Http::fake(['voisine.test/*' => Http::response(['bibliotheque' => 'voisine', 'adresse' => '1-w1-s1-v1:1', 'texte' => texteDePage()])]);

        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine')->assertStatus(502);
    });

    it('passe le pair hors ligne au 3e échec de suite, puis ne l\'appelle plus', function () {
        $voisine = pair();
        Http::fake(['voisine.test/*' => Http::failedConnection()]);

        foreach (range(1, 3) as $essai) {
            $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine')->assertStatus(502);
        }
        expect($voisine->refresh())->etat->toBe(EtatBibliotheque::HorsLigne)->echecs_consecutifs->toBe(3);

        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine')->assertStatus(502);
        Http::assertSentCount(3); // le 4e appel n'est pas parti : réponse immédiate
    });

    it('un succès remet le compteur à zéro', function () {
        $voisine = pair(avec: ['echecs_consecutifs' => 2]);
        Http::fake(['voisine.test/*' => Http::response(['bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1', 'texte' => texteDePage()])]);

        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine')->assertOk();

        expect($voisine->refresh()->echecs_consecutifs)->toBe(0);
    });

    it('un pair occupé (429) donne 503 avec son Retry-After, sans compter d\'échec', function () {
        $voisine = pair();
        Http::fake(['voisine.test/*' => Http::response(['erreurs' => []], 429, ['Retry-After' => '7'])]);

        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=voisine')
            ->assertStatus(503)
            ->assertHeader('Retry-After', '7')
            ->assertJsonPath('erreurs.0.code', 'ERR_PEER_BUSY');

        expect($voisine->refresh()->echecs_consecutifs)->toBe(0);
    });
});

describe('les collections et pages populaires d\'une bibliothèque (V13, V21)', function () {
    it('pour la nôtre, répond comme la porte réseau, sans appel', function () {
        Collection::factory()->create(['est_publique' => true]);

        $this->getJson('/api/v1/app/bibliotheques/babel-test/collections')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/app/bibliotheques/babel-test/pages-populaires')->assertOk();
        Http::assertNothingSent();
    });

    it('pour un pair, renvoie sa liste de collections vérifiée contre le contrat', function () {
        pair();
        $liste = ['lot' => 2, 'taille' => 5, 'total' => 6, 'elements' => [
            ['id' => 'a1', 'nom' => 'Ses pages', 'description' => '', 'nombre_pages' => 3, 'maj_le' => '2026-12-01T10:00:00+01:00'],
        ]];
        Http::fake(['voisine.test/api/v1/collections*' => Http::response($liste)]);

        $this->getJson('/api/v1/app/bibliotheques/voisine/collections?lot=2&taille=5')->assertOk()->assertExactJson($liste);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://voisine.test/api/v1/collections?lot=2&taille=5');
    });

    it('retire de la collection d\'un pair les pages qui contiennent un de nos textes bannis appliqués', function () {
        pair();
        $propre = texteDePage('1-w1-s1-v1:1');
        $bannie = texteDePage('2-w1-s1-v1:1');
        TexteBanni::factory()->create(['texte' => motDe($bannie), 'origine_id' => $this->ici->id]);
        Http::fake([
            'voisine.test/api/v1/collections/c7' => Http::response(['id' => 'c7', 'nom' => 'Mélange', 'description' => 'x',
                'nombre_pages' => 3, 'maj_le' => '2026-12-01T10:00:00+01:00', 'pages' => [
                    ['position' => 1, 'bibliotheque' => 'voisine', 'adresse' => '1-w1-s1-v1:1'],
                    ['position' => 2, 'bibliotheque' => 'voisine', 'adresse' => '2-w1-s1-v1:1'],
                    ['position' => 3, 'bibliotheque' => 'babel-test', 'adresse' => '3-w1-s1-v1:1'],
                ]]),
            // Ses pages sont lues chez lui, en un seul appel pour les deux.
            'voisine.test/api/v1/lectures' => Http::response(['bibliotheque' => 'voisine', 'elements' => [
                ['adresse' => '1-w1-s1-v1:1', 'texte' => $propre, 'erreurs' => null],
                ['adresse' => '2-w1-s1-v1:1', 'texte' => $bannie, 'erreurs' => null],
            ]]),
        ]);

        $this->getJson('/api/v1/app/bibliotheques/voisine/collections/c7')
            ->assertOk()
            ->assertJsonPath('pages.*.position', [1, 3])
            ->assertJsonPath('nombre_pages', 2);

        Http::assertSentCount(2);
    });

    it('sans texte banni appliqué, ne lit aucune page (rien à vérifier)', function () {
        pair();
        Http::fake(['voisine.test/api/v1/pages-populaires*' => Http::response(['elements' => [
            ['bibliotheque' => 'voisine', 'adresse' => '1-w1-s1-v1:1', 'score' => 4],
        ]])]);

        $this->getJson('/api/v1/app/bibliotheques/voisine/pages-populaires?taille=3')
            ->assertOk()
            ->assertJsonPath('elements.0.score', 4);

        Http::assertSentCount(1);
    });

    it('ne montre pas une page qu\'on n\'a pas pu vérifier (pair injoignable pour /lectures)', function () {
        pair();
        TexteBanni::factory()->create(['origine_id' => $this->ici->id]);
        Http::fake([
            'voisine.test/api/v1/pages-populaires*' => Http::response(['elements' => [
                ['bibliotheque' => 'voisine', 'adresse' => '1-w1-s1-v1:1', 'score' => 4],
            ]]),
            'voisine.test/api/v1/lectures' => Http::failedConnection(),
        ]);

        $this->getJson('/api/v1/app/bibliotheques/voisine/pages-populaires')->assertOk()->assertJsonPath('elements', []);
    });

    it('une collection inconnue chez le pair donne 404 ; un id douteux n\'est jamais envoyé', function () {
        pair();
        Http::fake(['voisine.test/*' => Http::response(['erreurs' => [['code' => 'ERR_NOT_FOUND', 'champ' => null, 'message' => 'non']]], 404)]);

        $this->getJson('/api/v1/app/bibliotheques/voisine/collections/42')->assertNotFound();
        $this->getJson('/api/v1/app/bibliotheques/voisine/collections/..%2Fpages-populaires')->assertNotFound();

        Http::assertSentCount(1);
    });

    it('une bibliothèque inconnue ou mal écrite donne 404', function (string $identifiant) {
        $this->getJson("/api/v1/app/bibliotheques/$identifiant/collections")
            ->assertNotFound()
            ->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_LIBRARY');
    })->with(['inconnue', 'Pas_Valide']);
});

describe('la recherche réseau (V15)', function () {
    beforeEach(function () {
        $this->uuid = '3f2c8a1e-6b7d-4c1a-9e2f-0a1b2c3d4e5f';
        Event::fake([ResultatRechercheReseau::class, RechercheReseauTerminee::class]);
    });

    it('sans pair en ligne : le résultat d\'ici, et la recherche est déjà terminée', function () {
        pair('eteinte', ['etat' => EtatBibliotheque::HorsLigne]);
        pair('oubliee', ['vue_annuaire_le' => now()->subHour()]); // ne s'annonce plus depuis plus de 15 minutes

        $this->postJson('/api/v1/app/recherches-reseau', ['identifiant' => $this->uuid, 'texte' => 'Où est passé l\'été ?', 'mode' => 'exact'])
            ->assertStatus(202)
            ->assertJsonPath('texte_normalise', 'ou est passe l ete')
            ->assertJsonPath('locale.bibliotheque', 'babel-test')
            ->assertJsonPath('locale.adresse', app(Moteur::class)->chercher('ou est passe l ete', 'exact'))
            ->assertJsonPath('interroges', [])
            ->assertJsonPath('absents', ['eteinte', 'oubliee'])
            ->assertJsonPath('canal', 'recherche-reseau.'.$this->uuid);

        $this->getJson('/api/v1/app/recherches-reseau/'.$this->uuid)->assertOk()->assertJsonPath('etat', 'terminee');
        Event::assertDispatched(RechercheReseauTerminee::class, fn ($e) => $e->absents === ['eteinte', 'oubliee']);
        Http::assertNothingSent();
    });

    it('interroge chaque pair en ligne avec le texte normalisé, et range chaque réponse', function () {
        pair('alpha');
        pair('beta');
        pair('gamma');
        Http::fake([
            'alpha.test/api/v1/recherches' => Http::response(['bibliotheque' => 'alpha', 'texte_normalise' => 'ou est passe l ete', 'mode' => 'exact', 'adresse' => '1-w2-s3-v4:5']),
            'beta.test/*' => Http::failedConnection(),
            'gamma.test/*' => Http::response(['erreurs' => []], 429),
        ]);

        $this->postJson('/api/v1/app/recherches-reseau', ['identifiant' => $this->uuid, 'texte' => 'Où est passé l\'été ?', 'mode' => 'exact'])
            ->assertStatus(202)
            ->assertJsonPath('interroges', ['alpha', 'beta', 'gamma']);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://alpha.test/api/v1/recherches'
            && $r['texte'] === 'ou est passe l ete' && $r['mode'] === 'exact');

        // QUEUE_CONNECTION=sync dans les tests : les trois tâches ont déjà tourné.
        $this->getJson('/api/v1/app/recherches-reseau/'.$this->uuid)
            ->assertOk()
            ->assertJsonPath('etat', 'terminee')
            ->assertJsonPath('resultats.*.bibliotheque', ['alpha', 'beta', 'gamma'])
            ->assertJsonPath('resultats.*.statut', ['trouve', 'sans_reponse', 'occupe'])
            ->assertJsonPath('resultats.0.adresse', '1-w2-s3-v4:5');

        Event::assertDispatchedTimes(ResultatRechercheReseau::class, 3);
        Event::assertDispatched(RechercheReseauTerminee::class, fn ($e) => $e->interroges === 3 && $e->ontRepondu === 1 && $e->absents === ['beta', 'gamma']);
    });

    it('se relit avec le cache en base, comme en production (les tests utilisent sinon un cache en mémoire)', function () {
        config(['cache.default' => 'database']);

        $this->postJson('/api/v1/app/recherches-reseau', ['identifiant' => $this->uuid, 'texte' => 'bonjour', 'mode' => 'exact'])->assertStatus(202);

        $this->getJson('/api/v1/app/recherches-reseau/'.$this->uuid)->assertOk()->assertJsonPath('texte_normalise', 'bonjour');
    });

    it('un identifiant déjà pris donne 409 ; mal écrit 422 ; inconnu 404', function () {
        $lancer = fn (string $id) => $this->postJson('/api/v1/app/recherches-reseau', ['identifiant' => $id, 'texte' => 'bonjour', 'mode' => 'exact']);

        $lancer($this->uuid)->assertStatus(202);
        $lancer($this->uuid)->assertStatus(409)->assertJsonPath('erreurs.0.code', 'ERR_ALREADY_EXISTS');
        $lancer('pas-un-uuid')->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'identifiant');
        $this->getJson('/api/v1/app/recherches-reseau/0b7c6a1e-6b7d-4c1a-9e2f-0a1b2c3d4e5f')->assertNotFound();
    });

    it('refuse un texte vide ou un mode inconnu comme une recherche locale', function () {
        $this->postJson('/api/v1/app/recherches-reseau', ['identifiant' => $this->uuid, 'texte' => ' ?! ', 'mode' => 'exact'])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.0.code', 'ERR_EMPTY_QUERY');
        $this->postJson('/api/v1/app/recherches-reseau', ['identifiant' => $this->uuid, 'texte' => 'a', 'mode' => 'Exact'])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_MODE');
    });

    it('va dans l\'historique d\'un membre, avec la portée « reseau » (règle 12)', function () {
        $membre = User::factory()->create();

        $this->actingAs($membre, 'sanctum')
            ->postJson('/api/v1/app/recherches-reseau', ['identifiant' => $this->uuid, 'texte' => 'Bonjour', 'mode' => 'bruit'])
            ->assertStatus(202);

        expect($membre->recherches()->sole())
            ->texte->toBe('bonjour')
            ->portee->toBe(PorteeRecherche::Reseau);
    });
});

describe('le passage d\'un lien court vers la page d\'un pair (V11)', function () {
    it('se vérifie dans la page lue chez le pair', function () {
        pair();
        $texte = texteDePage();
        Http::fake(['voisine.test/api/v1/lectures' => Http::response(['bibliotheque' => 'voisine', 'elements' => [
            ['adresse' => '0-w1-s1-v1:1', 'texte' => $texte, 'erreurs' => null],
        ]])]);
        $lien = fn (string $passage) => $this->postJson('/api/v1/app/liens-courts', [
            'cible' => ['type' => 'adresse', 'bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1'],
            'passage' => $passage,
        ]);

        $lien(motDe($texte))->assertCreated();
        $lien('zzzzzzzzzzzzzzzzzzzzzzzz')->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'passage');
    });

    it('reste non vérifié si le pair ne répond pas (le contrat ne prévoit pas de 502 ici)', function () {
        pair();
        Http::fake(['voisine.test/*' => Http::failedConnection()]);

        $this->postJson('/api/v1/app/liens-courts', [
            'cible' => ['type' => 'adresse', 'bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1'],
            'passage' => 'bonjour',
        ])->assertCreated();
    });
});

describe('la conversion des adresses importées (M12)', function () {
    it('lit la page chez son origine et la retrouve ici avec chercher en mode page', function () {
        $membre = User::factory()->create();
        pair('babel-9');
        $texte = texteDePage('5-w1-s2-v3:4');
        Http::fake(['babel-9.test/api/v1/lectures' => Http::response(['bibliotheque' => 'babel-9', 'elements' => [
            ['adresse' => '0-w1-s1-v1:1', 'texte' => $texte, 'erreurs' => null],
        ]])]);

        $this->actingAs($membre, 'sanctum')->postJson('/api/v1/app/moi/import', [
            'format' => FormatExport::VERSION, 'exporte_le' => '2026-11-20T10:00:00+00:00', 'bibliotheque' => 'babel-9',
            'profil' => ['pseudo' => 'ada', 'email' => 'ada@example.com', 'cree_le' => '2026-11-20T10:00:00+00:00'],
            'marque_pages' => [['bibliotheque' => 'babel-9', 'adresse' => '0-w1-s1-v1:1', 'titre' => null, 'cree_le' => '2026-11-20T10:00:00+00:00']],
            'collections' => [], 'annotations' => [], 'votes' => [], 'recherches' => [], 'liens_courts' => [],
        ])->assertStatus(202)->assertJsonPath('a_convertir', 1);

        // QUEUE_CONNECTION=sync : la conversion a déjà eu lieu. Le même texte, ici, est à l'adresse 5-w1-s2-v3:4.
        $marquePage = $membre->marquePages()->with('adresse.bibliotheque')->sole();
        expect($marquePage->a_convertir)->toBeFalse()
            ->and($marquePage->adresse->bibliotheque->est_locale)->toBeTrue()
            ->and($marquePage->adresse->ecriture())->toBe('5-w1-s2-v3:4');

        $this->getJson('/api/v1/app/moi/import')
            ->assertOk()
            ->assertJsonPath('a_convertir', 0)
            ->assertJsonPath('derniere_tentative_le', fn ($date) => is_string($date));
    });

    it('si l\'origine ne répond pas, l\'adresse reste à convertir', function () {
        $membre = User::factory()->create();
        pair('babel-9');
        Http::fake(['babel-9.test/*' => Http::failedConnection()]);
        $ailleurs = Adresse::enregistrer(Bibliotheque::query()->where('identifiant', 'babel-9')->sole(), '0-w1-s1-v1:1');
        $membre->marquePages()->create(['adresse_id' => $ailleurs->id, 'a_convertir' => true]);

        dispatch(new ConvertirAdressesImportees);

        $this->actingAs($membre, 'sanctum')->getJson('/api/v1/app/moi/import')->assertOk()->assertJsonPath('a_convertir', 1);
    });
});

describe('le temps réel est un plus', function () {
    it('Reverb arrêté : la recherche réseau marche quand même, et l\'erreur va au journal', function () {
        Exceptions::fake();
        // Un serveur Reverb qui ne répond pas : rien n'écoute sur le port 1 de la machine.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'cle',
            'broadcasting.connections.reverb.secret' => 'secret',
            'broadcasting.connections.reverb.app_id' => '1',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 1,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);
        pair('eteinte', ['etat' => EtatBibliotheque::HorsLigne]); // personne à interroger : terminee est publié tout de suite
        $uuid = '7d1e2f3a-4b5c-4d6e-8f90-a1b2c3d4e5f6';

        $this->postJson('/api/v1/app/recherches-reseau', ['identifiant' => $uuid, 'texte' => 'bonjour', 'mode' => 'exact'])
            ->assertStatus(202);

        $this->getJson('/api/v1/app/recherches-reseau/'.$uuid)->assertOk()->assertJsonPath('etat', 'terminee');
        Exceptions::assertReported(BroadcastException::class);
    });
});
