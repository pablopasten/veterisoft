<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Plan extends Model
{
    protected $guarded = ['id'];
    protected function casts(): array { return ['limits'=>'array', 'laboratory'=>'boolean', 'active'=>'boolean']; }
}
