<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use App\Http\Requests\Concerns\ModifieAuMoinsUnChamp;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * M9 : changer son pseudo, son email ou son mot de passe, en une seule route. Les doublons (409) se
 * vérifient ensuite : App\Actions\RefuserDoublons.
 */
class ModifierCompteRequest extends FormRequest
{
    // On utilise le trait, mais sa méthode prepareForValidation est renommée exigerUnChamp ici :
    // la classe a sa propre prepareForValidation (plus bas), qui l'appelle puis fait autre chose.
    use ModifieAuMoinsUnChamp {
        prepareForValidation as exigerUnChamp;
    }

    public function authorize(): bool
    {
        return true; // auth:sanctum a déjà vérifié qu'il y a un membre ; il ne modifie que lui-même
    }

    protected function prepareForValidation(): void
    {
        $this->exigerUnChamp(); // au moins un champ envoyé

        // L'email est rangé en minuscules (comme à l'inscription).
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'pseudo' => ['filled', 'string', 'max:'.Contrat::PSEUDO_MAX],
            'email' => ['filled', 'string', 'email', 'max:255'],
            'mot_de_passe' => ['filled', 'string', 'min:'.Contrat::MOT_DE_PASSE_MIN],
            // requiredIf(condition) : obligatoire seulement si la condition est vraie.
            'mot_de_passe_actuel' => [Rule::requiredIf($this->demandeUneConfirmation()), 'string'],
        ];
    }

    /**
     * Changer d'email ou de mot de passe, c'est pouvoir prendre le compte : le jeton ne suffit pas, il faut le
     * mot de passe actuel. Renvoyer son propre email n'est pas en changer. Un compte venu de GitHub n'a pas de
     * mot de passe à redonner (le contrat ne prévoit pas ce cas).
     */
    public function demandeUneConfirmation(): bool
    {
        /** @var User $membre */
        $membre = $this->user();

        return $membre->password !== null
            && ($this->has('mot_de_passe') || ($this->has('email') && $this->input('email') !== $membre->email));
    }
}
