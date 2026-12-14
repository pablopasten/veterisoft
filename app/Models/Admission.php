<?php
namespace App\Models;
class Admission extends TenantModel
{
    protected function casts(): array { return ['admitted_at'=>'immutable_datetime','discharged_at'=>'immutable_datetime','published_at'=>'datetime']; }
    public function pet() { return $this->belongsTo(Pet::class,'pet_id'); }
    public function doctor() { return $this->belongsTo(User::class,'doctor_id')->where('users.clinic_id',$this->clinic_id); }
    public function bed() { return $this->belongsTo(Bed::class,'bed_id'); }
}
