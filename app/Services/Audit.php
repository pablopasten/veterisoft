<?php
namespace App\Services;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
final class Audit
{
    public static function record(string $action, string $entity, ?int $id = null, array $meta = []): void
    {
        $user=Auth::user();
        $idUser=$user && $user->clinic_id===app(\App\Support\ClinicContext::class)->id() ? $user->id : null;
        AuditLog::create(['user_id'=>$idUser,'action'=>$action,'entity'=>$entity,
            'entity_id'=>$id,'metadata'=>$meta]);
    }
}
