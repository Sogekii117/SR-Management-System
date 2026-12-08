<?php

namespace App\Models;

class Customer extends BaseModel
{
    protected string $table = 'customers';
    protected array $fillable = ['name', 'contact_number', 'email', 'address', 'notes', 'is_active'];
}
