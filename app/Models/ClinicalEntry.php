<?php
namespace App\Models;
class ClinicalEntry extends TenantModel
{
    protected function casts(): array { return ['vitals'=>'array','published_at'=>'datetime']; }
}
