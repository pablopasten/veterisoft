<?php
namespace App\Http\Controllers;
use App\Models\{Appointment,Pet,User,Service};
use App\Services\{AgendaService,Audit};
use Illuminate\Http\Request;

class AgendaController extends Controller
{
    public function index(Request $r) {
        $this->allow($r,'admin','doctor','assistant','technician');
        $d=$r->validate(['date'=>'nullable|date_format:Y-m-d']); $date=$d['date']??now(config('veterisoft.timezone'))->toDateString();
        $day=\Carbon\CarbonImmutable::parse($date,config('veterisoft.timezone'))->startOfDay();
        $start=$day->utc(); $end=$day->addDay()->utc();
        return view('agenda',['appointments'=>Appointment::where('starts_at','>=',$start)->where('starts_at','<',$end)->orderBy('starts_at')->get(),
            'doctors'=>User::where('clinic_id',$this->clinic()->id)->where('active',true)->get()->filter(fn($u)=>$u->hasRole('doctor')),
            'services'=>Service::all(),'date'=>$date,'pets'=> $r->filled('rut')
                ? Pet::whereIn('tutor_id',\App\Models\Tutor::where('rut_hash',\App\Support\Rut::fingerprint($r->string('rut')->toString(),$this->clinic()->id))->select('id'))->get()
                : Pet::where('active',true)->latest()->limit(100)->get()]);
    }
    public function slots(Request $r,AgendaService $service) {
        $r->validate(['doctor_id'=>'required|integer','service_id'=>'required|integer','date'=>'required|date_format:Y-m-d']);
        abort_if($this->clinic()->accessState()==='suspended',423);
        $doctor=User::where('clinic_id',$this->clinic()->id)->findOrFail($r->integer('doctor_id'));
        $type=Service::findOrFail($r->integer('service_id'));
        if(!$r->user() || $r->user()->clinic_id!==$this->clinic()->id) abort_unless($type->public,404);
        return response()->json($service->slots($doctor,$type,$r->string('date')->toString()));
    }
    public function book(Request $r,AgendaService $service) {
        $this->allow($r,'admin','doctor','assistant');
        $d=$r->validate(['pet_id'=>'required|integer','doctor_id'=>'required|integer','service_id'=>'required|integer','starts_at'=>'required|date','reason'=>'nullable|string|max:1000']);
        $a=$service->book($d['pet_id'],$d['doctor_id'],$d['service_id'],$d['starts_at'],$d['reason']??null);
        return $this->done('Cita registrada.');
    }
    public function state(Request $r,string $clinic,int $id) {
        $this->allow($r,'admin','doctor','assistant');
        $d=$r->validate(['status'=>'required|in:confirmed,cancelled,no_show']);
        $a=Appointment::findOrFail($id);
        abort_if($a->status==='attended',422,'Una atención realizada no se puede cancelar.');
        $a->update($d); Audit::record('appointment.status','appointments',$id,$d); return $this->done();
    }
}
