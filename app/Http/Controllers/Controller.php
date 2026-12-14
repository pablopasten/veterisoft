<?php
namespace App\Http\Controllers;
use App\Support\ClinicContext;
use Illuminate\Http\Request;
abstract class Controller
{
    protected function clinic() { return app(ClinicContext::class)->clinic(); }
    protected function allow(Request $request,string ...$roles): void { abort_unless($request->user()?->hasRole(...$roles),403); }
    protected function done(string $message='Cambios guardados.') { return back()->with('status',$message); }
}
