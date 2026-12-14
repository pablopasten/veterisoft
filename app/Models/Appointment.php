<?php
namespace App\Models;
class Appointment extends TenantModel
{
    protected function casts(): array { return ['starts_at'=>'immutable_datetime','ends_at'=>'immutable_datetime']; }
    public function pet() { return $this->belongsTo(Pet::class,'pet_id'); }
    public function doctor() { return $this->belongsTo(User::class,'doctor_id')->where('users.clinic_id',$this->clinic_id); }
    public function service() { return $this->belongsTo(Service::class,'service_id'); }
}
