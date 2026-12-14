<?php
namespace App\Services;
use App\Jobs\SendClinicMail;
use App\Models\{Pet,Tutor};
use App\Support\ClinicContext;
class Notifications
{
    public static function pet(int $id,string $subject,string $message): void {
        $pet=Pet::findOrFail($id); $tutor=Tutor::findOrFail($pet->tutor_id); $clinic=app(ClinicContext::class)->clinic();
        SendClinicMail::dispatch($tutor->email,$subject.' · '.$clinic->name,$message."\n\n".$clinic->name."\n".url('/'.$clinic->slug))->afterCommit();
    }
}
