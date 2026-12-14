<?php
namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;
    protected $attributes = ['active'=>true,'must_change_password'=>true];
    protected $guarded = ['id','clinic_id'];
    protected $hidden = ['password','remember_token'];
    protected function casts(): array
    {
        return ['password'=>'hashed','roles'=>'array','specialties'=>'array','schedule'=>'array',
            'active'=>'boolean','must_change_password'=>'boolean'];
    }
    public function hasRole(string ...$roles): bool { return count(array_intersect($this->roles ?? [], $roles)) > 0; }
    public function clinic() { return $this->belongsTo(Clinic::class); }
}
