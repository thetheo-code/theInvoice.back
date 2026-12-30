<?php

namespace App\Models;

use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    /**
     * An invoice needs the tax number or the VAT id of the issuer (§ 14 UStG, EN 16931).
     */
    public function hatSteuerkennung(): bool
    {
        return filled($this->steuernummer) || filled($this->ustid);
    }
}
