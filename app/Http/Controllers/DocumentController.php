<?php
namespace App\Http\Controllers;
use App\Models\{Document,Pet,Tutor,Visit,Admission,User,Charge,AccountPayment};
use App\Services\{FileService,Audit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Barryvdh\DomPDF\Facade\Pdf;

class DocumentController extends Controller
{
    public function upload(Request $r,FileService $files) {
        $this->allow($r,'doctor','admin');
        $d=$r->validate(['pet_id'=>'required|integer','visit_id'=>'nullable|integer','admission_id'=>'nullable|integer',
            'kind'=>'required|in:external_exam,consent,attachment','title'=>'required|string|max:180',
            'file'=>'required|file|max:10240','publish'=>'nullable|boolean']);
        $file=$d['file']; unset($d['file']); $d['published_at']=!empty($d['publish'])?now():null; unset($d['publish']);
        $files->store($file,$d,$r->user()->id); return $this->done('Archivo guardado de forma privada.');
    }
    public function prescription(Request $r) {
        $this->allow($r,'doctor');
        $d=$r->validate(['pet_id'=>'required|integer','visit_id'=>'nullable|integer','admission_id'=>'nullable|integer',
            'title'=>'required|string|max:180','content'=>'required|string|max:15000','publish'=>'nullable|boolean']);
        Pet::findOrFail($d['pet_id']);
        foreach(['visit_id'=>Visit::class,'admission_id'=>Admission::class] as $key=>$model) if(!empty($d[$key])) $model::where('pet_id',$d['pet_id'])->findOrFail($d[$key]);
        $d['published_at']=!empty($d['publish'])?now():null; unset($d['publish']);
        $doc=Document::create($d+['kind'=>'prescription','user_id'=>$r->user()->id]); Audit::record('prescription.created','documents',$doc->id);
        return $this->done('Receta registrada.');
    }
    public function download(Request $r,string $clinic,int $id) {
        $doc=Document::findOrFail($id); $pet=Pet::findOrFail($doc->pet_id);
        $staff=$r->user() && $r->user()->clinic_id===$this->clinic()->id && $r->user()->active && !$r->user()->must_change_password;
        abort_if($this->clinic()->accessState()==='suspended',423);
        if($staff) abort_unless($r->user()->hasRole('admin','doctor','technician') || ($r->user()->hasRole('laboratorist') && $doc->exam_id && $this->clinic()->plan->laboratory),403);
        else {
            $auth=$r->session()->get('tutor_auth',[]);
            abort_unless(($auth['clinic_id']??null)===$this->clinic()->id && ($auth['tutor_id']??null)===$pet->tutor_id && ($auth['expires_at']??0)>time() && $doc->published_at,403);
        }
        Audit::record('document.downloaded','documents',$doc->id);
        if($doc->path) return Storage::disk('local')->download($doc->path,'documento-'.$doc->id.'.'.pathinfo($doc->path,PATHINFO_EXTENSION),['Content-Type'=>$doc->mime]);
        return Pdf::loadView('pdf.document',['clinic'=>$this->clinic(),'doc'=>$doc,'pet'=>$pet,
            'tutor'=>Tutor::findOrFail($pet->tutor_id),'doctor'=>User::where('clinic_id',$this->clinic()->id)->findOrFail($doc->user_id)])
            ->setOption('isRemoteEnabled',false)->download('receta-'.$doc->id.'.pdf');
    }
    public function account(Request $r,string $clinic,int $id) {
        $this->allow($r,'admin','doctor','assistant'); $admission=Admission::findOrFail($id); $pet=Pet::findOrFail($admission->pet_id);
        return Pdf::loadView('pdf.account',['clinic'=>$this->clinic(),'admission'=>$admission,'pet'=>$pet,'tutor'=>Tutor::findOrFail($pet->tutor_id),
            'charges'=>Charge::where('admission_id',$id)->get(),'payments'=>AccountPayment::where('admission_id',$id)->get()])->setOption('isRemoteEnabled',false)->download('cuenta-'.$id.'.pdf');
    }
}
