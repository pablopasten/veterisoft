<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http,Cache,Hash,Storage};
use Illuminate\Http\UploadedFile;
use App\Models\{Clinic,Plan,User,Tutor,Pet,Service,Bed,Product,StockLot,Document,LabExam,SubscriptionPayment,Visit};
use App\Support\{ClinicContext,Rut};
use App\Services\{CareService,FlowService};

class WebFlowsTest extends TestCase
{
    use RefreshDatabase;
    private Clinic $clinic;
    private User $doctor;
    private Pet $pet;
    protected function setUp(): void {
        parent::setUp(); $this->seed();
        $this->clinic=Clinic::create(['plan_id'=>Plan::where('slug','integral')->first()->id,'name'=>'Clínica de prueba','slug'=>'prueba','email'=>'admin@example.test','status'=>'active','paid_until'=>now()->addMonth()]);
        app(ClinicContext::class)->set($this->clinic);
        $this->doctor=new User(['name'=>'Doctora Prueba','email'=>'vet@example.test','password'=>'TestPassword123!','roles'=>['admin','doctor'],'must_change_password'=>false]);
        $this->doctor->clinic_id=$this->clinic->id; $this->doctor->save();
        $t=Tutor::create(['rut'=>'12345678-5','rut_hash'=>Rut::fingerprint('12345678-5',$this->clinic->id),'name'=>'Tutora','email'=>'tutor@example.test']);
        $this->pet=Pet::create(['tutor_id'=>$t->id,'name'=>'Paciente','species'=>'Gato']);
        Service::create(['name'=>'Consulta','price'=>10000,'duration_minutes'=>30]);
        Bed::create(['name'=>'Canil','daily_price'=>10000]);
    }
    private function context(): void { app(ClinicContext::class)->set($this->clinic->fresh()); }
    public function test_public_pages_render(): void {
        foreach(['/','/contratar','/privacidad','/terminos','/prueba','/prueba/equipo','/prueba/verificar'] as $path) $this->get($path)->assertOk();
    }
    public function test_team_pages_render_with_real_records(): void {
        $this->actingAs($this->doctor); $this->context();
        $a=app(CareService::class)->admit(['pet_id'=>$this->pet->id,'doctor_id'=>$this->doctor->id,'bed_id'=>Bed::first()->id,'reason'=>'Evaluación'],$this->doctor);
        foreach(['/prueba/panel','/prueba/pacientes','/prueba/pacientes/'.$this->pet->id,'/prueba/agenda','/prueba/hospitalizacion','/prueba/hospitalizacion/'.$a->id,'/prueba/inventario','/prueba/usuarios','/prueba/configuracion','/prueba/suscripcion','/prueba/laboratorio','/prueba/clave'] as $path) $this->get($path)->assertOk();
    }
    public function test_staff_cannot_use_account_in_another_clinic(): void {
        $c=Clinic::create(['plan_id'=>$this->clinic->plan_id,'name'=>'Otra','slug'=>'otra','email'=>'other@example.test','status'=>'active','paid_until'=>now()->addMonth()]);
        $this->actingAs($this->doctor)->get('/otra/panel')->assertForbidden();
    }
    public function test_suspension_blocks_clinical_pages_but_preserves_admin_payment(): void {
        $this->clinic->update(['paid_until'=>now()->subHours(73)]); $this->actingAs($this->doctor);
        $this->get('/prueba/pacientes')->assertStatus(423); $this->get('/prueba/suscripcion')->assertOk();
        $this->get('/prueba')->assertStatus(423); $this->context(); $this->assertSame(1,Pet::count());
    }
    public function test_assistant_cannot_create_medical_record(): void {
        $this->doctor->update(['roles'=>['assistant']]); $this->actingAs($this->doctor);
        $this->post('/prueba/pacientes/'.$this->pet->id.'/atenciones',['reason'=>'No autorizado'])->assertForbidden();
    }
    public function test_temporary_password_must_change_before_clinical_access(): void {
        $this->doctor->update(['must_change_password'=>true]); $this->actingAs($this->doctor);
        $this->get('/prueba/panel')->assertRedirect('/prueba/clave');
    }
    public function test_staff_login_and_bad_password(): void {
        $this->post('/prueba/equipo',['email'=>'vet@example.test','password'=>'WrongPassword123!'])->assertSessionHasErrors('email');
        $this->post('/prueba/equipo',['email'=>'vet@example.test','password'=>'TestPassword123!'])->assertRedirect('/prueba/panel');
        $this->assertAuthenticatedAs($this->doctor);
    }
    public function test_platform_login_uses_its_own_credentials(): void {
        config(['veterisoft.platform_email'=>'operator@example.test','veterisoft.platform_password_hash'=>Hash::make('OperatorPassword123!')]);
        $this->post('/admin/ingresar',['email'=>'operator@example.test','password'=>'OperatorPassword123!'])->assertRedirect('/admin');
        $this->get('/admin')->assertOk(); $this->assertGuest();
    }
    public function test_laboratory_module_is_unavailable_in_base_plan(): void {
        $this->clinic->update(['plan_id'=>Plan::where('slug','clinica')->first()->id]);
        $this->actingAs($this->doctor)->get('/prueba/laboratorio')->assertForbidden();
    }
    public function test_tutor_cannot_see_unpublished_internal_notes_or_another_tutors_pet(): void {
        $this->context(); Visit::create(['pet_id'=>$this->pet->id,'doctor_id'=>$this->doctor->id,'attended_at'=>now(),'reason'=>'Consulta','internal_notes'=>'PRIVATE SECRET','public_summary'=>'Resumen visible','published_at'=>now()]);
        $this->withSession(['tutor_auth'=>['clinic_id'=>$this->clinic->id,'tutor_id'=>$this->pet->tutor_id,'expires_at'=>time()+1000]])
            ->get('/prueba/mis-mascotas/'.$this->pet->id)->assertOk()->assertSee('Resumen visible')->assertDontSee('PRIVATE SECRET');
        $this->context(); $other=Tutor::create(['rut_hash'=>str_repeat('b',64),'rut'=>'11111111-1','name'=>'Otra','email'=>'other@example.test']);
        $pet=Pet::create(['tutor_id'=>$other->id,'name'=>'Ajena','species'=>'Perro']);
        $this->get('/prueba/mis-mascotas/'.$pet->id)->assertNotFound();
    }
    public function test_document_download_requires_authorization_even_if_url_is_known(): void {
        $this->context(); $doc=Document::create(['pet_id'=>$this->pet->id,'user_id'=>$this->doctor->id,'kind'=>'prescription','title'=>'Receta','content'=>'Información']);
        $this->get('/prueba/archivos/'.$doc->id)->assertForbidden();
    }
    public function test_verified_payment_is_idempotent_and_browser_return_does_not_activate(): void {
        config(['veterisoft.flow_key'=>'test-key','veterisoft.flow_secret'=>'test-secret']);
        $this->context(); $this->clinic->update(['status'=>'pending','paid_until'=>null]);
        $p=SubscriptionPayment::create(['plan_id'=>$this->clinic->plan_id,'reference'=>'6430ad97-5a19-4715-9dd7-46dcfe272863','token'=>'test-token','amount'=>10000,'months'=>1]);
        $this->post('/flow/retorno',['token'=>'test-token'])->assertOk(); $this->assertSame('pending',$this->clinic->fresh()->status);
        Http::fake(['*'=>Http::response(['status'=>2,'currency'=>'CLP','amount'=>10000,'commerceOrder'=>$p->reference])]);
        $this->post('/flow/confirmacion',['token'=>'test-token'])->assertOk(); $until=$this->clinic->fresh()->paid_until;
        $this->post('/flow/confirmacion',['token'=>'test-token'])->assertOk(); $this->assertTrue($until->eq($this->clinic->fresh()->paid_until));
    }
    public function test_wrong_payment_amount_never_activates_clinic(): void {
        config(['veterisoft.flow_key'=>'test-key','veterisoft.flow_secret'=>'test-secret']); $this->context();
        $this->clinic->update(['status'=>'pending','paid_until'=>null]);
        $p=SubscriptionPayment::create(['plan_id'=>$this->clinic->plan_id,'reference'=>'6430ad97-5a19-4715-9dd7-46dcfe272864','token'=>'wrong-token','amount'=>10000,'months'=>1]);
        Http::fake(['*'=>Http::response(['status'=>2,'currency'=>'CLP','amount'=>1,'commerceOrder'=>$p->reference])]);
        $this->post('/flow/confirmacion',['token'=>'wrong-token'])->assertStatus(422); $this->assertSame('pending',$this->clinic->fresh()->status);
    }
    public function test_invalid_file_type_is_rejected(): void {
        $this->actingAs($this->doctor)->post('/prueba/documentos',['pet_id'=>$this->pet->id,'kind'=>'attachment','title'=>'Archivo',
            'file'=>UploadedFile::fake()->create('program.php',1,'text/x-php')])->assertSessionHasErrors('file');
    }
    public function test_addendum_preserves_original_and_publication_boundary(): void {
        $this->actingAs($this->doctor); $this->context();
        $v=Visit::create(['pet_id'=>$this->pet->id,'doctor_id'=>$this->doctor->id,'attended_at'=>now(),'reason'=>'Original','diagnosis'=>'Original diagnosis','closed_at'=>now()]);
        $this->post('/prueba/atenciones/'.$v->id.'/anotaciones',['reason'=>'Corrección documentada','content'=>'Información adicional'])->assertRedirect();
        $this->context(); $this->assertSame('Original diagnosis',$v->fresh()->diagnosis);
        $this->assertSame(1,\App\Models\VisitAddendum::count()); $this->assertNull(\App\Models\VisitAddendum::first()->published_at);
    }
}
