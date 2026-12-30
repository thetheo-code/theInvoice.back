<?php

namespace App\Http\Requests;

use App\Models\Company;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAusgangsrechnungRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $companyId = $this->user()->company_id;

        return [
            'kontakt_id' => [
                'required', 'integer',
                Rule::exists('kontakte', 'id')->where('company_id', $companyId)->withoutTrashed(),
            ],
            'rechnungsnummer' => [
                'required', 'string', 'max:255',
                Rule::unique('ausgangsrechnungen')->where('company_id', $companyId),
            ],
            'rechnungsdatum' => ['required', 'date_format:Y-m-d'],
            'leistungsdatum_von' => ['required', 'date_format:Y-m-d'],
            'leistungsdatum_bis' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:leistungsdatum_von'],
            'faelligkeitsdatum' => ['required', 'date_format:Y-m-d', 'after_or_equal:rechnungsdatum'],
            'steuersatz' => ['required', 'integer', 'in:0,7,19'],
            'steuer_hinweis' => ['nullable', 'required_if:steuersatz,0', 'string', 'max:255'],
            'status' => ['sometimes', 'in:entwurf,versendet'], // draft or issued
            'notizen' => ['nullable', 'string', 'max:5000'],
            'zeilen' => ['required', 'array', 'list', 'max:100'],
            'zeilen.*.titel' => ['required', 'string', 'max:255'],
            'zeilen.*.beschreibung' => ['nullable', 'string', 'max:5000'],
            'zeilen.*.menge' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999'],
            'zeilen.*.typ' => ['required', 'in:stunden,anzahl,pauschal,tage'],
            'zeilen.*.einzelpreis' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $praefix = 'RE'.substr($this->input('rechnungsdatum'), 0, 4).'-';
                if (! preg_match("/^{$praefix}(\d{3}|[1-9]\d{3,8})$/", $this->input('rechnungsnummer'))) {
                    $validator->errors()->add('rechnungsnummer', "Die Rechnungsnummer muss so aussehen: {$praefix}001.");
                }
            },
            function (Validator $validator): void {
                if ($this->input('status') === 'versendet' && ! Company::find($this->user()->company_id)?->hatSteuerkennung()) {
                    $validator->errors()->add('status', 'Für eine E-Rechnung fehlt die Steuernummer oder USt-IdNr. deiner Firma. Als Entwurf speichern geht trotzdem.');
                }
            },
            function (Validator $validator): void {
                // the amount columns are decimal(10,2)
                if ($validator->errors()->isEmpty() && array_sum($this->betraege()) > 9_999_999_999) {
                    $validator->errors()->add('zeilen', 'Der Gesamtbetrag ist zu hoch.');
                }
            },
        ];
    }

    /**
     * Amounts in cents, rounded per line; the page neue Rechnung shows the same calculation.
     *
     * @return array{netto: int, steuer: int}
     */
    public function betraege(): array
    {
        $netto = (int) collect($this->input('zeilen'))
            ->sum(fn (array $zeile) => (int) round(round($zeile['menge'] * 100) * round($zeile['einzelpreis'] * 100) / 100));

        return ['netto' => $netto, 'steuer' => (int) round($netto * $this->input('steuersatz') / 100)];
    }
}
