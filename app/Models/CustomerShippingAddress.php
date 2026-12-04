<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerShippingAddress extends Model
{
    protected $fillable = ['user_id', 'nickname', 'address', 'is_default'];

    protected function casts(): array
    {
        return ['address' => 'array', 'is_default' => 'boolean'];
    }
}
