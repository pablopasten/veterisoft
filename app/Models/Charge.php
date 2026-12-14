<?php
namespace App\Models;
class Charge extends TenantModel
{
    protected function casts(): array { return ['quantity'=>'decimal:3']; }
}
