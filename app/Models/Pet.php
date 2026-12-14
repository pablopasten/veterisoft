<?php
namespace App\Models;
class Pet extends TenantModel
{
    protected function casts(): array { return ['birth_date'=>'date','active'=>'boolean']; }
    public function tutor() { return $this->belongsTo(Tutor::class,'tutor_id')->where('tutors.clinic_id',$this->clinic_id); }
}
