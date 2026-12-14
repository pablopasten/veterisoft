<?php
namespace App\Http\Controllers;
use App\Models\{Clinic,Plan,User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Hash,DB};
use Illuminate\Validation\Rule;
class PlatformController extends Controller
{
    private function access(Request $r): void {
        abort_unless($r->session()->get('platform_verified_at',0)>time()-1800,403,'Ingresa nuevamente a la administración general.');
    }
    public function login() { return view('platform.login'); }
    public function authenticate(Request $r) {
        $d=$r->validate(['email'=>'required|email','password'=>'required|string|max:200']);
        abort_unless(config('veterisoft.platform_email') && config('veterisoft.platform_password_hash'),503,'Acceso de administración pendiente de configuración.');
        $valid=Hash::check($d['password'],config('veterisoft.platform_password_hash'));
        if(!hash_equals(strtolower(config('veterisoft.platform_email')),strtolower($d['email'])) || !$valid)
            throw \Illuminate\Validation\ValidationException::withMessages(['email'=>'Credenciales incorrectas.']);
        $r->session()->regenerate(); $r->session()->put('platform_verified_at',time()); return redirect('/admin');
    }
    public function index(Request $r) {
        $this->access($r); return view('platform.index',['clinics'=>Clinic::with('plan')->latest()->get(),'plans'=>Plan::all(),
            'payments'=>DB::table('subscription_payments')->select('clinic_id','amount','status','created_at')->latest()->limit(50)->get()]);
    }
    public function savePlan(Request $r,int $id) {
        $this->access($r); $d=$r->validate(['name'=>'required|string|max:100','monthly_price'=>'required|integer|min:1|max:10000000',
            'doctor'=>'required|integer|min:3|max:1000','assistant'=>'required|integer|min:1|max:1000','technician'=>'required|integer|min:0|max:1000',
            'laboratorist'=>'required|integer|min:0|max:1000','storage_mb'=>'required|integer|min:100|max:1000000','laboratory'=>'required|boolean']);
        DB::transaction(function()use($id,$d){
            $plan=Plan::whereKey($id)->lockForUpdate()->firstOrFail(); $limits=collect($d)->only(['doctor','assistant','technician','laboratorist'])->map(fn($v)=>(int)$v)->all();
            foreach(Clinic::where('plan_id',$id)->get() as $clinic) {
                $users=User::where('clinic_id',$clinic->id)->where('active',true)->get();
                foreach($limits as $role=>$limit) if($users->filter(fn($u)=>$u->hasRole($role))->count()>$limit) abort(422,'La reducción de cupos afecta a una clínica existente.');
                if(DB::table('documents')->where('clinic_id',$clinic->id)->sum('bytes')>$d['storage_mb']*1024*1024) abort(422,'El almacenamiento contratado ya está en uso.');
            }
            $plan->update(['name'=>$d['name'],'monthly_price'=>$d['monthly_price'],'limits'=>$limits,'storage_mb'=>$d['storage_mb'],'laboratory'=>(bool)$d['laboratory']]);
        }); return back()->with('status','Plan actualizado. Los pagos ya creados mantienen su monto original.');
    }
    public function provision(Request $r) {
        $this->access($r);
        $d=$r->validate(['name'=>'required|string|max:120','slug'=>['required','regex:/^[a-z][a-z0-9-]{2,59}$/',Rule::notIn(['admin','flow','up','contratar','privacidad','terminos','assets','storage','api','login','register','health']),'unique:clinics,slug'],
            'email'=>'required|email|max:180','admin_name'=>'required|string|max:120','password'=>'required|string|min:12|max:200','plan_id'=>'required|integer',
            'reason'=>'required|string|min:10|max:300','days'=>'required|integer|min:1|max:365']);
        Plan::where('active',true)->findOrFail($d['plan_id']);
        DB::transaction(function()use($d){
            $clinic=Clinic::create(['plan_id'=>$d['plan_id'],'name'=>$d['name'],'slug'=>$d['slug'],'email'=>strtolower($d['email']),
                'status'=>'active','paid_until'=>now()->addDays($d['days']),'settings'=>['manual_activation_reason'=>$d['reason'],'manually_activated_at'=>now()->toIso8601String()]]);
            $user=new User(['name'=>$d['admin_name'],'email'=>strtolower($d['email']),'password'=>$d['password'],'roles'=>['admin'],'must_change_password'=>true]);
            $user->clinic_id=$clinic->id; $user->save();
            app(\App\Support\ClinicContext::class)->set($clinic);
            \App\Services\Audit::record('clinic.manually_activated','clinics',$clinic->id,['days'=>$d['days'],'reason'=>$d['reason']]);
            \App\Models\Service::create(['name'=>'Consulta general','duration_minutes'=>30,'price'=>0,'public'=>true]);
        }); return back()->with('status','Clínica creada. El administrador deberá cambiar su clave temporal al ingresar.');
    }
    public function logout(Request $r) { $r->session()->forget('platform_verified_at'); $r->session()->regenerate(); return redirect('/admin/ingresar'); }
}
