<?php
namespace App\Models;
class MedicalOrder extends TenantModel
{
    protected function casts(): array { return ['active'=>'boolean','starts_at'=>'datetime','ends_at'=>'datetime']; }
}
