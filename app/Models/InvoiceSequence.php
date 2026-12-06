<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Last issued number per invoice series ("2026", "M26-01"); locked while a number is taken. */
#[Fillable(['series', 'last_number'])]
class InvoiceSequence extends Model
{
    protected $primaryKey = 'series';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['last_number' => 'integer'];
    }
}
