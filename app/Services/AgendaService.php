<?php
namespace App\Services;

use App\Models\{Appointment,ScheduleBlock,Service,User,Pet};
use App\Support\ClinicContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AgendaService
{
    public function slots(User $doctor,Service $service,string $date): array
    {
        if(!$doctor->active || !$doctor->hasRole('doctor') || $doctor->clinic_id!==app(ClinicContext::class)->id()) return [];
        $zone=config('veterisoft.timezone'); $day=CarbonImmutable::parse($date,$zone)->startOfDay();
        $slots=[];
        // Incluye el turno del día anterior que cruza medianoche.
        foreach([$day->subDay(),$day] as $origin) {
            foreach(($doctor->schedule ?? []) as $shift) {
                if((int)$shift['day']!==$origin->dayOfWeekIso) continue;
                $start=CarbonImmutable::parse($origin->toDateString().' '.$shift['start'],$zone);
                $end=CarbonImmutable::parse($origin->toDateString().' '.$shift['end'],$zone);
                if($end->lte($start)) $end=$end->addDay();
                for($at=$start;$at->addMinutes($service->duration_minutes)->lte($end);$at=$at->addMinutes($service->duration_minutes)) {
                    if(!$at->isSameDay($day) || $at->lte(now()) || $at->gt(now()->addDays(90))) continue;
                    $from=$at->utc(); $to=$from->addMinutes($service->duration_minutes);
                    if(!$this->conflict($doctor->id,$from,$to)) $slots[$from->toIso8601String()]=['value'=>$from->toIso8601String(),'label'=>$at->format('H:i')];
                }
            }
        }
        ksort($slots); return array_values($slots);
    }
    public function book(int $petId,int $doctorId,int $serviceId,string $start,?string $reason=null): Appointment
    {
        return DB::transaction(function() use($petId,$doctorId,$serviceId,$start,$reason) {
            $doctor=User::where('clinic_id',app(ClinicContext::class)->id())->whereKey($doctorId)->lockForUpdate()->firstOrFail();
            Pet::whereKey($petId)->where('active',true)->firstOrFail(); $service=Service::findOrFail($serviceId);
            $at=CarbonImmutable::parse($start)->utc(); $date=$at->setTimezone(config('veterisoft.timezone'))->toDateString();
            $allowed=collect($this->slots($doctor,$service,$date))->contains(fn($slot)=>CarbonImmutable::parse($slot['value'])->eq($at));
            if(!$allowed) throw ValidationException::withMessages(['starts_at'=>'El horario ya no está disponible o está fuera de la jornada.']);
            $appointment=Appointment::create(['pet_id'=>$petId,'doctor_id'=>$doctorId,'service_id'=>$serviceId,
                'starts_at'=>$at,'ends_at'=>$at->addMinutes($service->duration_minutes),'reason'=>$reason,
                'status'=>(app(ClinicContext::class)->clinic()->settings['approve_bookings'] ?? false)?'pending':'confirmed']);
            Audit::record('appointment.booked','appointments',$appointment->id);
            Notifications::pet($petId,'Reserva de hora','Tu reserva quedó registrada para '.$at->setTimezone(config('veterisoft.timezone'))->format('d/m/Y H:i').'. Estado: '.$appointment->status.'.');
            return $appointment;
        });
    }
    private function conflict(int $doctorId,CarbonImmutable $from,CarbonImmutable $to): bool
    {
        return Appointment::where('doctor_id',$doctorId)->whereNotIn('status',['cancelled','no_show'])
            ->where('starts_at','<',$to)->where('ends_at','>',$from)->exists()
            || ScheduleBlock::where('doctor_id',$doctorId)->where('starts_at','<',$to)->where('ends_at','>',$from)->exists();
    }
}
