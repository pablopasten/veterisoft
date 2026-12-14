<?php
namespace App\Http\Controllers;
use App\Models\{LabExam,Pet,Document,Visit,Admission};
use App\Services\{FileService,Audit,CareService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LabController extends Controller
{
    private function access(Request $r): void { $this->allow($r,'doctor','laboratorist'); abort_unless($this->clinic()->plan->laboratory,403); }
    public function index(Request $r) { $this->access($r); return view('laboratory',['exams'=>LabExam::latest()->limit(100)->get(),'pets'=>Pet::orderBy('name')->get()]); }
    public function requestExam(Request $r) {
        $this->access($r); $this->allow($r,'doctor');
        $d=$r->validate(['pet_id'=>'required|integer','visit_id'=>'nullable|integer','admission_id'=>'nullable|integer',
            'name'=>'required|string|max:180','notes'=>'nullable|string|max:5000','price'=>'nullable|integer|min:0|max:100000000','request_key'=>'required|uuid']);
        Pet::findOrFail($d['pet_id']);
        if(!empty($d['visit_id'])) Visit::where('pet_id',$d['pet_id'])->findOrFail($d['visit_id']);
        DB::transaction(function()use($d,$r){
            if(!empty($d['admission_id'])) {
                Admission::where('pet_id',$d['pet_id'])->findOrFail($d['admission_id']);
                app(CareService::class)->openAdmission($d['admission_id']);
                if(!empty($d['price'])) app(CareService::class)->charge($d['admission_id'],$d['name'],1,$d['price'],$d['request_key'],$r->user());
            }
            $exam=LabExam::create(collect($d)->except(['price','request_key'])->all()+['doctor_id'=>$r->user()->id]);
            Audit::record('exam.requested','lab_exams',$exam->id);
        }); return $this->done('Examen solicitado.');
    }
    public function state(Request $r,string $clinic,int $id) {
        $this->access($r); $d=$r->validate(['status'=>'required|in:sample_received,processing,rejected,cancelled','rejection_reason'=>'nullable|string|max:1000']);
        DB::transaction(function()use($d,$id){
            $e=LabExam::whereKey($id)->lockForUpdate()->firstOrFail();
            $allowed=['requested'=>['sample_received','rejected','cancelled'],'sample_received'=>['processing','rejected','cancelled'],'processing'=>['rejected','cancelled']];
            abort_unless(in_array($d['status'],$allowed[$e->status]??[]),422,'Transición de examen no permitida.');
            if(in_array($d['status'],['rejected','cancelled']) && empty($d['rejection_reason'])) throw \Illuminate\Validation\ValidationException::withMessages(['rejection_reason'=>'Indica el motivo.']);
            $e->update($d); Audit::record('exam.status','lab_exams',$id,['status'=>$d['status']]);
        }); return $this->done();
    }
    public function result(Request $r,string $clinic,int $id,FileService $files) {
        $this->access($r); $r->validate(['file'=>'required|file|max:10240','title'=>'required|string|max:180']);
        DB::transaction(function()use($id,$r,$files){
            $e=LabExam::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($e->status,['processing','result_loaded','published']),422,'El examen debe estar en proceso.');
            $files->store($r->file('file'),['pet_id'=>$e->pet_id,'exam_id'=>$id,'title'=>$r->string('title')->toString(),'kind'=>'lab_result'],$r->user()->id);
            $e->update(['status'=>'result_loaded','published_at'=>null]);
        }); return $this->done('Resultado cargado. Requiere revisión médica para publicarse.');
    }
    public function publish(Request $r,string $clinic,int $id) {
        $this->access($r); $this->allow($r,'doctor');
        DB::transaction(function()use($id){
            $e=LabExam::whereKey($id)->lockForUpdate()->firstOrFail(); abort_unless($e->status==='result_loaded',422);
            $doc=Document::where('exam_id',$id)->orderByDesc('version')->firstOrFail();
            $doc->update(['published_at'=>now()]); $e->update(['status'=>'published','published_at'=>now()]);
            Audit::record('exam.published','lab_exams',$id,['version'=>$doc->version]);
            \App\Services\Notifications::pet($e->pet_id,'Resultado disponible','Hay un resultado de examen publicado en el portal de tu clínica.');
        }); return $this->done('Resultado publicado para el tutor.');
    }
}
