<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{Clinic,Plan,User,Tutor,Pet,Bed,Admission,Product,StockLot,Charge,StockMovement,AccountPayment,Service,Appointment};
use App\Support\{ClinicContext,Rut};
use App\Services\{CareService,AgendaService};
use Illuminate\Validation\ValidationException;

class ClinicalRulesTest extends TestCase
{
    use RefreshDatabase;
    private Clinic $clinic;
    private User $doctor;
    private Pet $pet;
    protected function setUp(): void
    {
        parent::setUp(); $this->seed();
        $this->clinic=Clinic::create(['plan_id'=>Plan::first()->id,'slug'=>'prueba','name'=>'Clínica Prueba','email'=>'admin@example.test','status'=>'active','paid_until'=>now()->addMonth()]);
        app(ClinicContext::class)->set($this->clinic);
        $this->doctor=new User(['name'=>'Doctora','email'=>'vet@example.test','password'=>'a-secure-test-password','roles'=>['admin','doctor'],'must_change_password'=>false]);
        $this->doctor->clinic_id=$this->clinic->id; $this->doctor->save(); $this->actingAs($this->doctor);
        $tutor=Tutor::create(['rut'=>'12.345.678-5','rut_hash'=>Rut::fingerprint('12345678-5',$this->clinic->id),'name'=>'Tutor','email'=>'tutor@example.test']);
        $this->pet=Pet::create(['tutor_id'=>$tutor->id,'name'=>'Luna','species'=>'Perro']);
    }
    private function admission(): Admission
    {
        $bed=Bed::create(['name'=>'Canil 1','daily_price'=>10000]);
        return app(CareService::class)->admit(['pet_id'=>$this->pet->id,'bed_id'=>$bed->id,'doctor_id'=>$this->doctor->id,'reason'=>'Observación'],$this->doctor);
    }
    private function lot(): StockLot
    {
        $p=Product::create(['name'=>'Insumo','unit'=>'unidad','sale_price'=>1500]);
        return StockLot::create(['product_id'=>$p->id,'lot'=>'L1','quantity'=>10,'expires_at'=>today()->addYear()]);
    }
    public function test_tenant_scope_never_returns_another_clinics_pets(): void
    {
        $other=Clinic::create(['plan_id'=>Plan::first()->id,'slug'=>'otra','name'=>'Otra','email'=>'other@example.test']);
        app(ClinicContext::class)->set($other); $this->assertSame(0,Pet::count()); $this->assertNull(Pet::find($this->pet->id));
    }
    public function test_missing_tenant_context_fails_closed(): void
    {
        app(ClinicContext::class)->clear(); $this->expectException(\LogicException::class); Pet::count();
    }
    public function test_database_rejects_cross_clinic_tutor_relationship(): void
    {
        $other=Clinic::create(['plan_id'=>Plan::first()->id,'slug'=>'otra','name'=>'Otra','email'=>'other@example.test']);
        app(ClinicContext::class)->set($other); $this->expectException(\Illuminate\Database\QueryException::class);
        Pet::create(['tutor_id'=>$this->pet->tutor_id,'name'=>'Invalid','species'=>'Gato']);
    }
    public function test_consumption_updates_stock_and_charge_once(): void
    {
        $a=$this->admission(); $lot=$this->lot(); $key=(string)\Illuminate\Support\Str::uuid();
        $s=app(CareService::class); $s->consume($a->id,$lot->id,2,$key,$this->doctor); $s->consume($a->id,$lot->id,2,$key,$this->doctor);
        $this->assertSame('8.000',$lot->fresh()->quantity); $this->assertSame(1,StockMovement::count()); $this->assertEquals(3000,Charge::sum('amount'));
    }
    public function test_stock_shortage_rolls_back_account_and_stock(): void
    {
        $a=$this->admission(); $lot=$this->lot();
        try { app(CareService::class)->consume($a->id,$lot->id,11,(string)\Illuminate\Support\Str::uuid(),$this->doctor); $this->fail(); }
        catch(ValidationException) { $this->assertSame('10.000',$lot->fresh()->quantity); $this->assertSame(0,Charge::count()); }
    }
    public function test_discharge_stops_consumption_without_changing_inventory(): void
    {
        $a=$this->admission(); $lot=$this->lot(); $s=app(CareService::class);
        $s->discharge($a->id,['discharge_summary'=>'Estable'],$this->doctor,(string)\Illuminate\Support\Str::uuid());
        try { $s->consume($a->id,$lot->id,1,(string)\Illuminate\Support\Str::uuid(),$this->doctor); $this->fail(); }
        catch(ValidationException) { $this->assertSame('10.000',$lot->fresh()->quantity); $this->assertSame(0,StockMovement::count()); }
    }
    public function test_post_discharge_payments_are_allowed_and_do_not_reopen_account(): void
    {
        $a=$this->admission(); $s=app(CareService::class); $s->discharge($a->id,[],$this->doctor,(string)\Illuminate\Support\Str::uuid());
        $s->pay($a->id,5000,'transferencia',null,(string)\Illuminate\Support\Str::uuid(),$this->doctor);
        $this->assertEquals(5000,AccountPayment::sum('amount')); $this->assertNotNull($a->fresh()->discharged_at);
    }
    public function test_grace_period_expires_at_exactly_72_hours(): void
    {
        $this->travelTo(now()->startOfSecond()); $this->clinic->paid_until=now()->subHours(72)->addSecond();
        $this->assertSame('grace',$this->clinic->accessState()); $this->travel(1)->seconds();
        $this->assertSame('suspended',$this->clinic->accessState());
    }
    public function test_doctors_can_have_same_email_in_different_clinics(): void
    {
        $other=Clinic::create(['plan_id'=>Plan::first()->id,'slug'=>'otra','name'=>'Otra','email'=>'other@example.test']);
        $u=new User(['name'=>'Otro','email'=>$this->doctor->email,'password'=>'another-test-password','roles'=>['doctor']]);
        $u->clinic_id=$other->id; $u->save(); $this->assertNotEquals($this->doctor->id,$u->id);
    }
    public function test_overnight_shift_and_overlap_booking(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14 10:00','America/Santiago'));
        $this->doctor->schedule=[['day'=>1,'start'=>'20:00','end'=>'08:00']]; $this->doctor->save();
        $service=Service::create(['name'=>'Consulta','duration_minutes'=>30,'price'=>10000]); $s=app(AgendaService::class);
        $slots=$s->slots($this->doctor,$service,'2026-12-15'); $this->assertCount(16,$slots);
        $at=$slots[0]['value']; $s->book($this->pet->id,$this->doctor->id,$service->id,$at);
        $this->expectException(ValidationException::class); $s->book($this->pet->id,$this->doctor->id,$service->id,$at);
    }
    public function test_tutor_personal_data_is_encrypted_at_rest(): void
    {
        $raw=\Illuminate\Support\Facades\DB::table('tutors')->first();
        $this->assertNotSame('Tutor',$raw->name); $this->assertSame('Tutor',Tutor::first()->name);
    }
}
