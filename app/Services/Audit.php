<?php
namespace App\Services;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
final class Audit
{
    public static function record(string $action, string $entity, ?int $id = null, array $meta = []): void
    {
        AuditLog::create(['user_id'=>Auth::id(),'action'=>$action,'entity'=>$entity,
            'entity_id'=>$id,'metadata'=>$meta]);
    }
}
