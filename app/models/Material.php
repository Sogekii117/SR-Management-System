<?php

namespace App\Models;

class Material extends BaseModel
{
    protected string $table = 'materials';
    protected array $fillable = ['category_id', 'unit_id', 'name', 'min_stock', 'cost_per_unit', 'is_active'];
}
