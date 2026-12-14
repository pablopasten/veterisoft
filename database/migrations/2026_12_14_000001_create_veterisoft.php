<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private function tenant(Blueprint $t): void {
        $t->id(); $t->foreignId('clinic_id')->constrained()->restrictOnDelete();
        $t->unique(['clinic_id','id']); $t->timestamps();
    }
    private function link(Blueprint $t, string $column, string $table, bool $nullable = false): void {
        $c = $t->unsignedBigInteger($column); if ($nullable) $c->nullable();
        $t->foreign(['clinic_id',$column])->references(['clinic_id','id'])->on($table)->restrictOnDelete();
    }
    public function up(): void {
        Schema::create('plans', function(Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('slug')->unique(); $t->unsignedInteger('monthly_price');
            $t->json('limits'); $t->unsignedBigInteger('storage_mb')->default(1024);
            $t->boolean('laboratory')->default(false); $t->boolean('active')->default(true); $t->timestamps();
        });
        Schema::create('clinics', function(Blueprint $t) {
            $t->id(); $t->foreignId('plan_id')->constrained()->restrictOnDelete(); $t->string('name');
            $t->string('slug')->unique(); $t->string('email'); $t->string('phone')->nullable();
            $t->string('address')->nullable(); $t->string('logo_path')->nullable();
            $t->string('status')->default('pending'); $t->timestamp('paid_until')->nullable();
            $t->json('settings')->nullable(); $t->timestamps();
        });
        Schema::create('users', function(Blueprint $t) {
            $this->tenant($t); $t->string('name'); $t->string('email'); $t->string('password');
            $t->json('roles'); $t->json('specialties')->nullable(); $t->json('schedule')->nullable();
            $t->boolean('active')->default(true); $t->boolean('must_change_password')->default(true);
            $t->rememberToken(); $t->unique(['clinic_id','email']);
        });
        Schema::create('tutors', function(Blueprint $t) {
            $this->tenant($t); $t->char('rut_hash',64); $t->text('rut'); $t->text('name');
            $t->text('email'); $t->text('phone')->nullable(); $t->text('address')->nullable();
            $t->timestamp('privacy_acknowledged_at')->nullable(); $t->unique(['clinic_id','rut_hash']);
        });
        Schema::create('pets', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'tutor_id','tutors'); $t->string('name');
            $t->string('species'); $t->string('breed')->nullable(); $t->string('sex')->nullable();
            $t->date('birth_date')->nullable(); $t->string('microchip')->nullable(); $t->string('photo_path')->nullable();
            $t->text('antecedents')->nullable(); $t->text('allergies')->nullable(); $t->boolean('active')->default(true);
        });
        Schema::create('services', function(Blueprint $t) {
            $this->tenant($t); $t->string('name'); $t->unsignedInteger('duration_minutes')->default(30);
            $t->unsignedInteger('price')->default(0); $t->boolean('public')->default(true);
        });
        Schema::create('schedule_blocks', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'doctor_id','users');
            $t->dateTime('starts_at'); $t->dateTime('ends_at'); $t->string('reason');
        });
        Schema::create('appointments', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'pet_id','pets'); $this->link($t,'doctor_id','users');
            $this->link($t,'service_id','services'); $t->dateTime('starts_at'); $t->dateTime('ends_at');
            $t->string('status')->default('confirmed'); $t->text('reason')->nullable();
            $t->index(['clinic_id','doctor_id','starts_at']);
        });
        Schema::create('visits', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'pet_id','pets'); $this->link($t,'doctor_id','users');
            $this->link($t,'appointment_id','appointments',true);
            $t->dateTime('attended_at'); $t->decimal('weight',8,3)->nullable(); $t->text('reason');
            $t->text('examination')->nullable(); $t->text('diagnosis')->nullable(); $t->text('treatment')->nullable();
            $t->text('internal_notes')->nullable(); $t->text('public_summary')->nullable();
            $t->timestamp('published_at')->nullable(); $t->timestamp('closed_at')->nullable();
        });
        Schema::create('beds', function(Blueprint $t) {
            $this->tenant($t); $t->string('name'); $t->unsignedInteger('daily_price')->default(0);
            $t->boolean('active')->default(true); $t->unique(['clinic_id','name']);
        });
        Schema::create('visit_addenda', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'visit_id','visits'); $this->link($t,'doctor_id','users');
            $t->text('reason'); $t->text('content'); $t->timestamp('published_at')->nullable();
        });
        Schema::create('admissions', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'pet_id','pets'); $this->link($t,'doctor_id','users');
            $this->link($t,'bed_id','beds'); $this->link($t,'visit_id','visits',true);
            $t->dateTime('admitted_at'); $t->dateTime('discharged_at')->nullable();
            $t->unsignedInteger('daily_price')->default(0);
            $t->text('reason'); $t->text('diagnosis')->nullable(); $t->text('discharge_summary')->nullable();
            $t->text('home_instructions')->nullable(); $t->timestamp('published_at')->nullable();
            $t->index(['clinic_id','discharged_at']);
        });
        Schema::create('clinical_entries', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'admission_id','admissions'); $this->link($t,'user_id','users');
            $t->string('kind'); $t->text('content'); $t->json('vitals')->nullable();
            $t->timestamp('published_at')->nullable();
        });
        Schema::create('products', function(Blueprint $t) {
            $this->tenant($t); $t->string('name'); $t->string('unit'); $t->unsignedInteger('sale_price')->default(0);
            $t->decimal('minimum_stock',12,3)->default(0); $t->boolean('active')->default(true);
        });
        Schema::create('stock_lots', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'product_id','products'); $t->string('lot');
            $t->date('expires_at')->nullable(); $t->decimal('quantity',12,3)->default(0);
            $t->unsignedInteger('unit_cost')->default(0); $t->unique(['clinic_id','product_id','lot']);
        });
        Schema::create('medical_orders', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'admission_id','admissions'); $this->link($t,'doctor_id','users');
            $this->link($t,'product_id','products',true); $t->text('instruction');
            $t->string('dose'); $t->string('route'); $t->string('frequency');
            $t->dateTime('starts_at'); $t->dateTime('ends_at')->nullable(); $t->boolean('active')->default(true);
        });
        Schema::create('charges', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'admission_id','admissions'); $this->link($t,'user_id','users');
            $t->string('description'); $t->decimal('quantity',12,3); $t->unsignedInteger('unit_price');
            $t->bigInteger('amount'); $t->uuid('request_key')->unique();
        });
        Schema::create('stock_movements', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'lot_id','stock_lots'); $this->link($t,'user_id','users');
            $this->link($t,'admission_id','admissions',true); $this->link($t,'charge_id','charges',true);
            $t->decimal('quantity',12,3); $t->string('reason'); $t->uuid('request_key')->unique();
        });
        Schema::create('administrations', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'order_id','medical_orders'); $this->link($t,'user_id','users');
            $this->link($t,'movement_id','stock_movements',true); $t->dateTime('administered_at');
            $t->text('notes')->nullable(); $t->uuid('request_key')->unique();
        });
        Schema::create('account_payments', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'admission_id','admissions'); $this->link($t,'user_id','users');
            $t->unsignedInteger('amount'); $t->string('method'); $t->string('reference')->nullable();
            $t->uuid('request_key')->unique();
        });
        Schema::create('lab_exams', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'pet_id','pets'); $this->link($t,'doctor_id','users');
            $this->link($t,'visit_id','visits',true); $this->link($t,'admission_id','admissions',true);
            $t->string('name'); $t->string('status')->default('requested'); $t->text('notes')->nullable();
            $t->text('rejection_reason')->nullable(); $t->timestamp('published_at')->nullable();
        });
        Schema::create('documents', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'pet_id','pets'); $this->link($t,'user_id','users');
            $this->link($t,'visit_id','visits',true); $this->link($t,'admission_id','admissions',true);
            $this->link($t,'exam_id','lab_exams',true); $t->string('kind'); $t->string('title');
            $t->text('content')->nullable(); $t->string('path')->nullable(); $t->string('mime')->nullable();
            $t->unsignedBigInteger('bytes')->default(0); $t->unsignedInteger('version')->default(1);
            $t->timestamp('published_at')->nullable();
        });
        Schema::create('vaccinations', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'pet_id','pets'); $this->link($t,'doctor_id','users');
            $t->string('name'); $t->string('lot')->nullable(); $t->date('given_at'); $t->date('next_due')->nullable();
        });
        Schema::create('audit_logs', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'user_id','users',true); $t->string('action');
            $t->string('entity'); $t->unsignedBigInteger('entity_id')->nullable(); $t->json('metadata')->nullable();
        });
        Schema::create('privacy_requests', function(Blueprint $t) {
            $this->tenant($t); $this->link($t,'tutor_id','tutors'); $t->string('kind');
            $t->text('message')->nullable(); $t->string('status')->default('pending');
        });
        Schema::create('subscription_payments', function(Blueprint $t) {
            $this->tenant($t); $t->foreignId('plan_id')->constrained()->restrictOnDelete();
            $t->uuid('reference')->unique(); $t->string('token')->nullable()->unique();
            $t->unsignedInteger('amount'); $t->unsignedTinyInteger('months')->default(1);
            $t->string('status')->default('pending'); $t->timestamp('confirmed_at')->nullable();
        });
        Schema::create('jobs', function(Blueprint $t) {
            $t->id(); $t->string('queue')->index(); $t->longText('payload'); $t->unsignedTinyInteger('attempts');
            $t->unsignedInteger('reserved_at')->nullable(); $t->unsignedInteger('available_at'); $t->unsignedInteger('created_at');
        });
        Schema::create('failed_jobs', function(Blueprint $t) {
            $t->id(); $t->string('uuid')->unique(); $t->text('connection'); $t->text('queue');
            $t->longText('payload'); $t->longText('exception'); $t->timestamp('failed_at')->useCurrent();
        });
    }
    public function down(): void {
        foreach (array_reverse(['plans','clinics','users','tutors','pets','services','schedule_blocks','appointments',
            'visits','beds','visit_addenda','admissions','clinical_entries','products','stock_lots','medical_orders','charges',
            'stock_movements','administrations','account_payments','lab_exams','documents','vaccinations',
            'audit_logs','privacy_requests','subscription_payments','jobs','failed_jobs']) as $table) Schema::dropIfExists($table);
    }
};
