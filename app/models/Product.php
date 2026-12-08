<?php

namespace App\Models;

class Product extends BaseModel
{
    protected string $table = 'products';
    protected array $fillable = [
        'category_id', 'name', 'product_code', 'description', 'image_path',
        'pricing_method', 'base_price', 'price_mode', 'markup_value',
        'pricing_rate', 'pricing_units', 'is_active',
    ];
}
