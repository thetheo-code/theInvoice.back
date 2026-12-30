<?php

namespace App\Models;

use Database\Factories\ZeileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Zeile extends Model
{
    /** @use HasFactory<ZeileFactory> */
    use HasFactory;

    protected $table = 'zeilen';

    protected $guarded = ['id', 'ausgangsrechnung_id'];
}
