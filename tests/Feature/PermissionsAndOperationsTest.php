<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{Plan,Clinic,User,Tutor,Pet,Product,StockLot,Bed,MedicalOrder,LabExam,Document};
use App\Support\{ClinicContext,Rut};
use App\Services\{CareService,StaffService};
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\{Hash,Storage};
use Illuminate\Http\UploadedFile;

class PermissionsAndOperationsTest extends TestCase
{
    use RefreshDatabase;
    private Clinic $clinic;
    private User $doctor;
    private Pet $pet;
    protected function setUp(): void {
        parent::setUp();$this->seed();
        $this->clinic=Clinic::create(['plan_id'=>Plan::where('slug','clinica')->first()->id,'slug'=>'prueba','name'=>'Prueba','email'=>'admin@example.test','status'=>'active','paid_until'=>now()->addMonth()]);
        app(ClinicContext::class)->set($this->clinic);
        $this->doctor=new User(['name'=>'Médico','email'=>'doctor@example.test','password'=>'Password1234!','roles'=>['admin','doctor'],'must_change_password'=>false]);
        $this->doctor->clinic_id=$this->clinic->id;$this->doctor->save();
        $t=Tutor::create(['rut'=>'12345678-5','rut_hash'=>Rut::fingerprint('12345678-5',$this->clinic->id),'name'=>'Tutor','email'=>'tutor@example.test']);
        $this->pet=Pet::create(['tutor_id'=>$t->id,'name'=>'Paciente','species'=>'Perro']);
    }
    private function context(): void { app(ClinicContext::class)->set($this->clinic->fresh()); }
    private function admission() {
        $bed=Bed::create(['name'=>'Canil','daily_price'=>10000]);
        return app(CareService::class)->admit(['pet_id'=>$this->pet->id,'doctor_id'=>$this->doctor->id,'bed_id'=>$bed->id,'reason'=>'Observación'],$this->doctor);
    }
    public function test_doctor_quota_is_separate_from_assistant_quota(): void {
        $s=app(StaffService::class);
        for($i=1;$i<=2;$i++) $s->save(['name'=>'Doctor '.$i,'email'=>'doctor'.$i.'@example.test','password'=>'Password1234!','roles'=>['doctor'],'active'=>true]);
        $assistant=$s->save(['name'=>'Asistente','email'=>'asistente@example.test','password'=>'Password1234!','roles'=>['assistant'],'active'=>true]);
        $this->assertTrue($assistant->hasRole('assistant'));
        $this->expectException(ValidationException::class);
        $s->save(['name'=>'Cuarto','email'=>'fourth@example.test','password'=>'Password1234!','roles'=>['doctor'],'active'=>true]);
    }
    public function test_last_administrator_cannot_be_deactivated(): void {
        $this->expectException(ValidationException::class);
        app(StaffService::class)->save(['name'=>'Médico','email'=>$this->doctor->email,'roles'=>['doctor'],'active'=>false],$this->doctor->id);
    }
    public function test_medical_order_does_not_consume_stock_until_administration(): void {
        $this->actingAs($this->doctor);$a=$this->admission();
        $p=Product::create(['name'=>'Medicamento','unit'=>'ml','sale_price'=>100]);$lot=StockLot::create(['product_id'=>$p->id,'lot'=>'L1','quantity'=>20]);
        $o=MedicalOrder::create(['admission_id'=>$a->id,'doctor_id'=>$this->doctor->id,'product_id'=>$p->id,'instruction'=>'Administrar según indicación','dose'=>'2 ml','route'=>'Oral','frequency'=>'cada 8 horas','starts_at'=>now()->subMinute()]);
        $this->assertSame('20.000',$lot->fresh()->quantity);
        app(CareService::class)->administer($o->id,$lot->id,2,(string)\Illuminate\Support\Str::uuid(),$this->doctor);
        $this->assertSame('18.000',$lot->fresh()->quantity);
    }
    public function test_stay_uses_price_at_admission_even_if_bed_price_changes(): void {
        $this->actingAs($this->doctor);$a=$this->admission();Bed::whereKey($a->bed_id)->update(['daily_price'=>99999]);
        app(CareService::class)->discharge($a->id,[],$this->doctor,(string)\Illuminate\Support\Str::uuid());
        $this->assertEquals(10000,\App\Models\Charge::sum('amount'));
    }
    public function test_platform_requires_separate_login_and_does_not_inherit_clinic_admin(): void {
        $this->actingAs($this->doctor)->get('/admin')->assertForbidden();
        $this->withSession(['platform_verified_at'=>time()])->get('/admin')->assertOk();
    }
    public function test_clinic_cannot_assign_laboratorist_without_lab_plan(): void {
        $this->expectException(ValidationException::class);
        app(StaffService::class)->save(['name'=>'Lab','email'=>'lab@example.test','password'=>'Password1234!','roles'=>['laboratorist'],'active'=>true]);
    }
    public function test_lab_result_can_be_uploaded_after_discharge_but_only_doctor_can_publish(): void {
        Storage::fake('local');$this->clinic->update(['plan_id'=>Plan::where('slug','integral')->first()->id]);$this->context();
        $this->actingAs($this->doctor);$a=$this->admission();
        $e=LabExam::create(['pet_id'=>$this->pet->id,'doctor_id'=>$this->doctor->id,'admission_id'=>$a->id,'name'=>'Hemograma','status'=>'processing']);
        app(CareService::class)->discharge($a->id,[],$this->doctor,(string)\Illuminate\Support\Str::uuid());
        $this->doctor->update(['roles'=>['laboratorist']]);
        $this->post('/prueba/laboratorio/'.$e->id.'/resultado',['title'=>'Hemograma','file'=>UploadedFile::fake()->image('result.png')])->assertRedirect();
        $this->post('/prueba/laboratorio/'.$e->id.'/publicar')->assertForbidden();
        $this->doctor->update(['roles'=>['doctor']]);
        $this->post('/prueba/laboratorio/'.$e->id.'/publicar')->assertRedirect();
        $this->context();$this->assertNotNull(Document::where('exam_id',$e->id)->first()->published_at);
    }
}
