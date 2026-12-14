<?php
namespace App\Http\Controllers;
use App\Models\{Tutor,Pet,Visit,Document,LabExam,Admission,ClinicalEntry,Vaccination,User,Service,Appointment,PrivacyRequest};
use App\Support\Rut;
use App\Services\{AgendaService,Audit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,Hash,Mail,RateLimiter};

class PortalController extends Controller
{
    public function index(Request $r) {
        if($this->clinic()->accessState()==='suspended') return response()->view('portal.unavailable',[],423);
        return view('portal.login');
    }
    public function sendCode(Request $r) {
        abort_if($this->clinic()->accessState()==='suspended',423);
        abort_unless(config('veterisoft.mail_ready'),503,'El envío de códigos todavía no está disponible. Contacta a tu clínica.');
        $d=$r->validate(['rut'=>'required|string|max:20']);
        $hash=Rut::fingerprint($d['rut'],$this->clinic()->id);
        $challenge=(string)\Illuminate\Support\Str::uuid(); $code=(string)random_int(100000,999999);
        $tutor=Tutor::where('rut_hash',$hash)->first();
        $r->session()->put('tutor_challenge',$challenge);
        Cache::put('otp:'.$challenge,['clinic_id'=>$this->clinic()->id,'tutor_id'=>$tutor?->id,'code'=>Hash::make($code)],now()->addMinutes(10));
        // El mismo mensaje evita revelar si un RUT está registrado.
        if($tutor) Mail::raw('Tu código para '.$this->clinic()->name.' es '.$code.'. Vence en 10 minutos. No lo compartas.',fn($m)=>$m->to($tutor->email)->subject('Código de acceso · Veterisoft'));
        return redirect('/'.$this->clinic()->slug.'/verificar')->with('status','Si el RUT está registrado, enviamos un código al correo que la clínica tiene asociado.');
    }
    public function code() { return view('portal.code'); }
    public function verify(Request $r) {
        abort_if($this->clinic()->accessState()==='suspended',423); $r->validate(['code'=>'required|digits:6']);
        $challenge=$r->session()->get('tutor_challenge','missing'); $key='otp:'.$challenge; $attemptKey='otp-attempt:'.$challenge;
        $value=Cache::get($key);
        if(RateLimiter::tooManyAttempts($attemptKey,5)) { Cache::forget($key); abort(429,'Solicita un código nuevo.'); }
        RateLimiter::hit($attemptKey,600);
        if(!$value || $value['clinic_id']!==$this->clinic()->id || !$value['tutor_id'] || !Hash::check($r->string('code')->toString(),$value['code']))
            throw \Illuminate\Validation\ValidationException::withMessages(['code'=>'Código incorrecto o vencido.']);
        Cache::forget($key); $r->session()->forget('tutor_challenge'); $r->session()->regenerate();
        $r->session()->put('tutor_auth',['clinic_id'=>$this->clinic()->id,'tutor_id'=>$value['tutor_id'],'expires_at'=>time()+1800]);
        Audit::record('portal.login','tutors',$value['tutor_id']); return redirect('/'.$this->clinic()->slug.'/mis-mascotas');
    }
    private function tutor(Request $r,bool $allowSuspended=false): Tutor {
        if(!$allowSuspended) abort_if($this->clinic()->accessState()==='suspended',423);
        $auth=$r->session()->get('tutor_auth',[]);
        abort_unless(($auth['clinic_id']??null)===$this->clinic()->id && ($auth['expires_at']??0)>time(),403,'Tu sesión venció. Ingresa nuevamente.');
        return Tutor::findOrFail($auth['tutor_id']);
    }
    public function pets(Request $r) {
        $tutor=$this->tutor($r); $pets=Pet::where('tutor_id',$tutor->id)->get();
        return view('portal.pets',['tutor'=>$tutor,'pets'=>$pets]);
    }
    public function show(Request $r,string $clinic,int $id) {
        $tutor=$this->tutor($r); $pet=Pet::where('tutor_id',$tutor->id)->findOrFail($id);
        // Solo se seleccionan campos expresamente publicados, nunca notas internas.
        $visits=Visit::where('pet_id',$id)->whereNotNull('published_at')->latest('attended_at')->get(['id','doctor_id','attended_at','public_summary']);
        $admissions=Admission::where('pet_id',$id)->whereNotNull('published_at')->latest()->get(['id','admitted_at','discharged_at','discharge_summary','home_instructions']);
        return view('portal.pet',['pet'=>$pet,'visits'=>$visits,'admissions'=>$admissions,
            'updates'=>ClinicalEntry::whereIn('admission_id',Admission::where('pet_id',$id)->select('id'))->whereNotNull('published_at')->latest()->get(['content','created_at']),
            'documents'=>Document::where('pet_id',$id)->whereNotNull('published_at')->latest()->get(['id','title','kind','version','created_at']),
            'exams'=>LabExam::where('pet_id',$id)->latest()->get(['id','name','status','created_at']),
            'vaccinations'=>Vaccination::where('pet_id',$id)->latest('given_at')->get(),
            'appointments'=>Appointment::where('pet_id',$id)->where('starts_at','>=',now())->orderBy('starts_at')->get(),
            'doctors'=>User::where('clinic_id',$this->clinic()->id)->where('active',true)->get(['id','name','roles','specialties'])->filter(fn($u)=>$u->hasRole('doctor')),
            'services'=>Service::where('public',true)->get()]);
    }
    public function book(Request $r,string $clinic,int $id,AgendaService $agenda) {
        $tutor=$this->tutor($r); Pet::where('tutor_id',$tutor->id)->where('active',true)->findOrFail($id);
        $d=$r->validate(['doctor_id'=>'required|integer','service_id'=>'required|integer','starts_at'=>'required|date','reason'=>'nullable|string|max:1000']);
        Service::where('public',true)->findOrFail($d['service_id']);
        $agenda->book($id,$d['doctor_id'],$d['service_id'],$d['starts_at'],$d['reason']??null);
        return $this->done('Reserva registrada.');
    }
    public function cancel(Request $r,string $clinic,int $id) {
        $tutor=$this->tutor($r); $a=Appointment::whereIn('pet_id',Pet::where('tutor_id',$tutor->id)->select('id'))->findOrFail($id);
        abort_unless(in_array($a->status,['pending','confirmed']) && $a->starts_at->gt(now()),422);
        $a->update(['status'=>'cancelled']); Audit::record('appointment.cancelled_by_tutor','appointments',$id); return $this->done();
    }
    public function privacy(Request $r) {
        $tutor=$this->tutor($r,true); $d=$r->validate(['kind'=>'required|in:access,rectification,deletion,opposition,portability,blocking','message'=>'nullable|string|max:5000']);
        $p=PrivacyRequest::create($d+['tutor_id'=>$tutor->id]); Audit::record('privacy.requested','privacy_requests',$p->id);
        return $this->done('Solicitud registrada. La clínica debe revisar su procedencia y responder dentro del plazo aplicable.');
    }
    public function logout(Request $r) { $r->session()->forget(['tutor_auth','tutor_challenge']); $r->session()->regenerate(); return redirect('/'.$this->clinic()->slug); }
}
