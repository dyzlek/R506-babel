<?php

/*
 * A7 · B5 côté client : relever les textes bannis des pairs (GET /textes-bannis avec le jeton réseau) et les
 * proposer à l'administrateur. Les pairs sont simulés avec Http::fake().
 */

use App\Enums\EtatBibliotheque;
use App\Enums\StatutTexteBanni;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->ici = Bibliotheque::factory()->locale()->create(['identifiant' => 'babel-test']);
    config(['bibliotheque.jeton_reseau' => 'jeton-du-reseau']);
});

/** Un pair de l'annuaire, en ligne, joignable à https://{identifiant}.test. */
function pairQuiBannit(string $identifiant, array $avec = []): Bibliotheque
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

/** Un élément du schéma TexteBanni du contrat. */
function texteBanniDuPair(string $texte, ?string $empreinte = null): array
{
    return ['texte' => $texte, 'empreinte' => $empreinte ?? hash('sha256', $texte), 'motif' => 'Motif du pair.', 'banni_le' => now()->toIso8601String()];
}

it('range les textes bannis d\'un pair en « proposé », avec le jeton réseau', function () {
    $pair = pairQuiBannit('alpha');
    Http::fake(['alpha.test/api/v1/textes-bannis' => Http::response(['elements' => [texteBanniDuPair('un texte a bannir')]])]);

    $this->artisan('reseau:relever-textes-bannis')->assertSuccessful();

    $texte = TexteBanni::query()->sole();
    expect($texte->texte)->toBe('un texte a bannir')
        ->and($texte->statut)->toBe(StatutTexteBanni::Propose)
        ->and($texte->origine_id)->toBe($pair->id)
        ->and($texte->decide_le)->toBeNull()
        ->and($texte->motif)->toBe('Motif du pair.');
    Http::assertSent(fn (Request $requete) => $requete->hasHeader('Authorization', 'Bearer jeton-du-reseau'));
});

it('ne reprend pas un texte déjà connu, ni une décision déjà prise ici', function () {
    pairQuiBannit('alpha');
    $rejete = TexteBanni::factory()->for($this->ici, 'origine')->create([
        'texte' => 'deja rejete', 'empreinte' => hash('sha256', 'deja rejete'),
    ]);
    $rejete->forceFill(['statut' => StatutTexteBanni::Rejete])->save();
    Http::fake(['alpha.test/*' => Http::response(['elements' => [texteBanniDuPair('deja rejete')]])]);

    $this->artisan('reseau:relever-textes-bannis')->assertSuccessful();

    expect(TexteBanni::query()->count())->toBe(1)
        ->and($rejete->fresh()->statut)->toBe(StatutTexteBanni::Rejete);
});

it('ignore un élément dont l\'empreinte ne correspond pas au texte', function () {
    pairQuiBannit('alpha');
    Http::fake(['alpha.test/*' => Http::response(['elements' => [texteBanniDuPair('un texte', str_repeat('a', 64))]])]);

    $this->artisan('reseau:relever-textes-bannis')->assertSuccessful();

    expect(TexteBanni::query()->count())->toBe(0);
});

it('retire une proposition que le pair a levée, mais garde ce qui a été décidé ici', function () {
    $pair = pairQuiBannit('alpha');
    $enAttente = TexteBanni::factory()->for($pair, 'origine')->create(['texte' => 'leve', 'empreinte' => hash('sha256', 'leve')]);
    $enAttente->forceFill(['statut' => StatutTexteBanni::Propose, 'decide_le' => null])->save();
    $applique = TexteBanni::factory()->for($pair, 'origine')->create(['texte' => 'garde', 'empreinte' => hash('sha256', 'garde')]);
    Http::fake(['alpha.test/*' => Http::response(['elements' => []])]);

    $this->artisan('reseau:relever-textes-bannis')->assertSuccessful();

    expect(TexteBanni::query()->find($enAttente->id))->toBeNull()
        ->and(TexteBanni::query()->find($applique->id))->not->toBeNull();
});

it('une réponse hors contrat compte un échec et ne range rien', function () {
    $pair = pairQuiBannit('alpha');
    Http::fake(['alpha.test/*' => Http::response(['elements' => [['texte' => 'MAJUSCULES']]])]);

    $this->artisan('reseau:relever-textes-bannis')->assertSuccessful();

    expect(TexteBanni::query()->count())->toBe(0)
        ->and($pair->fresh()->echecs_consecutifs)->toBe(1);
});

it('un pair qui refuse le jeton (401 du contrat) n\'est pas compté en échec', function () {
    $pair = pairQuiBannit('alpha', ['echecs_consecutifs' => 2]);
    Http::fake(['alpha.test/*' => Http::response(['erreurs' => [['code' => 'ERR_INVALID_NETWORK_TOKEN', 'champ' => null, 'message' => 'Jeton réseau invalide.']]], 401)]);

    $this->artisan('reseau:relever-textes-bannis')->assertSuccessful();

    expect($pair->fresh()->echecs_consecutifs)->toBe(0)
        ->and($pair->fresh()->etat)->toBe(EtatBibliotheque::EnLigne);
});

it('n\'appelle ni les pairs hors ligne ou absents de l\'annuaire, ni personne sans jeton réseau', function () {
    pairQuiBannit('eteinte', ['etat' => EtatBibliotheque::HorsLigne]);
    pairQuiBannit('oubliee', ['vue_annuaire_le' => now()->subHour()]);
    Http::fake();

    $this->artisan('reseau:relever-textes-bannis')->assertSuccessful();
    pairQuiBannit('alpha');
    config(['bibliotheque.jeton_reseau' => null]);
    $this->artisan('reseau:relever-textes-bannis')->assertSuccessful();

    Http::assertNothingSent();
});
