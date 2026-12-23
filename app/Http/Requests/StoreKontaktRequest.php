<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreKontaktRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'typ' => ['required', 'in:kunde,lieferant,beides'],
            'kontaktnummer' => [
                'required', 'string', 'max:255',
                Rule::unique('kontakte')->where('company_id', $this->user()->company_id)->withoutTrashed(),
            ],
            'firmenname' => ['nullable', 'required_without:ansprechpartner', 'string', 'max:255'],
            'ansprechpartner' => ['nullable', 'required_without:firmenname', 'string', 'max:255'],
            'strasse' => ['required', 'string', 'max:255'],
            'plz' => ['required', 'string', 'max:255'],
            'ort' => ['required', 'string', 'max:255'],
            'land' => ['required', 'string', 'size:2'],
            'email' => ['nullable', 'email', 'max:255'],
            'telefon' => ['nullable', 'string', 'max:255'],
            'notizen' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
