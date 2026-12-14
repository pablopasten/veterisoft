<?php
namespace App\Services;
use App\Models\{Clinic,User,Appointment};
use App\Support\ClinicContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffService
{
    public function save(array $data,?int $id=null): User
    {
        return DB::transaction(function() use($data,$id) {
            $clinic=Clinic::whereKey(app(ClinicContext::class)->id())->lockForUpdate()->firstOrFail();
            $user=$id ? User::where('clinic_id',$clinic->id)->findOrFail($id) : new User;
            $roles=$data['roles'];
            if(in_array('laboratorist',$roles) && !$clinic->plan->laboratory) $this->fail('El plan no incluye laboratorio interno.');
            foreach($clinic->plan->limits as $role=>$limit) {
                if(!in_array($role,$roles) || !($data['active'] ?? true)) continue;
                $used=User::where('clinic_id',$clinic->id)->where('active',true)->when($id,fn($q)=>$q->where('id','!=',$id))->get()
                    ->filter(fn($u)=>$u->hasRole($role))->count();
                if($used >= $limit) $this->fail('Se alcanzó el cupo del rol '.$role.' en este plan.');
            }
            if($id && $user->hasRole('admin') && (!in_array('admin',$roles) || !($data['active'] ?? true))) {
                $admins=User::where('clinic_id',$clinic->id)->where('active',true)->where('id','!=',$id)->get()->filter(fn($u)=>$u->hasRole('admin'))->count();
                if(!$admins) $this->fail('La clínica debe conservar al menos un administrador activo.');
            }
            $schedule=$data['schedule'] ?? [];
            foreach($schedule as $shift) {
                if(!isset($shift['day'],$shift['start'],$shift['end']) || !in_array((int)$shift['day'],range(1,7))
                    || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/',$shift['start'])
                    || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/',$shift['end'])) $this->fail('Revisa los días y tramos horarios.');
            }
            $user->fill($data); $user->clinic_id=$clinic->id;
            if(isset($data['password'])) $user->must_change_password=true;
            $user->save();
            $affected=0;
            if($id && in_array('doctor',$roles)) {
                // Las citas se conservan; el administrador recibe el número a revisar.
                $affected=Appointment::where('doctor_id',$id)->where('starts_at','>',now())->whereNotIn('status',['cancelled','no_show'])->count();
            }
            Audit::record('staff.saved','users',$user->id,['appointments_to_review'=>$affected]);
            return $user;
        });
    }
    private function fail(string $message): never { throw ValidationException::withMessages(['roles'=>$message]); }
}
