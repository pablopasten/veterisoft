<?php
namespace App\Models;
class ClinicalEntry extends TenantModel
{
    protected function casts(): array { return ['vitals'=>'array','published_at'=>'datetime']; }
    public function user() { return $this->belongsTo(User::class,'user_id')->where('users.clinic_id',$this->clinic_id); }
}
