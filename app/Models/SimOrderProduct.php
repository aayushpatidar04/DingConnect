<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SimOrderProduct extends Model
{
    protected $fillable = [
        'provider_name',
        'category',
        'limit',
    ];

    protected $casts = [
        'limit' => 'integer',
    ];

    public function orderItems(): HasMany
    {
        return $this->hasMany(SimOrderItem::class);
    }
}
