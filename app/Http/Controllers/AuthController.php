<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,Hash};
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function form() { return view('auth.login'); }
    public function login(Request $r)
    {
        $d=$r->validate(['email'=>'required|email','password'=>'required|string|max:200']);
        $user=User::where('clinic_id',$this->clinic()->id)->where('email',strtolower($d['email']))->where('active',true)->first();
        $hash=$user?->password ?? '$2y$12$T1RhhhrpP2tDnUzM7bmYdeqD75HtKNfYY/ysj1YoJY5xCWt1gG9pO';
        if(!Hash::check($d['password'],$hash) || !$user) throw ValidationException::withMessages(['email'=>'Credenciales incorrectas.']);
        Auth::login($user); $r->session()->regenerate(); Audit::record('auth.login','users',$user->id);
        return redirect('/'.$this->clinic()->slug.'/panel');
    }
    public function password() { return view('auth.password'); }
    public function changePassword(Request $r)
    {
        $d=$r->validate(['current_password'=>'required|string','password'=>['required','confirmed',Password::min(12)->mixedCase()->numbers()]]);
        if(!Hash::check($d['current_password'],$r->user()->password)) throw ValidationException::withMessages(['current_password'=>'La clave actual no coincide.']);
        $r->user()->forceFill(['password'=>$d['password'],'must_change_password'=>false,'remember_token'=>null])->save();
        $r->session()->regenerate(); Audit::record('auth.password_changed','users',$r->user()->id);
        return redirect('/'.$this->clinic()->slug.'/panel')->with('status','Contraseña actualizada.');
    }
    public function logout(Request $r)
    {
        Auth::logout(); $r->session()->invalidate(); $r->session()->regenerateToken();
        return redirect('/'.$this->clinic()->slug.'/equipo');
    }
}
