<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use App\Exceptions\ErreurApi;
use App\Models\Reglage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/** V19 : pseudo, email et mot de passe. Les doublons (409) se vérifient ensuite : App\Actions\RefuserDoublons. */
class InscriptionRequest extends FormRequest
{
    /**
     * Route ouverte à tous, sauf inscriptions fermées par l'administrateur (A8). authorize() passe avant la
     * validation : inutile de dire « email invalide » à quelqu'un qui ne peut de toute façon pas s'inscrire.
     */
    public function authorize(): bool
    {
        if (! Reglage::inscriptionsOuvertes()) {
            throw ErreurApi::une('ERR_REGISTRATION_CLOSED', null, 'Les inscriptions sont fermées sur cette bibliothèque.');
        }

        return true;
    }

    /** L'email sert d'identifiant : rangé en minuscules, comme à la connexion (VerifierIdentifiants). */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'pseudo' => ['required', 'string', 'max:'.Contrat::PSEUDO_MAX],
            'email' => ['required', 'string', 'email', 'max:255'],
            'mot_de_passe' => ['required', 'string', 'min:'.Contrat::MOT_DE_PASSE_MIN],
        ];
    }
}
