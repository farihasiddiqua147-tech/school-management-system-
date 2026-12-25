<?php
namespace Database\Seeders;
use App\Models\Plan; use Illuminate\Database\Seeder;
class DatabaseSeeder extends Seeder { public function run(): void { foreach ([['name'=>'Basic','code'=>'basic','monthly_price'=>499,'currency'=>'BDT','student_limit'=>300,'features'=>['students','attendance','classes','notices']],['name'=>'Standard','code'=>'standard','monthly_price'=>999,'currency'=>'BDT','student_limit'=>1000,'features'=>['students','attendance','classes','exams','results','fees','notices']],['name'=>'Premium','code'=>'premium','monthly_price'=>1999,'currency'=>'BDT','student_limit'=>null,'features'=>['all_modules','reports','accounts','branding','priority_support']]] as $plan) Plan::updateOrCreate(['code'=>$plan['code']],[...$plan,'is_active'=>true]); } }
