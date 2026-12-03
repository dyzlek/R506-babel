<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use App\Babel\FormatExport;
use App\Exceptions\ErreurApi;
use Illuminate\Foundation\Http\FormRequest;

/**
 * M12 : le fichier d'export, envoyé tel quel en JSON dans le corps de la requête. Tout est vérifié avant
 * d'importer quoi que ce soit : la taille ici, le contenu dans App\Babel\FormatExport.
 */
class ImporterCompteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Aucune règle Laravel : FormatExport explique pourquoi. */
    protected function prepareForValidation(): void
    {
        // Avant de décoder le JSON : décodé, un gros fichier prend bien plus de place en mémoire.
        // getContent() : le corps brut de la requête ; strlen : sa taille en octets.
        if (strlen($this->getContent()) > Contrat::IMPORT_MAX_OCTETS) {
            throw ErreurApi::une('ERR_INVALID_IMPORT', null, 'Le fichier dépasse 10 Mo.');
        }

        // Vérifie tout le fichier ; lance une ErreurApi 422 avec la liste des problèmes s'il y en a.
        app(FormatExport::class)->verifier($this->fichier());
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [];
    }

    /**
     * Le corps seul : all() y mélangerait les paramètres de l'URL.
     *
     * @return array<mixed>
     */
    public function fichier(): array
    {
        return $this->json()->all();
    }
}
