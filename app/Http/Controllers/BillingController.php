<?php
namespace App\Http\Controllers;
use App\Models\{Clinic,Plan,User,SubscriptionPayment};
use App\Services\FlowService;
use App\Support\ClinicContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    public function register(Request $r) { return view('register',['plans'=>Plan::where('active',true)->get()]); }
    public function create(Request $r,FlowService $flow) {
        abort_unless(config('veterisoft.checkout_enabled'),503,'La contratación todavía no está habilitada.');
        $reserved=['admin','flow','up','contratar','privacidad','terminos','assets','_app','storage','api','login','register','health'];
        $d=$r->validate(['name'=>'required|string|max:120','slug'=>['required','regex:/^[a-z][a-z0-9-]{2,59}$/',Rule::notIn($reserved),'unique:clinics,slug'],
            'email'=>'required|email|max:180','admin_name'=>'required|string|max:120','password'=>'required|string|min:12|max:200|confirmed',
            'plan_id'=>'required|integer','months'=>'required|in:1,12','accept_terms'=>'accepted']);
        $plan=Plan::where('active',true)->findOrFail($d['plan_id']);
        $clinic=DB::transaction(function()use($d,$plan){
            $c=Clinic::create(['plan_id'=>$plan->id,'name'=>$d['name'],'slug'=>$d['slug'],'email'=>strtolower($d['email'])]);
            $user=new User(['name'=>$d['admin_name'],'email'=>strtolower($d['email']),'password'=>$d['password'],'roles'=>['admin'],'must_change_password'=>false]);
            $user->clinic_id=$c->id; $user->save(); return $c;
        });
        app(ClinicContext::class)->set($clinic);
        return redirect()->away($flow->checkout($clinic,$plan,(int)$d['months']));
    }
    public function index(Request $r) {
        $this->allow($r,'admin'); return view('billing',['plans'=>Plan::where('active',true)->get(),'payments'=>SubscriptionPayment::latest()->get()]);
    }
    public function pay(Request $r,FlowService $flow) {
        $this->allow($r,'admin'); $d=$r->validate(['plan_id'=>'required|integer','months'=>'required|in:1,12']);
        return redirect()->away($flow->checkout($this->clinic(),Plan::where('active',true)->findOrFail($d['plan_id']),(int)$d['months']));
    }
    public function confirm(Request $r,FlowService $flow) {
        $r->validate(['token'=>'required|string|max:300']); $flow->confirm($r->string('token')->toString()); return response('OK');
    }
    public function returned(Request $r) {
        // El retorno del navegador nunca activa una cuenta ni acredita un pago.
        return view('payment-return');
    }
}
