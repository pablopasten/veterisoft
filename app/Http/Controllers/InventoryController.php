<?php
namespace App\Http\Controllers;
use App\Models\{Product,StockLot,StockMovement};
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    public function index(Request $r) {
        $this->allow($r,'admin','doctor','assistant','technician');
        return view('inventory',['products'=>Product::orderBy('name')->get(),'lots'=>StockLot::orderBy('expires_at')->get(),
            'movements'=>StockMovement::latest()->limit(50)->get()]);
    }
    public function product(Request $r,string $clinic,?int $id=null) {
        $this->allow($r,'admin','assistant');
        $d=$r->validate(['name'=>'required|string|max:180','unit'=>'required|string|max:40','sale_price'=>'required|integer|min:0|max:100000000',
            'minimum_stock'=>'required|numeric|min:0|max:100000','active'=>'required|boolean']);
        $p=$id?Product::findOrFail($id):new Product; $p->fill($d)->save(); Audit::record('product.saved','products',$p->id); return $this->done();
    }
    public function receive(Request $r) {
        $this->allow($r,'admin','assistant');
        $d=$r->validate(['product_id'=>'required|integer','lot'=>'required|string|max:100','expires_at'=>'nullable|date|after_or_equal:today',
            'quantity'=>'required|numeric|min:0.001|max:100000','unit_cost'=>'required|integer|min:0|max:100000000','request_key'=>'required|uuid']);
        DB::transaction(function()use($d,$r){
            Product::whereKey($d['product_id'])->lockForUpdate()->firstOrFail();
            if(StockMovement::where('request_key',$d['request_key'])->exists()) return;
            $lot=StockLot::firstOrCreate(['product_id'=>$d['product_id'],'lot'=>$d['lot']],['expires_at'=>$d['expires_at']??null,'quantity'=>0,'unit_cost'=>$d['unit_cost']]);
            $lot->quantity=((int)round((float)$lot->quantity*1000)+(int)round($d['quantity']*1000))/1000; $lot->save();
            $m=StockMovement::create(['lot_id'=>$lot->id,'user_id'=>$r->user()->id,'quantity'=>$d['quantity'],'reason'=>'Ingreso de compra','request_key'=>$d['request_key']]);
            Audit::record('stock.received','stock_movements',$m->id);
        }); return $this->done('Ingreso registrado en unidades base del producto.');
    }
    public function adjust(Request $r) {
        $this->allow($r,'admin');
        $d=$r->validate(['lot_id'=>'required|integer','quantity'=>'required|numeric|between:-100000,100000|not_in:0',
            'reason'=>'required|string|min:5|max:200','request_key'=>'required|uuid']);
        DB::transaction(function()use($d,$r){
            $lot=StockLot::whereKey($d['lot_id'])->lockForUpdate()->firstOrFail();
            if(StockMovement::where('request_key',$d['request_key'])->exists()) return;
            $new=(int)round((float)$lot->quantity*1000)+(int)round($d['quantity']*1000);
            if($new<0) throw \Illuminate\Validation\ValidationException::withMessages(['quantity'=>'El ajuste dejaría stock negativo.']);
            $lot->quantity=$new/1000; $lot->save();
            $m=StockMovement::create(['lot_id'=>$lot->id,'user_id'=>$r->user()->id,'quantity'=>$d['quantity'],'reason'=>$d['reason'],'request_key'=>$d['request_key']]);
            Audit::record('stock.adjusted','stock_movements',$m->id);
        }); return $this->done();
    }
}
