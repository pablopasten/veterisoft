<?php
namespace App\Models;
class Visit extends TenantModel
{
    protected function casts(): array { return ['attended_at'=>'immutable_datetime','published_at'=>'datetime','closed_at'=>'datetime']; }
}
