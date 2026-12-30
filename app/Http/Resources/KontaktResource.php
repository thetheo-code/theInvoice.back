<?php

namespace App\Http\Resources;

use App\Models\Kontakt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Kontakt
 */
class KontaktResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->only([
            'id', 'typ', 'kontaktnummer', 'firmenname', 'ansprechpartner',
            'strasse', 'plz', 'ort', 'land', 'email', 'telefon', 'notizen', 'mail_text',
        ]);
    }
}
