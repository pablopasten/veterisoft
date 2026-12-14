<?php
namespace App\Http\Controllers;
use App\Models\{Appointment,Pet,Admission,LabExam,StockLot,Charge,AccountPayment};
use Illuminate\Http\Request;
class DashboardController extends Controller
{
    public function index(Request $r) {
        $this->allow($r,'admin','doctor','assistant','technician','laboratorist');
        $day=\Carbon\CarbonImmutable::now(config('veterisoft.timezone'))->startOfDay();
        $start=$day->utc();$end=$day->addDay()->utc();
        return view('dashboard',['patients'=>Pet::count(),'hospitalized'=>Admission::whereNull('discharged_at')->count(),
            'today'=>Appointment::where('starts_at','>=',$start)->where('starts_at','<',$end)->whereNotIn('status',['cancelled','no_show'])->count(),
            'pending_exams'=>$this->clinic()->plan->laboratory?LabExam::whereNotIn('status',['published','cancelled','rejected'])->count():null,
            'appointments'=>Appointment::where('starts_at','>=',$start)->where('starts_at','<',$end)->orderBy('starts_at')->limit(12)->get(),
            'admissions'=>Admission::whereNull('discharged_at')->latest()->limit(6)->get(),
            'expiring'=>StockLot::where('quantity','>',0)->whereDate('expires_at','<=',today()->addDays(30))->count()]);
    }
}
