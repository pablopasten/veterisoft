<?php
// Render the actual application views with in-memory, fictional data only.
// Never connect to a live database or reuse a user's authenticated session.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Clinic,Plan,User};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;

$destination = __DIR__.'/../public/assets/previews';
if (!is_dir($destination)) mkdir($destination, 0755, true);
CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-14 12:00:00', 'America/Santiago'));
$plan = new Plan(['name'=>'Clínica Integral','laboratory'=>true]);
$clinic = new Clinic(['name'=>'Clínica de Ejemplo','slug'=>'clinica-ejemplo','status'=>'active',
    'paid_until'=>now()->addDays(30),'settings'=>[]]);
$clinic->id = 1; $clinic->setRelation('plan',$plan);
$user = new User(['name'=>'Camila Ejemplo','roles'=>['admin','doctor'],'must_change_password'=>false]);
$user->id = 1; $user->clinic_id = 1;
$object = fn(array $attributes)=>(object)$attributes;
$time = fn(string $hour)=>CarbonImmutable::parse('2026-12-14 '.$hour, 'America/Santiago');
$appointments = collect([
    $object(['id'=>1,'pet_id'=>1,'starts_at'=>$time('09:00'),'pet'=>$object(['name'=>'Milo']), 'service'=>$object(['name'=>'Consulta general']),'doctor'=>$object(['name'=>'Dra. Camila Ejemplo']),'status'=>'attended']),
    $object(['id'=>2,'pet_id'=>2,'starts_at'=>$time('10:00'),'pet'=>$object(['name'=>'Nina']), 'service'=>$object(['name'=>'Control veterinario']),'doctor'=>$object(['name'=>'Dr. Diego Ejemplo']),'status'=>'confirmed']),
    $object(['id'=>3,'pet_id'=>3,'starts_at'=>$time('11:30'),'pet'=>$object(['name'=>'Simón']), 'service'=>$object(['name'=>'Vacunación']),'doctor'=>$object(['name'=>'Dra. Camila Ejemplo']),'status'=>'confirmed']),
    $object(['id'=>4,'pet_id'=>4,'starts_at'=>$time('12:00'),'pet'=>$object(['name'=>'Coco']), 'service'=>$object(['name'=>'Consulta general']),'doctor'=>$object(['name'=>'Dr. Diego Ejemplo']),'status'=>'pending']),
]);
$admissions=collect([
    $object(['id'=>1,'pet'=>$object(['name'=>'Milo','species'=>'Canino']),'bed'=>$object(['name'=>'Canil 01']),'doctor'=>$object(['name'=>'Dra. Camila Ejemplo']),'admitted_at'=>$time('08:30'),'discharged_at'=>null]),
    $object(['id'=>2,'pet'=>$object(['name'=>'Olivia','species'=>'Felino']),'bed'=>$object(['name'=>'Felinos 02']),'doctor'=>$object(['name'=>'Dr. Diego Ejemplo']),'admitted_at'=>$time('07:45'),'discharged_at'=>null]),
    $object(['id'=>3,'pet'=>$object(['name'=>'Bruno','species'=>'Canino']),'bed'=>$object(['name'=>'Canil 03']),'doctor'=>$object(['name'=>'Dra. Camila Ejemplo']),'admitted_at'=>$time('06:15'),'discharged_at'=>null]),
]);
$render = function(string $name, string $view, array $data, bool $staff)use($app,$clinic,$user,$destination){
    $request=Request::create('http://127.0.0.1:8791/clinica-ejemplo/'.($staff?($name==='hospital'?'hospitalizacion':'panel'):'mis-mascotas'));
    $request->setLaravelSession($app['session']->driver());
    $app->instance('request',$request);
    $app['url']->forceRootUrl('http://127.0.0.1:8791');
    if($staff) $app['auth']->guard()->setUser($user); else $app['auth']->guard()->forgetUser();
    $app['view']->share('errors',new ViewErrorBag());
    $html=view($view,array_merge(['clinic'=>$clinic],$data))->render();
    $html=str_replace('http://127.0.0.1:8791/clinica-ejemplo','https://veterisoft.cl/clinica-ejemplo',$html);
    file_put_contents($destination.'/'.$name.'.html',$html);
};
$render('dashboard','dashboard',['today'=>8,'patients'=>128,'hospitalized'=>3,'pending_exams'=>4,
    'expiring'=>2,'appointments'=>$appointments,'admissions'=>$admissions],true);
$render('hospital','hospital.index',['admissions'=>$admissions,'pets'=>collect(), 'doctors'=>collect([$user]),'beds'=>collect()],true);
$render('portal','portal.pets',['tutor'=>$object(['name'=>'Andrea Ejemplo']), 'pets'=>collect([
    $object(['id'=>1,'name'=>'Milo','species'=>'Canino','breed'=>'Mestizo']),
    $object(['id'=>2,'name'=>'Nina','species'=>'Felino','breed'=>'Doméstico']),
])],false);
$previewPlans=collect([
    ['slug'=>'clinica','name'=>'Clínica','monthly_price'=>19990,'limits'=>['doctor'=>3,'assistant'=>1,'technician'=>1,'laboratorist'=>0],'storage_mb'=>2048,'laboratory'=>false],
    ['slug'=>'plus','name'=>'Clínica Plus','monthly_price'=>34990,'limits'=>['doctor'=>6,'assistant'=>2,'technician'=>3,'laboratorist'=>0],'storage_mb'=>5120,'laboratory'=>false],
    ['slug'=>'integral','name'=>'Clínica Integral','monthly_price'=>59990,'limits'=>['doctor'=>12,'assistant'=>4,'technician'=>6,'laboratorist'=>2],'storage_mb'=>10240,'laboratory'=>true],
])->map(function($attributes,$index){$plan=new Plan($attributes);$plan->id=$index+1;return $plan;});
$render('home','landing',['plans'=>$previewPlans],false);
echo "Vistas reales renderizadas con datos ficticios, sin escribir registros.\n";
