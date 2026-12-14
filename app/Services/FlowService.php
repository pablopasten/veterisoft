<?php
namespace App\Services;
use App\Models\{Clinic,Plan,SubscriptionPayment};
use App\Support\ClinicContext;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Validation\ValidationException;

class FlowService
{
    public function signature(array $params): string {
        ksort($params,SORT_STRING); $text=''; foreach($params as $key=>$value) $text.=$key.$value;
        return hash_hmac('sha256',$text,config('veterisoft.flow_secret'));
    }
    public function request(string $method,string $path,array $params): array {
        abort_unless(config('veterisoft.flow_key') && config('veterisoft.flow_secret'),503,'Los pagos todavía no están habilitados.');
        $params=['apiKey'=>config('veterisoft.flow_key')]+$params; $params['s']=$this->signature($params);
        $url=rtrim(config('veterisoft.flow_url'),'/').'/'.$path;
        abort_unless(in_array(parse_url($url,PHP_URL_HOST),['sandbox.flow.cl','www.flow.cl']),500);
        $client=Http::acceptJson()->timeout(20)->connectTimeout(8);
        try {
            $response=$method==='GET'?$client->retry(2,300)->get($url,$params):$client->asForm()->post($url,$params);
            $response->throw(); return $response->json();
        } catch(\Throwable $error) {
            \Illuminate\Support\Facades\Log::warning('Flow no disponible',['operation'=>$path,'category'=>get_class($error)]);
            abort(503,'No fue posible verificar el pago con Flow. Reintenta más tarde.');
        }
    }
    public function checkout(Clinic $clinic,Plan $plan,int $months): string {
        abort_unless(config('veterisoft.checkout_enabled'),503,'La contratación todavía no está habilitada.');
        $this->capacity($clinic,$plan);
        $amount=(int)round($plan->monthly_price*($months===12?10:1)*1.19);
        $payment=SubscriptionPayment::create(['plan_id'=>$plan->id,'reference'=>(string)\Illuminate\Support\Str::uuid(),
            'amount'=>$amount,'months'=>$months]);
        $data=$this->request('POST','payment/create',['commerceOrder'=>$payment->reference,'subject'=>'Veterisoft · '.$plan->name,
            'currency'=>'CLP','amount'=>$amount,'email'=>$clinic->email,'urlConfirmation'=>url('/flow/confirmacion'),'urlReturn'=>url('/flow/retorno')]);
        $payment->update(['token'=>$data['token']]);
        $url=$data['url']; abort_unless(in_array(parse_url($url,PHP_URL_HOST),['sandbox.flow.cl','www.flow.cl']),502);
        return $url.'?token='.urlencode($data['token']);
    }
    public function confirm(string $token): bool {
        $result=$this->request('GET','payment/getStatus',['token'=>$token]);
        if((int)($result['status']??0)!==2) return false;
        $raw=DB::table('subscription_payments')->where('token',$token)->where('reference',$result['commerceOrder']??'')->first();
        abort_unless($raw && ($result['currency']??'')==='CLP' && (float)$result['amount']===(float)$raw->amount,422,'El pago no coincide con la orden.');
        return DB::transaction(function()use($raw){
            // Orden de bloqueos uniforme: clínica antes de pago.
            $clinic=Clinic::whereKey($raw->clinic_id)->lockForUpdate()->firstOrFail();
            $payment=DB::table('subscription_payments')->where('id',$raw->id)->lockForUpdate()->first();
            if($payment->status==='paid') return true;
            $plan=Plan::findOrFail($payment->plan_id); $this->capacity($clinic,$plan);
            $base=$clinic->paid_until && $clinic->paid_until->gt(now())?$clinic->paid_until:now()->toImmutable();
            $clinic->update(['plan_id'=>$plan->id,'status'=>'active','paid_until'=>$base->addMonthsNoOverflow($payment->months)]);
            DB::table('subscription_payments')->where('id',$payment->id)->update(['status'=>'paid','confirmed_at'=>now(),'updated_at'=>now()]);
            app(ClinicContext::class)->set($clinic);
            Audit::record('subscription.paid','subscription_payments',$payment->id);
            return true;
        });
    }
    private function capacity(Clinic $clinic,Plan $plan): void {
        $users=\App\Models\User::where('clinic_id',$clinic->id)->where('active',true)->get();
        foreach($plan->limits as $role=>$limit) if($users->filter(fn($u)=>$u->hasRole($role))->count()>$limit)
            throw ValidationException::withMessages(['plan'=>'Reduce los usuarios activos antes de elegir ese plan.']);
        $bytes=DB::table('documents')->where('clinic_id',$clinic->id)->sum('bytes');
        if($bytes>$plan->storage_mb*1024*1024) throw ValidationException::withMessages(['plan'=>'El almacenamiento utilizado supera ese plan.']);
    }
}
