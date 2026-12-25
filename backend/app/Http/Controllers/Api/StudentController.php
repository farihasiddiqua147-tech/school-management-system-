<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class StudentController extends Controller {
 public function index(Request $request): JsonResponse { abort_unless($request->user()->school_id,403,'A school account is required.'); return response()->json(Student::where('school_id',$request->user()->school_id)->orderBy('name')->paginate(25)); }
 public function store(Request $request): JsonResponse {
  $user=$request->user(); abort_unless($user->school_id&&in_array($user->role,['school_admin','teacher'],true),403);
  $data=$request->validate(['admission_number'=>['required','string','max:60',Rule::unique('students','admission_number')->where('school_id',$user->school_id)],'name'=>['required','string','max:160'],'class_name'=>['required','string','max:80'],'section'=>['nullable','string','max:60'],'roll_number'=>['nullable','string','max:40'],'date_of_birth'=>['nullable','date','before:today'],'guardian_name'=>['nullable','string','max:160'],'guardian_phone'=>['nullable','string','max:40']]);
  return response()->json(['data'=>Student::create([...$data,'school_id'=>$user->school_id,'status'=>'active'])],201);
 }
}
