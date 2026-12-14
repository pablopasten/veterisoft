<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Clinic extends Model
{
    protected $guarded = ['id'];
    protected function casts(): array { return ['paid_until'=>'immutable_datetime', 'settings'=>'array']; }
    public function plan() { return $this->belongsTo(Plan::class); }
    public function accessState(): string
    {
        if ($this->status !== 'active' || !$this->paid_until) return 'suspended';
        if (now()->lt($this->paid_until)) return 'active';
        return now()->lt($this->paid_until->addHours(72)) ? 'grace' : 'suspended';
    }
}
