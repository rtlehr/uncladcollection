<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVariant extends Model
{
    protected $fillable = ['asset_id', 'sku', 'combination_key', 'option_value_ids', 'inventory_mode', 'on_hand', 'low_stock_threshold', 'is_active', 'combination_repairs'];
    protected $casts = ['option_value_ids' => 'array', 'on_hand' => 'integer', 'reserved_quantity' => 'integer', 'low_stock_threshold' => 'integer', 'is_active' => 'boolean', 'combination_repairs' => 'array'];

    public function movements(): HasMany
    {
        return $this->hasMany(ProductStockMovement::class);
    }
}
