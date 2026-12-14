<?php
namespace App\Http\Controllers;
use App\Models\{Admission,Pet,Bed,User,ClinicalEntry,MedicalOrder,Product,StockLot,Charge,AccountPayment,Administration};
use App\Services\{CareService,Audit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HospitalController extends Controller
{
    public function index(Request $r) {
        $this->allow($r,'admin','doctor','assistant','technician');
        return view('hospital.index',['admissions'=>Admission::latest()->limit(100)->get(),
            'beds'=>Bed::where('active',true)->get(),'pets'=>Pet::where('active',true)->orderBy('name')->get(),'doctors'=>User::where('clinic_id',$this->clinic()->id)->where('active',true)->get()->filter(fn($u)=>$u->hasRole('doctor'))]);
    }
    public function admit(Request $r,CareService $service) {
        $this->allow($r,'doctor');
        $d=$r->validate(['pet_id'=>'required|integer','doctor_id'=>'required|integer','bed_id'=>'required|integer',
            'visit_id'=>'nullable|integer','reason'=>'required|string|max:5000','diagnosis'=>'nullable|string|max:5000']);
        if(!empty($d['visit_id'])) \App\Models\Visit::whereKey($d['visit_id'])->where('pet_id',$d['pet_id'])->firstOrFail();
        $a=$service->admit($d,$r->user()); return redirect('/'.$this->clinic()->slug.'/hospitalizacion/'.$a->id);
    }
    public function show(Request $r,string $clinic,int $id) {
        $this->allow($r,'admin','doctor','assistant','technician'); $a=Admission::findOrFail($id);
        $clinical=$r->user()->hasRole('admin','doctor','technician');
        Audit::record('admission.viewed','admissions',$id);
        return view('hospital.show',['admission'=>$a,'pet'=>Pet::findOrFail($a->pet_id),'bed'=>Bed::findOrFail($a->bed_id),
            'entries'=>$clinical?ClinicalEntry::where('admission_id',$id)->latest()->get():collect(),
            'orders'=>$clinical?MedicalOrder::where('admission_id',$id)->latest()->get():collect(),
            'administrations'=>$clinical?Administration::whereIn('order_id',MedicalOrder::where('admission_id',$id)->select('id'))->latest()->get():collect(),
            'charges'=>Charge::where('admission_id',$id)->get(),'payments'=>AccountPayment::where('admission_id',$id)->get(),
            'products'=>Product::where('active',true)->get(),'lots'=>StockLot::where('quantity','>',0)->get()]);
    }
    public function entry(Request $r,string $clinic,int $id,CareService $service) {
        $this->allow($r,'doctor','technician');
        $d=$r->validate(['kind'=>'required|in:evolution,vitals,handover,care','content'=>'required|string|max:10000',
            'temperature'=>'nullable|numeric|min:0|max:60','pulse'=>'nullable|integer|min:0|max:600',
            'respiratory_rate'=>'nullable|integer|min:0|max:600','publish'=>'nullable|boolean']);
        DB::transaction(function()use($id,$d,$r,$service){
            $service->openAdmission($id);
            $e=ClinicalEntry::create(['admission_id'=>$id,'user_id'=>$r->user()->id,'kind'=>$d['kind'],'content'=>$d['content'],
                'vitals'=>array_filter(collect($d)->only(['temperature','pulse','respiratory_rate'])->all(),fn($v)=>$v!==null),
                'published_at'=>!empty($d['publish']) && $r->user()->hasRole('doctor')?now():null]);
            Audit::record('clinical_entry.created','clinical_entries',$e->id);
        }); return $this->done();
    }
    public function order(Request $r,string $clinic,int $id,CareService $service) {
        $this->allow($r,'doctor');
        $d=$r->validate(['product_id'=>'nullable|integer','instruction'=>'required|string|max:5000','dose'=>'required|string|max:150',
            'route'=>'required|string|max:100','frequency'=>'required|string|max:150','starts_at'=>'required|date','ends_at'=>'nullable|date|after:starts_at']);
        if(!empty($d['product_id'])) Product::findOrFail($d['product_id']);
        foreach(['starts_at','ends_at'] as $key) if(!empty($d[$key])) $d[$key]=\Carbon\CarbonImmutable::parse($d[$key],config('veterisoft.timezone'))->utc();
        DB::transaction(function()use($d,$id,$r,$service){
            $service->openAdmission($id); $o=MedicalOrder::create($d+['admission_id'=>$id,'doctor_id'=>$r->user()->id]);
            Audit::record('order.created','medical_orders',$o->id);
        }); return $this->done('Indicación registrada. El stock se descontará al registrar la administración.');
    }
    public function administer(Request $r,string $clinic,int $id,CareService $service) {
        $this->allow($r,'doctor','technician');
        $d=$r->validate(['order_id'=>'required|integer','lot_id'=>'nullable|integer','quantity'=>'nullable|numeric|min:0.001|max:100000',
            'request_key'=>'required|uuid','notes'=>'nullable|string|max:2000']);
        MedicalOrder::where('admission_id',$id)->findOrFail($d['order_id']);
        $service->administer($d['order_id'],$d['lot_id']??null,(float)($d['quantity']??0),$d['request_key'],$r->user(),$d['notes']??null);
        return $this->done('Administración registrada.');
    }
    public function consume(Request $r,string $clinic,int $id,CareService $service) {
        $this->allow($r,'doctor','technician');
        $d=$r->validate(['lot_id'=>'required|integer','quantity'=>'required|numeric|min:0.001|max:100000','request_key'=>'required|uuid']);
        $service->consume($id,$d['lot_id'],(float)$d['quantity'],$d['request_key'],$r->user()); return $this->done('Consumo y cargo registrados.');
    }
    public function charge(Request $r,string $clinic,int $id,CareService $service) {
        $this->allow($r,'admin','doctor','assistant');
        $d=$r->validate(['description'=>'required|string|max:200','quantity'=>'required|numeric|min:0.001|max:100000',
            'unit_price'=>'required|integer|min:0|max:100000000','request_key'=>'required|uuid']);
        $service->charge($id,$d['description'],(float)$d['quantity'],$d['unit_price'],$d['request_key'],$r->user()); return $this->done();
    }
    public function pay(Request $r,string $clinic,int $id,CareService $service) {
        $this->allow($r,'admin','assistant');
        $d=$r->validate(['amount'=>'required|integer|min:1|max:100000000','method'=>'required|in:efectivo,transferencia,tarjeta',
            'reference'=>'nullable|string|max:150','request_key'=>'required|uuid']);
        $service->pay($id,$d['amount'],$d['method'],$d['reference']??null,$d['request_key'],$r->user()); return $this->done('Abono registrado.');
    }
    public function discharge(Request $r,string $clinic,int $id,CareService $service) {
        $this->allow($r,'doctor');
        $d=$r->validate(['discharge_summary'=>'required|string|max:10000','home_instructions'=>'required|string|max:10000',
            'request_key'=>'required|uuid','confirm'=>'accepted','publish'=>'nullable|boolean']);
        $key=$d['request_key']; unset($d['request_key'],$d['confirm']);
        $d['published_at']=!empty($d['publish'])?now():null; unset($d['publish']);
        $service->discharge($id,$d,$r->user(),$key); return $this->done('Alta médica registrada. La cuenta está cerrada para nuevos cargos y consumos.');
    }
}
