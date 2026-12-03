<?php

/*
 * Tests d'architecture (Pest arch) : des règles du projet vérifiées sur tout le code, pas sur un exemple.
 * Une règle écrite ici casse la CI dès qu'un fichier, même nouveau, ne la respecte plus.
 *
 * Lire une règle : arch('titre')->expect('App\Models')->toExtend(Model::class) se lit « tout ce qui est dans
 * App\Models doit hériter de Model ». ->not inverse ; toBeUsed / toUse : « est appelé » / « appelle ».
 */

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Resources\Json\JsonResource;

arch('aucune fonction de débogage oubliée')
    ->expect(['dd', 'dump', 'ddd', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();

arch('les règles de sécurité de base de PHP (eval, md5, rand, unserialize…)')
    ->preset()->security();

arch('env() seulement dans config/ : ailleurs il vaut null en production, après config:cache')
    ->expect('env')
    ->not->toBeUsedIn('App');

arch('seul le dossier Reseau appelle les autres bibliothèques (ClientPair, 2 s, réponse comparée au contrat)')
    ->expect('Illuminate\Support\Facades\Http')
    ->toOnlyBeUsedIn('App\Reseau');

arch('le métier et les modèles ne connaissent pas HTTP : ils se testent sans requête')
    ->expect(['App\Babel', 'App\Models'])
    ->not->toUse(['Illuminate\Http\Request', 'Illuminate\Support\Facades\Request', 'request']);

arch('les contrôleurs')
    ->expect('App\Http\Controllers')
    ->classes()->toHaveSuffix('Controller')
    ->toExtend(Controller::class)->ignoring(Controller::class);

arch('la validation est dans des FormRequest')
    ->expect('App\Http\Requests')
    ->classes()->toExtend(FormRequest::class);

arch('les réponses passent par des Resources (jamais un modèle brut)')
    ->expect('App\Http\Resources')
    ->classes()->toExtend(JsonResource::class);

arch('les modèles sont des modèles Eloquent')
    ->expect('App\Models')
    ->classes()->toExtend(Model::class)
    ->ignoring('App\Models\Concerns');

arch('les enums sont des enums')
    ->expect('App\Enums')
    ->toBeEnums();
