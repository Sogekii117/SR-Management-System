<?php

namespace App\Models;

class Supplier extends BaseModel
{
    protected string $table = 'suppliers';
    protected array $fillable = ['name', 'contact_person', 'phone', 'email', 'address', 'shopee_url', 'tiktok_url', 'website_url', 'notes', 'is_active'];
}
