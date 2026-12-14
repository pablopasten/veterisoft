<?php
namespace App\Models;

use App\Support\ClinicContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

abstract class TenantModel extends Model
{
    protected $guarded = ['id', 'clinic_id'];
    protected static function booted(): void
    {
        static::addGlobalScope('clinic', function (Builder $query) {
            $query->where($query->getModel()->qualifyColumn('clinic_id'), app(ClinicContext::class)->id());
        });
        static::creating(function (TenantModel $model) {
            $model->clinic_id = app(ClinicContext::class)->id();
        });
    }
}
