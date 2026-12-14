<?php
namespace App\Http\Middleware;
use App\Support\ClinicContext;
use Closure;
use Illuminate\Http\Request;

class StaffMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $clinic = app(ClinicContext::class)->clinic();
        $user = $request->user();
        if (!$user) return redirect('/'.$clinic->slug.'/equipo');
        abort_unless($user->active && $user->clinic_id === $clinic->id, 403);
        $billing = $request->routeIs('billing.*', 'password.*', 'staff.logout');
        if (!$billing && $clinic->accessState() === 'suspended') {
            return response()->view('suspended', ['canPay'=>$user->hasRole('admin')], 423);
        }
        if ($user->must_change_password && !$request->routeIs('password.*','staff.logout')) {
            return redirect('/'.$clinic->slug.'/clave');
        }
        return $next($request);
    }
}
