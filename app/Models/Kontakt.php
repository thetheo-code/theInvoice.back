<?php

namespace App\Models;

use Database\Factories\KontaktFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Kontakt extends Model
{
    /** @use HasFactory<KontaktFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'kontakte';

    protected $guarded = ['id', 'company_id'];

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
