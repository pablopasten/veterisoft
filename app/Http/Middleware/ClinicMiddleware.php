<?php
namespace App\Http\Middleware;
use App\Models\Clinic;
use App\Support\ClinicContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ClinicMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->route('clinic');
        $clinic = Clinic::where('slug', $slug)->firstOrFail();
        app(ClinicContext::class)->set($clinic);
        $request->attributes->set('clinic', $clinic);
        view()->share('clinic', $clinic);
        try { return $next($request); } finally { app(ClinicContext::class)->clear(); }
    }
}
