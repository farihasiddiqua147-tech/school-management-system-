<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\School;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class SuperAdminController extends Controller {
 private function requireSuperAdmin(Request $request): void { abort_unless($request->user()?->role==='super_admin',403,'Super-admin access required.'); }
 public function pendingSchools(Request $request): JsonResponse {
  $this->requireSuperAdmin($request);
  return response()->json(['data'=>School::with('subscription.plan')->where('status','pending')->orderBy('created_at')->paginate(25)]);
 }
 public function approveSchool(Request $request, School $school): JsonResponse {
  $this->requireSuperAdmin($request);
  abort_unless($school->status==='pending',409,'Only pending schools can be approved.');
  DB::transaction(function() use($school): void {
   $school->update(['status'=>'active']);
   $school->subscription()->update(['status'=>'trial','starts_at'=>now(),'trial_ends_at'=>now()->addDays(30),'approved_at'=>now()]);
  });
  return response()->json(['message'=>'School approved. Its 30-day trial starts now.','school'=>$school->fresh()->load('subscription.plan')]);
 }
 public function suspendSchool(Request $request, School $school): JsonResponse {
  $this->requireSuperAdmin($request);
  DB::transaction(function() use($school): void {
   $school->update(['status'=>'suspended']);
   $school->subscription()->update(['status'=>'suspended']);
  });
  return response()->json(['message'=>'School suspended. Its records have been retained.']);
 }
}
