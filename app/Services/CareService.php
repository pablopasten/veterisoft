<?php
namespace App\Services;

use App\Models\{Admission,Pet,Bed,Charge,StockLot,StockMovement,AccountPayment,User,MedicalOrder,Administration};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CareService
{
    public function admit(array $data, User $actor): Admission
    {
        return DB::transaction(function() use($data,$actor) {
            $pet=Pet::whereKey($data['pet_id'])->lockForUpdate()->firstOrFail();
            $bed=Bed::whereKey($data['bed_id'])->where('active',true)->lockForUpdate()->firstOrFail();
            $doctor=User::where('clinic_id',$actor->clinic_id)->whereKey($data['doctor_id'])->where('active',true)->firstOrFail();
            $this->require($doctor->hasRole('doctor'),'El responsable debe ser médico.');
            $this->require(!Admission::where('pet_id',$pet->id)->whereNull('discharged_at')->exists(),'El paciente ya está hospitalizado.');
            $this->require(!Admission::where('bed_id',$bed->id)->whereNull('discharged_at')->exists(),'La cama o canil está ocupado.');
            $admission=Admission::create($data+['admitted_at'=>now(),'daily_price'=>$bed->daily_price]);
            Audit::record('admission.created','admissions',$admission->id);
            return $admission;
        });
    }

    public function charge(int $admissionId, string $description, float $quantity, int $price, string $key, User $actor): Charge
    {
        return DB::transaction(function() use($admissionId,$description,$quantity,$price,$key,$actor) {
            $admission=$this->openAdmission($admissionId);
            $existing=Charge::where('request_key',$key)->first();
            if ($existing) { $this->require($existing->admission_id===$admission->id,'Solicitud duplicada incompatible.'); return $existing; }
            return $this->addCharge($admission,$description,$quantity,$price,$key,$actor);
        });
    }

    private function addCharge(Admission $admission,string $description,float $quantity,int $price,string $key,User $actor): Charge
    {
        $this->require($quantity>0 && $quantity<=100000 && $price>=0 && $price<=100000000,'Cantidad o precio fuera de rango.');
        $milli=(int)round($quantity*1000);
        $charge=Charge::create(['admission_id'=>$admission->id,'user_id'=>$actor->id,'description'=>$description,
            'quantity'=>$milli/1000,'unit_price'=>$price,'amount'=>(int)round($milli*$price/1000),'request_key'=>$key]);
        Audit::record('charge.created','charges',$charge->id);
        return $charge;
    }

    public function consume(int $admissionId,int $lotId,float $quantity,string $key,User $actor): StockMovement
    {
        return DB::transaction(function() use($admissionId,$lotId,$quantity,$key,$actor) {
            $admission=$this->openAdmission($admissionId);
            $existing=StockMovement::where('request_key',$key)->first();
            if($existing) {
                $this->require($existing->admission_id===$admissionId && $existing->lot_id===$lotId && abs((float)$existing->quantity+$quantity)<0.0001,'Solicitud duplicada incompatible.');
                return $existing;
            }
            $lot=StockLot::whereKey($lotId)->lockForUpdate()->firstOrFail();
            $this->require($quantity>0 && $quantity<=100000,'Cantidad inválida.');
            $this->require(!$lot->expires_at || $lot->expires_at->toDateString()>=now(config('veterisoft.timezone'))->toDateString(),'El lote está vencido.');
            $this->require((int)round((float)$lot->quantity*1000)>=(int)round($quantity*1000),'Stock insuficiente.');
            $product=\App\Models\Product::whereKey($lot->product_id)->where('active',true)->firstOrFail();
            $charge=$this->addCharge($admission,$product->name,$quantity,$product->sale_price,$key,$actor);
            $lot->quantity=((int)round((float)$lot->quantity*1000)-(int)round($quantity*1000))/1000;
            $lot->save();
            $movement=StockMovement::create(['lot_id'=>$lotId,'user_id'=>$actor->id,'admission_id'=>$admissionId,
                'charge_id'=>$charge->id,'quantity'=>-$quantity,'reason'=>'Consumo hospitalario','request_key'=>$key]);
            Audit::record('stock.consumed','stock_movements',$movement->id);
            return $movement;
        });
    }

    public function administer(int $orderId,?int $lotId,float $quantity,string $key,User $actor,?string $notes=null): Administration
    {
        return DB::transaction(function() use($orderId,$lotId,$quantity,$key,$actor,$notes) {
            $order=MedicalOrder::findOrFail($orderId);
            $this->openAdmission($order->admission_id);
            $existing=Administration::where('request_key',$key)->first();
            if($existing) { $this->require($existing->order_id===$orderId,'Solicitud duplicada incompatible.'); return $existing; }
            $this->require($order->active && $order->starts_at->lte(now()) && (!$order->ends_at || $order->ends_at->gte(now())),'La indicación no está vigente.');
            $movement=null;
            if($order->product_id) {
                $lot=StockLot::findOrFail($lotId);
                $this->require($lot->product_id===$order->product_id,'El lote no corresponde al medicamento indicado.');
                $movement=$this->consume($order->admission_id,$lot->id,$quantity,$key,$actor);
            } else $this->require(!$lotId,'La indicación no tiene un producto asociado.');
            $record=Administration::create(['order_id'=>$orderId,'user_id'=>$actor->id,'movement_id'=>$movement?->id,
                'administered_at'=>now(),'notes'=>$notes,'request_key'=>$key]);
            Audit::record('medication.administered','administrations',$record->id);
            return $record;
        });
    }

    public function discharge(int $admissionId,array $data,User $actor,string $key): Admission
    {
        return DB::transaction(function() use($admissionId,$data,$actor,$key) {
            $admission=$this->openAdmission($admissionId);
            $bed=Bed::whereKey($admission->bed_id)->lockForUpdate()->firstOrFail();
            // Fracciones de 24 horas se cobran como un día; regla visible antes de confirmar.
            $days=max(1,(int)ceil($admission->admitted_at->diffInSeconds(CarbonImmutable::now())/86400));
            if($admission->daily_price>0) $this->addCharge($admission,'Estadía hospitalaria (días)',$days,$admission->daily_price,$key,$actor);
            $admission->fill($data); $admission->discharged_at=now(); $admission->save();
            MedicalOrder::where('admission_id',$admissionId)->update(['active'=>false]);
            Audit::record('admission.discharged','admissions',$admissionId,['days'=>$days]);
            return $admission;
        });
    }

    public function pay(int $admissionId,int $amount,string $method,?string $reference,string $key,User $actor): AccountPayment
    {
        return DB::transaction(function() use($admissionId,$amount,$method,$reference,$key,$actor) {
            $admission=Admission::whereKey($admissionId)->lockForUpdate()->firstOrFail();
            if($existing=AccountPayment::where('request_key',$key)->first()) {
                $this->require($existing->admission_id===$admissionId && $existing->amount===$amount,'Solicitud duplicada incompatible.'); return $existing;
            }
            $this->require($amount>0,'El abono debe ser positivo.');
            // Se permiten anticipos durante la estadía; el saldo puede quedar a favor del tutor.
            $payment=AccountPayment::create(['admission_id'=>$admission->id,'user_id'=>$actor->id,
                'amount'=>$amount,'method'=>$method,'reference'=>$reference,'request_key'=>$key]);
            Audit::record('account.payment','account_payments',$payment->id);
            return $payment;
        });
    }

    public function openAdmission(int $id): Admission
    {
        $admission=Admission::whereKey($id)->lockForUpdate()->firstOrFail();
        $this->require(!$admission->discharged_at,'El alta médica cerró la cuenta: no se permiten nuevos consumos ni cargos.');
        return $admission;
    }
    private function require(bool $condition,string $message): void
    {
        if(!$condition) throw ValidationException::withMessages(['operation'=>$message]);
    }
}
