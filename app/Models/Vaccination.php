<?php
namespace App\Models;
class Vaccination extends TenantModel
{
    protected function casts(): array { return ['given_at'=>'date','next_due'=>'date']; }
}
