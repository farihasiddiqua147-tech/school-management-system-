<?php
namespace Database\Seeders;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Seeder;
class DatabaseSeeder extends Seeder {
 public function run(): void {
  foreach ([
   ['name'=>'Basic','code'=>'basic','monthly_price'=>499,'currency'=>'BDT','student_limit'=>300,'features'=>['students','attendance','classes','notices']],
   ['name'=>'Standard','code'=>'standard','monthly_price'=>999,'currency'=>'BDT','student_limit'=>1000,'features'=>['students','attendance','classes','exams','results','fees','notices','library']],
   ['name'=>'Premium','code'=>'premium','monthly_price'=>1999,'currency'=>'BDT','student_limit'=>null,'features'=>['all_modules','reports','accounts','branding','priority_support']],
  ] as $plan) Plan::updateOrCreate(['code'=>$plan['code']],[...$plan,'is_active'=>true]);
  if (env('SUPER_ADMIN_EMAIL') && env('SUPER_ADMIN_PASSWORD')) {
   User::updateOrCreate(['email'=>env('SUPER_ADMIN_EMAIL')],['school_id'=>null,'name'=>env('SUPER_ADMIN_NAME','Platform Super Admin'),'password'=>env('SUPER_ADMIN_PASSWORD'),'role'=>'super_admin','is_active'=>true]);
  }
 }
}
