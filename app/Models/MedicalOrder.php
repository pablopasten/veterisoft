<?php
namespace App\Models;
class MedicalOrder extends TenantModel
{
    protected function casts(): array { return ['active'=>'boolean','starts_at'=>'datetime','ends_at'=>'datetime']; }
    public function product() { return $this->belongsTo(Product::class,'product_id'); }
    public function doctor() { return $this->belongsTo(User::class,'doctor_id')->where('users.clinic_id',$this->clinic_id); }
}
