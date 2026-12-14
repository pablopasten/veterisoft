<?php
namespace App\Models;
class SubscriptionPayment extends TenantModel
{
    protected function casts(): array { return ['confirmed_at'=>'datetime']; }
}
