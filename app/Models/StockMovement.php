<?php
namespace App\Models;
class StockMovement extends TenantModel
{
    protected function casts(): array { return ['quantity'=>'decimal:3']; }
    public function lot() { return $this->belongsTo(StockLot::class,'lot_id'); }
    public function user() { return $this->belongsTo(User::class,'user_id')->where('users.clinic_id',$this->clinic_id); }
}
