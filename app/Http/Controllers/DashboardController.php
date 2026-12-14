<?php
namespace App\Http\Controllers;
use App\Models\{Appointment,Pet,Admission,LabExam,StockLot,Charge,AccountPayment};
use Illuminate\Http\Request;
class DashboardController extends Controller
{
    public function index(Request $r) {
        $this->allow($r,'admin','doctor','assistant','technician','laboratorist');
        $start=\Carbon\CarbonImmutable::now(config('veterisoft.timezone'))->startOfDay()->utc();
        return view('dashboard',['patients'=>Pet::count(),'hospitalized'=>Admission::whereNull('discharged_at')->count(),
            'today'=>Appointment::whereBetween('starts_at',[$start,$start->addDay()->subSecond()])->whereNotIn('status',['cancelled','no_show'])->count(),
            'pending_exams'=>$this->clinic()->plan->laboratory?LabExam::whereNotIn('status',['published','cancelled','rejected'])->count():null,
            'appointments'=>Appointment::whereBetween('starts_at',[$start,$start->addDay()->subSecond()])->orderBy('starts_at')->limit(12)->get(),
            'admissions'=>Admission::whereNull('discharged_at')->latest()->limit(6)->get(),
            'expiring'=>StockLot::where('quantity','>',0)->whereDate('expires_at','<=',today()->addDays(30))->count()]);
    }
}
