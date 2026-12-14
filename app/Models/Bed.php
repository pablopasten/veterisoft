<?php
namespace App\Models;
class Bed extends TenantModel
{
    protected function casts(): array { return ['active'=>'boolean']; }
}
