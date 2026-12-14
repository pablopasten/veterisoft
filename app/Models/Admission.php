<?php
namespace App\Models;
class Admission extends TenantModel
{
    protected function casts(): array { return ['admitted_at'=>'immutable_datetime','discharged_at'=>'immutable_datetime','published_at'=>'datetime']; }
}
