<?php
namespace App\Models;
class Administration extends TenantModel
{
    protected function casts(): array { return ['administered_at'=>'datetime']; }
}
