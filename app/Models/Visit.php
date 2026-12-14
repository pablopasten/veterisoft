<?php
namespace App\Models;
class Visit extends TenantModel
{
    protected function casts(): array { return ['attended_at'=>'immutable_datetime','published_at'=>'datetime','closed_at'=>'datetime']; }
    public function doctor() { return $this->belongsTo(User::class,'doctor_id')->where('users.clinic_id',$this->clinic_id); }
}
