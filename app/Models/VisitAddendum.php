<?php
namespace App\Models;
class VisitAddendum extends TenantModel
{
    protected $table='visit_addenda';
    protected function casts(): array { return ['published_at'=>'datetime']; }
    public function doctor() { return $this->belongsTo(User::class,'doctor_id')->where('users.clinic_id',$this->clinic_id); }
}
