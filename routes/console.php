<?php
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
Artisan::command('veterisoft:status', function(){ $this->info('Veterisoft · PHP '.PHP_VERSION); });
Schedule::command('queue:work --stop-when-empty --max-time=45 --tries=3')->everyMinute()->withoutOverlapping();
Artisan::command('veterisoft:reminders',function(){
    if(!config('veterisoft.mail_ready')) { $this->info('Correo pendiente de configuración.'); return; }
    \App\Models\Clinic::where('status','active')->chunkById(50,function($clinics){
        foreach($clinics as $clinic) {
            app(\App\Support\ClinicContext::class)->set($clinic);
            \Illuminate\Support\Facades\DB::transaction(function()use($clinic){
                \App\Models\Clinic::whereKey($clinic->id)->lockForUpdate()->first();
                if($clinic->accessState()!=='suspended') {
                    foreach(\App\Models\Appointment::where('status','confirmed')->whereBetween('starts_at',[now()->addHours(23),now()->addHours(25)])->get() as $a) {
                        if(\App\Models\AuditLog::where('action','appointment.reminder_sent')->where('entity_id',$a->id)->exists()) continue;
                        \App\Services\Notifications::pet($a->pet_id,'Recordatorio de atención','Tienes una cita el '.$a->starts_at->setTimezone('America/Santiago')->format('d/m/Y H:i').'.');
                        \App\Services\Audit::record('appointment.reminder_sent','appointments',$a->id);
                    }
                }
                if($clinic->paid_until && $clinic->paid_until->lte(now()->addDays(3))) {
                    $phase=$clinic->accessState();$event='subscription.notice_'.$phase.'_'.$clinic->paid_until->format('YmdHi');
                    if(!\App\Models\AuditLog::where('action',$event)->exists()) {
                        foreach(\App\Models\User::where('clinic_id',$clinic->id)->where('active',true)->get()->filter(fn($u)=>$u->hasRole('admin')) as $admin) {
                            \App\Jobs\SendClinicMail::dispatch($admin->email,'Suscripción Veterisoft · '.$clinic->name,
                                'Tu suscripción vence el '.$clinic->paid_until->setTimezone('America/Santiago')->format('d/m/Y H:i').'. Tienes 72 horas de gracia. Revisa el estado y regulariza en '.url('/'.$clinic->slug.'/suscripcion'))->afterCommit();
                        }
                        \App\Services\Audit::record($event,'clinics',$clinic->id);
                    }
                }
            });
            app(\App\Support\ClinicContext::class)->clear();
        }
    });
    $this->info('Recordatorios revisados.');
});
Schedule::command('veterisoft:reminders')->hourly()->withoutOverlapping();
