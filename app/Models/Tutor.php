<?php
namespace App\Models;
class Tutor extends TenantModel
{
    protected function casts(): array { return ['rut'=>'encrypted','name'=>'encrypted','email'=>'encrypted','phone'=>'encrypted','address'=>'encrypted','privacy_acknowledged_at'=>'datetime']; }
}
