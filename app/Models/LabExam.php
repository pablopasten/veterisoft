<?php
namespace App\Models;
class LabExam extends TenantModel
{
    protected function casts(): array { return ['published_at'=>'datetime']; }
    public function pet() { return $this->belongsTo(Pet::class,'pet_id'); }
    public function doctor() { return $this->belongsTo(User::class,'doctor_id')->where('users.clinic_id',$this->clinic_id); }
}
