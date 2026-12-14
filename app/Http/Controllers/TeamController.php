<?php
namespace App\Http\Controllers;
use App\Models\{User,Appointment,ScheduleBlock};
use App\Services\StaffService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TeamController extends Controller
{
    public function index(Request $r) {
        $this->allow($r,'admin');
        return view('team',['users'=>User::where('clinic_id',$this->clinic()->id)->orderBy('name')->get(),
            'blocks'=>ScheduleBlock::where('ends_at','>',now())->get()]);
    }
    public function save(Request $r, string $clinic, ?int $id=null) {
        $this->allow($r,'admin');
        $d=$r->validate(['name'=>'required|string|max:120','email'=>['required','email','max:180',Rule::unique('users')->where('clinic_id',$this->clinic()->id)->ignore($id)],
            'roles'=>'required|array|min:1','roles.*'=>Rule::in(['admin','doctor','assistant','technician','laboratorist']),
            'password'=>[$id?'nullable':'required','string','min:12','max:200'],
            'specialties'=>'nullable|string|max:500','active'=>'required|boolean','schedule'=>'nullable|string|max:10000']);
        $d['email']=strtolower($d['email']); $d['specialties']=array_values(array_filter(array_map('trim',explode(',',$d['specialties'] ?? ''))));
        $raw=$d['schedule'] ?? '[]'; $d['schedule']=json_decode($raw,true);
        if(!is_array($d['schedule'])) throw \Illuminate\Validation\ValidationException::withMessages(['schedule'=>'El horario debe ser una lista JSON válida.']);
        if(empty($d['password'])) unset($d['password']);
        app(StaffService::class)->save($d,$id);
        $count=$id ? Appointment::where('doctor_id',$id)->where('starts_at','>',now())->whereNotIn('status',['cancelled','no_show'])->count() : 0;
        return $this->done($count?"Usuario guardado. Revisa sus $count citas futuras si cambiaste su disponibilidad.":'Usuario creado. Entrega la clave temporal de forma privada.');
    }
    public function block(Request $r) {
        $this->allow($r,'admin','doctor');
        $d=$r->validate(['doctor_id'=>'required|integer','starts_at'=>'required|date','ends_at'=>'required|date|after:starts_at','reason'=>'required|string|max:200']);
        $doctor=User::where('clinic_id',$this->clinic()->id)->findOrFail($d['doctor_id']);
        abort_unless($doctor->hasRole('doctor') && ($r->user()->hasRole('admin') || $doctor->id===$r->user()->id),403);
        foreach(['starts_at','ends_at'] as $key) $d[$key]=\Carbon\CarbonImmutable::parse($d[$key],config('veterisoft.timezone'))->utc();
        \Illuminate\Support\Facades\DB::transaction(function()use($d,$doctor){
            User::whereKey($doctor->id)->lockForUpdate()->first(); ScheduleBlock::create($d);
        });
        return $this->done('Bloqueo registrado. Las citas existentes deben revisarse y reagendarse.');
    }
}
