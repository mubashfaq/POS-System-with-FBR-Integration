<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PackingLevel extends Model
{
    use HasFactory;

    protected $fillable = [
        'packing_id',
        'level',
        'unit_id',
    ];

    protected $casts = [
        'level' => 'integer',
    ];

    public function packing()
    {
        return $this->belongsTo(Packing::class, 'packing_id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}

