<?php

namespace App\Models;

use Database\Factories\AusgangsrechnungFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ausgangsrechnung extends Model
{
    /** @use HasFactory<AusgangsrechnungFactory> */
    use HasFactory;

    protected $table = 'ausgangsrechnungen';

    protected $guarded = ['id', 'company_id'];

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * A deleted contact still belongs to its old invoices.
     *
     * @return BelongsTo<Kontakt, $this>
     */
    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class)->withTrashed();
    }

    /**
     * @return HasMany<Zeile, $this>
     */
    public function zeilen(): HasMany
    {
        return $this->hasMany(Zeile::class);
    }
}
