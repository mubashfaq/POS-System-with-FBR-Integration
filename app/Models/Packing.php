<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Packing extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'name',
        'base_unit_id',
        'levels_count',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'levels_count' => 'integer',
    ];

    public function levels()
    {
        return $this->hasMany(PackingLevel::class)->orderBy('level', 'asc');
    }

    public function baseUnit()
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'default_packing_id');
    }

    public function getSummaryAttribute(): string
    {
        $levels = $this->levels()->with('unit')->get();

        if ($levels->isEmpty()) {
            return $this->name ?? '';
        }

        return $levels->map(fn($lvl) => $lvl->unit?->title)->filter()->implode(' → ');
    }
}

