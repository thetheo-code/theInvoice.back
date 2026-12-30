<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class IndexRechnungRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'suche' => ['nullable', 'string', 'max:100'],
            'datum_von' => ['nullable', 'date_format:Y-m-d'],
            'datum_bis' => ['nullable', 'date_format:Y-m-d'],
            'betrag_von' => ['nullable', 'numeric'],
            'betrag_bis' => ['nullable', 'numeric'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
