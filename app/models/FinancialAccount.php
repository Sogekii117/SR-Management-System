<?php

namespace App\Models;

class FinancialAccount extends BaseModel
{
    protected string $table = 'financial_accounts';
    protected array $fillable = ['name', 'type', 'opening_balance', 'is_active'];
}
