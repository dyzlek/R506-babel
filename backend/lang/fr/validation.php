<?php

/*
 * Les messages de validation en français : le contrat d'API demande une phrase lisible en français.
 * Seulement les règles dont on se sert ; pour les autres, Laravel reprend l'anglais (APP_FALLBACK_LOCALE).
 */

return [

    'array' => 'Le champ « :attribute » doit être une liste ou un objet.',
    'boolean' => 'Le champ « :attribute » doit valoir vrai ou faux.',
    'confirmed' => 'La confirmation du champ « :attribute » ne correspond pas.',
    'current_password' => 'Le mot de passe est incorrect.',
    'date' => 'Le champ « :attribute » doit être une date.',
    'email' => 'Le champ « :attribute » doit être une adresse email valide.',
    'exists' => 'La valeur du champ « :attribute » n\'existe pas.',
    'filled' => 'Le champ « :attribute » ne peut pas être vide.',
    'in' => 'La valeur du champ « :attribute » n\'est pas permise.',
    'integer' => 'Le champ « :attribute » doit être un nombre entier.',
    'list' => 'Le champ « :attribute » doit être une liste.',
    'max' => [
        'array' => 'Le champ « :attribute » ne peut pas avoir plus de :max éléments.',
        'numeric' => 'Le champ « :attribute » ne peut pas dépasser :max.',
        'string' => 'Le champ « :attribute » ne peut pas dépasser :max caractères.',
    ],
    'min' => [
        'array' => 'Le champ « :attribute » doit avoir au moins :min éléments.',
        'numeric' => 'Le champ « :attribute » doit valoir au moins :min.',
        'string' => 'Le champ « :attribute » doit faire au moins :min caractères.',
    ],
    'password' => [
        'min' => 'Le champ « :attribute » doit faire au moins :min caractères.',
    ],
    'present' => 'Le champ « :attribute » est obligatoire, même vide.',
    'regex' => 'Le format du champ « :attribute » n\'est pas valide.',
    'required' => 'Le champ « :attribute » est obligatoire.',
    'required_if' => 'Le champ « :attribute » est obligatoire quand « :other » vaut :value.',
    'string' => 'Le champ « :attribute » doit être un texte.',
    'unique' => 'Cette valeur du champ « :attribute » est déjà prise.',
    'uuid' => 'Le champ « :attribute » doit être un UUID.',

    // Le nom affiché d'un champ, quand il ne se lit pas bien tel quel.
    'attributes' => [
        'est_publique' => 'publique',
        'expire_le' => 'date d\'expiration',
        'mot_de_passe' => 'mot de passe',
        'mot_de_passe_actuel' => 'mot de passe actuel',
        'password' => 'mot de passe',
    ],

];
