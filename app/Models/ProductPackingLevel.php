<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductPackingLevel extends Model
{
    use HasFactory;

    protected $table = 'product_packing_levels';

    protected $fillable = [
        'product_id',
        'packing_id',
        'unit_id',
        'level',
        'contains_qty',
        'base_qty',
    ];

    protected $casts = [
        'level' => 'integer',
        'contains_qty' => 'decimal:4',
        'base_qty' => 'decimal:4',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function packing()
    {
        return $this->belongsTo(Packing::class, 'packing_id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}

