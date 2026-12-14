<?php
namespace App\Http\Controllers;
use App\Models\{Tutor,Pet,Visit,Admission,Document,Vaccination,LabExam,User};
use App\Support\Rut;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PatientController extends Controller
{
    public function index(Request $r) {
        $this->allow($r,'admin','doctor','assistant','technician');
        $tutor=null; $pets=collect();
        if($r->filled('rut')) {
            $tutor=Tutor::where('rut_hash',Rut::fingerprint($r->string('rut')->toString(),$this->clinic()->id))->first();
            if($tutor) $pets=Pet::where('tutor_id',$tutor->id)->get();
        } else $pets=Pet::latest()->limit(30)->get();
        return view('patients.index',compact('tutor','pets'));
    }
    public function tutor(Request $r,string $clinic,?int $id=null) {
        $this->allow($r,'admin','doctor','assistant');
        $d=$r->validate(['rut'=>'required|string|max:20','name'=>'required|string|max:150','email'=>'required|email|max:180',
            'phone'=>'nullable|string|max:40','address'=>'nullable|string|max:250','privacy_acknowledged'=>'accepted']);
        $d['rut']=Rut::normalize($d['rut']); $d['rut_hash']=Rut::fingerprint($d['rut'],$this->clinic()->id);
        unset($d['privacy_acknowledged']); $d['privacy_acknowledged_at']=now();
        $duplicate=Tutor::where('rut_hash',$d['rut_hash'])->when($id,fn($q)=>$q->whereKeyNot($id))->exists();
        if($duplicate) throw \Illuminate\Validation\ValidationException::withMessages(['rut'=>'Este tutor ya está registrado en la clínica.']);
        $tutor=$id?Tutor::findOrFail($id):new Tutor; $tutor->fill($d)->save();
        Audit::record($id?'tutor.updated':'tutor.created','tutors',$tutor->id);
        return redirect('/'.$this->clinic()->slug.'/pacientes?rut='.urlencode($d['rut']))->with('status','Tutor guardado.');
    }
    public function pet(Request $r,string $clinic,?int $id=null) {
        $this->allow($r,'admin','doctor','assistant');
        $d=$r->validate(['tutor_id'=>'required|integer','name'=>'required|string|max:100','species'=>'required|string|max:80',
            'breed'=>'nullable|string|max:100','sex'=>'nullable|in:hembra,macho,no_informado','birth_date'=>'nullable|date|before_or_equal:today',
            'microchip'=>'nullable|string|max:60']);
        Tutor::findOrFail($d['tutor_id']); $pet=$id?Pet::findOrFail($id):new Pet;
        $pet->fill($d)->save(); Audit::record($id?'pet.updated':'pet.created','pets',$pet->id);
        return redirect('/'.$this->clinic()->slug.'/pacientes/'.$pet->id)->with('status','Paciente guardado.');
    }
    public function show(Request $r,string $clinic,int $id) {
        $this->allow($r,'admin','doctor','assistant','technician');
        $pet=Pet::findOrFail($id); $tutor=Tutor::findOrFail($pet->tutor_id);
        $clinical=$r->user()->hasRole('admin','doctor','technician');
        Audit::record('patient.viewed','pets',$id);
        return view('patients.show',['pet'=>$pet,'tutor'=>$tutor,
            'visits'=>$clinical?Visit::where('pet_id',$id)->latest('attended_at')->get():collect(),
            'admissions'=>$clinical?Admission::where('pet_id',$id)->latest()->get():collect(),
            'documents'=>$clinical?Document::where('pet_id',$id)->latest()->get():collect(),
            'vaccinations'=>Vaccination::where('pet_id',$id)->latest('given_at')->get(),
            'exams'=>$clinical?LabExam::where('pet_id',$id)->latest()->get():collect()]);
    }
    public function antecedents(Request $r,string $clinic,int $id) {
        $this->allow($r,'doctor'); $pet=Pet::findOrFail($id);
        $pet->update($r->validate(['antecedents'=>'nullable|string|max:10000','allergies'=>'nullable|string|max:5000']));
        Audit::record('patient.antecedents_updated','pets',$id); return $this->done();
    }
    public function visit(Request $r,string $clinic,int $id) {
        $this->allow($r,'doctor'); $pet=Pet::findOrFail($id);
        $d=$r->validate(['reason'=>'required|string|max:5000','examination'=>'nullable|string|max:10000','diagnosis'=>'nullable|string|max:10000',
            'treatment'=>'nullable|string|max:10000','internal_notes'=>'nullable|string|max:10000','public_summary'=>'nullable|string|max:10000',
            'weight'=>'nullable|numeric|min:0.001|max:10000','appointment_id'=>'nullable|integer','publish'=>'nullable|boolean']);
        DB::transaction(function()use($d,$pet,$r){
            if(!empty($d['appointment_id'])) {
                $a=\App\Models\Appointment::whereKey($d['appointment_id'])->where('pet_id',$pet->id)->lockForUpdate()->firstOrFail();
                abort_unless($a->doctor_id===$r->user()->id,403);
                if(Visit::where('appointment_id',$a->id)->exists()) throw \Illuminate\Validation\ValidationException::withMessages(['appointment_id'=>'La cita ya tiene una atención registrada.']);
                $a->update(['status'=>'attended']);
            }
            $v=Visit::create(collect($d)->except('publish')->all()+['pet_id'=>$pet->id,'doctor_id'=>$r->user()->id,
                'attended_at'=>now(),'closed_at'=>now(),'published_at'=>!empty($d['publish'])?now():null]);
            Audit::record('visit.created','visits',$v->id);
        }); return $this->done('Atención registrada y cerrada. Las correcciones se agregan como una nueva anotación.');
    }
    public function vaccination(Request $r,string $clinic,int $id) {
        $this->allow($r,'doctor'); Pet::findOrFail($id);
        $d=$r->validate(['name'=>'required|string|max:150','lot'=>'nullable|string|max:100','given_at'=>'required|date|before_or_equal:today','next_due'=>'nullable|date|after:given_at']);
        $v=Vaccination::create($d+['pet_id'=>$id,'doctor_id'=>$r->user()->id]); Audit::record('vaccination.created','vaccinations',$v->id);
        return $this->done();
    }
    public function addendum(Request $r,string $clinic,int $id) {
        $this->allow($r,'doctor'); $visit=Visit::findOrFail($id);
        $d=$r->validate(['reason'=>'required|string|min:5|max:1000','content'=>'required|string|max:10000','publish'=>'nullable|boolean']);
        $a=\App\Models\VisitAddendum::create(['visit_id'=>$id,'doctor_id'=>$r->user()->id,'reason'=>$d['reason'],
            'content'=>$d['content'],'published_at'=>!empty($d['publish'])?now():null]);
        Audit::record('visit.addendum','visit_addenda',$a->id); return $this->done('Anotación agregada. El registro original se conserva.');
    }
}
