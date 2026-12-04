<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductStockMovement extends Model
{
    protected $fillable = ['user_id', 'quantity_delta', 'balance_after', 'reason'];
}
