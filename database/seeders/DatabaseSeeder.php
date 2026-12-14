<?php
namespace Database\Seeders;
use App\Models\Plan;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([['clinica','Clínica',19990,3,1,1,0,2048],
            ['plus','Clínica Plus',34990,6,2,3,0,5120],
            ['integral','Clínica Integral',59990,12,4,6,2,10240]] as [$slug,$name,$price,$d,$a,$t,$l,$mb]) {
            Plan::firstOrCreate(['slug'=>$slug], ['name'=>$name,'monthly_price'=>$price,
                'limits'=>['doctor'=>$d,'assistant'=>$a,'technician'=>$t,'laboratorist'=>$l],
                'laboratory'=>$l>0,'storage_mb'=>$mb,'active'=>true]);
        }
    }
}
