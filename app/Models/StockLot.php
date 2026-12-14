<?php
namespace App\Models;
class StockLot extends TenantModel
{
    protected function casts(): array { return ['quantity'=>'decimal:3','expires_at'=>'date']; }
}
