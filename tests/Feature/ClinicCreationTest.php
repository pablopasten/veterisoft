<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Models\{Clinic,Plan,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

class ClinicCreationTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(); app()->setLocale('es'); }
    private function data(array $overrides=[]): array {
        return array_replace(['name'=>'Clínica de Pruebas','slug'=>'Clínica de Pruebas','email'=>'admin@example.test',
            'admin_name'=>'Administrador de prueba','password'=>'TestPassword123!','plan_id'=>Plan::first()->id,
            'reason'=>'Pruebas de funcionamiento','days'=>7],$overrides);
    }
    private function provision(array $data) {
        return $this->withSession(['platform_verified_at'=>time()])->post('/admin/clinicas',$data);
    }
    public function test_provision_accepts_spaces_accents_and_uppercase_in_portal_address(): void {
        $this->provision($this->data())->assertRedirect()->assertSessionHasNoErrors();
        $clinic=Clinic::where('slug','clinica-de-pruebas')->firstOrFail();
        $user=User::where('clinic_id',$clinic->id)->firstOrFail();
        $this->assertTrue(Hash::check('TestPassword123!',$user->password));
        $this->assertTrue($user->must_change_password);
        $this->assertDatabaseHas('services',['clinic_id'=>$clinic->id,'name'=>'Consulta general']);
    }
    public function test_empty_address_is_generated_from_clinic_name(): void {
        $this->provision($this->data(['slug'=>'']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('clinics',['slug'=>'clinica-de-pruebas']);
    }
    public function test_full_veterisoft_url_is_accepted(): void {
        $this->provision($this->data(['slug'=>'https://veterisoft.cl/Clinica%20de%20Pruebas/']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('clinics',['slug'=>'clinica-de-pruebas']);
    }
    public function test_reserved_and_external_addresses_are_rejected_with_clear_messages(): void {
        $this->provision($this->data(['slug'=>'ADMIN']))->assertSessionHasErrors(['slug'=>'Esa dirección está reservada. Elige otra para la clínica.']);
        $this->provision($this->data(['slug'=>'https://otro.example/clinica']))->assertSessionHasErrors('slug');
        $this->assertSame(0,Clinic::count());
    }
    public function test_duplicate_normalized_address_preserves_existing_clinic(): void {
        $this->provision($this->data())->assertSessionHasNoErrors();
        $this->provision($this->data(['slug'=>'CLÍNICA DE PRUEBAS']))->assertSessionHasErrors(['slug'=>'Esa dirección del portal ya está en uso. Elige otra.']);
        $this->assertSame(1,Clinic::count()); $this->assertSame(1,User::count());
    }
    public function test_other_validation_messages_are_in_spanish(): void {
        $this->provision($this->data(['password'=>'short']))->assertSessionHasErrors(['password'=>'El campo contraseña debe tener al menos 12 caracteres.']);
    }
    public function test_automatic_address_handles_punctuation_in_clinic_name(): void {
        $this->provision($this->data(['name'=>'Clínica San José 24/7','slug'=>'']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('clinics',['slug'=>'clinica-san-jose-24-7']);
    }
    public function test_registration_uses_the_same_address_rules(): void {
        config(['veterisoft.checkout_enabled'=>true]);
        $flow=\Mockery::mock(\App\Services\FlowService::class);
        $flow->shouldReceive('checkout')->once()->andReturn('https://sandbox.flow.cl/checkout');
        $this->app->instance(\App\Services\FlowService::class,$flow);
        $this->post('/contratar',$this->data(['password_confirmation'=>'TestPassword123!','months'=>1,'accept_terms'=>1]))
            ->assertRedirect('https://sandbox.flow.cl/checkout')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('clinics',['slug'=>'clinica-de-pruebas','status'=>'pending']);
    }

    public function test_provision_accepts_string_values_from_a_real_html_form(): void {
        $data=$this->data(['days'=>'7','plan_id'=>(string)Plan::first()->id]);
        $this->withoutExceptionHandling();
        $this->withSession(['platform_verified_at'=>time()])
            ->post('/admin/clinicas',$data,['Content-Type'=>'application/x-www-form-urlencoded'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('clinics',['slug'=>'clinica-de-pruebas','status'=>'active']);
    }
}
