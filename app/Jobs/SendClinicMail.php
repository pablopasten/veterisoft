<?php
namespace App\Jobs;
use Illuminate\Contracts\Queue\{ShouldQueue,ShouldBeEncrypted};
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
class SendClinicMail implements ShouldQueue,ShouldBeEncrypted
{
    use Queueable;
    public int $tries=3;
    public function __construct(public string $email,public string $subject,public string $body) {}
    public function handle(): void { Mail::raw($this->body,fn($m)=>$m->to($this->email)->subject($this->subject)); }
}
