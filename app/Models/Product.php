<?php
namespace App\Models;
class Product extends TenantModel
{
    protected function casts(): array { return ['minimum_stock'=>'decimal:3','active'=>'boolean']; }
}
