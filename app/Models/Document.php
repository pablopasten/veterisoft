<?php
namespace App\Models;
class Document extends TenantModel
{
    protected function casts(): array { return ['published_at'=>'datetime']; }
    public function user() { return $this->belongsTo(User::class,'user_id')->where('users.clinic_id',$this->clinic_id); }
}
