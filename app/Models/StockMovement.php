<?php
namespace App\Models;
class StockMovement extends TenantModel
{
    protected function casts(): array { return ['quantity'=>'decimal:3']; }
}
