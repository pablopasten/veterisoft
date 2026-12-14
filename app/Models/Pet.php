<?php
namespace App\Models;
class Pet extends TenantModel
{
    protected function casts(): array { return ['birth_date'=>'date','active'=>'boolean']; }
}
