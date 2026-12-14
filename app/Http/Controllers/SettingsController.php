<?php
namespace App\Http\Controllers;
use App\Models\{Service,Bed,PrivacyRequest,AuditLog,Tutor};
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SettingsController extends Controller
{
    public function index(Request $r) {
        $this->allow($r,'admin'); return view('settings',['services'=>Service::all(),'beds'=>Bed::all(),
            'requests'=>PrivacyRequest::latest()->get(),'audits'=>AuditLog::latest()->limit(50)->get()]);
    }
    public function save(Request $r) {
        $this->allow($r,'admin');
        $d=$r->validate(['name'=>'required|string|max:150','email'=>'required|email|max:180','phone'=>'nullable|string|max:40',
            'address'=>'nullable|string|max:250','approve_bookings'=>'required|boolean','logo'=>'nullable|image|mimes:png,jpg,jpeg,webp|max:1024|dimensions:max_width=2500,max_height=2500']);
        $logo=$r->file('logo'); unset($d['logo']); $d['settings']=array_merge($this->clinic()->settings??[],['approve_bookings'=>(bool)$d['approve_bookings']]); unset($d['approve_bookings']);
        if($logo) {
            $image=imagecreatefromstring(file_get_contents($logo->getRealPath()));
            if(!$image) abort(422,'No se pudo procesar la imagen.');
            $path='clinics/'.$this->clinic()->id.'/branding/'.\Illuminate\Support\Str::uuid().'.png';
            ob_start(); imagepng($image); $png=ob_get_clean(); imagedestroy($image); Storage::disk('local')->put($path,$png); $d['logo_path']=$path;
        }
        $this->clinic()->update($d); Audit::record('clinic.settings','clinics',$this->clinic()->id); return $this->done();
    }
    public function logo() {
        abort_unless($this->clinic()->logo_path && Storage::disk('local')->exists($this->clinic()->logo_path),404);
        return response(Storage::disk('local')->get($this->clinic()->logo_path),200,['Content-Type'=>'image/png']);
    }
    public function service(Request $r,string $clinic,?int $id=null) {
        $this->allow($r,'admin'); $d=$r->validate(['name'=>'required|string|max:120','duration_minutes'=>'required|integer|min:5|max:480','price'=>'required|integer|min:0|max:100000000','public'=>'required|boolean']);
        $s=$id?Service::findOrFail($id):new Service; $s->fill($d)->save(); Audit::record('service.saved','services',$s->id); return $this->done();
    }
    public function bed(Request $r,string $clinic,?int $id=null) {
        $this->allow($r,'admin'); $d=$r->validate(['name'=>'required|string|max:120','daily_price'=>'required|integer|min:0|max:100000000','active'=>'required|boolean']);
        $b=$id?Bed::findOrFail($id):new Bed; $b->fill($d)->save(); Audit::record('bed.saved','beds',$b->id); return $this->done();
    }
    public function privacy(Request $r,string $clinic,int $id) {
        $this->allow($r,'admin'); $d=$r->validate(['status'=>'required|in:in_review,completed,rejected']);
        $p=PrivacyRequest::findOrFail($id); $p->update($d); Audit::record('privacy.status','privacy_requests',$p->id,$d); return $this->done();
    }
    public function export(Request $r,string $clinic,int $id) {
        $this->allow($r,'admin'); $tutor=Tutor::findOrFail($id);
        $pets=\App\Models\Pet::where('tutor_id',$id)->get(); $ids=$pets->pluck('id');
        Audit::record('tutor.exported','tutors',$id);
        return response()->streamDownload(function()use($tutor,$pets,$ids){
            echo json_encode(['tutor'=>$tutor->toArray(),'pets'=>$pets->toArray(),
                'visits'=>\App\Models\Visit::whereIn('pet_id',$ids)->get()->toArray(),
                'vaccinations'=>\App\Models\Vaccination::whereIn('pet_id',$ids)->get()->toArray(),
                'admissions'=>\App\Models\Admission::whereIn('pet_id',$ids)->get()->toArray(),
                'documents'=>\App\Models\Document::whereIn('pet_id',$ids)->get(['id','title','kind','version','published_at'])->toArray()],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
        },'exportacion-tutor-'.$id.'.json',['Content-Type'=>'application/json']);
    }
}
