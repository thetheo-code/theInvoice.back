<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class IndexKontaktRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'suche' => ['nullable', 'string', 'max:100'],
            'typ' => ['nullable', 'in:kunde,lieferant'],
            'page' => ['nullable', 'integer', 'min:1'],
            'sortierung' => ['nullable', 'in:name,typ,ort,kontaktnummer'],
            'richtung' => ['nullable', 'in:asc,desc'],
        ];
    }
}
