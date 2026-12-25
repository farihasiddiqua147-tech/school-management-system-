<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LibraryDueDateTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_date_cannot_precede_the_explicit_issue_date(): void
    {
        $plan = Plan::create([
            'name' => 'Basic', 'code' => 'basic', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 300,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Library Due Date School', 'slug' => 'library-due-date-school',
            'email' => 'library-due-date-school@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'Library Admin',
            'email' => 'library-due-date-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        $studentId = DB::table('students')->insertGetId([
            'school_id' => $school->id, 'admission_number' => 'LD-1',
            'name' => 'Library Student', 'class_name' => 'Class 1', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $book = $this->actingAs($admin, 'sanctum')->postJson('/api/library/books', [
            'title' => 'Due Date Book', 'copies_total' => 2,
        ])->assertCreated()->json('book');

        $this->postJson('/api/library/loans', [
            'book_id' => $book['id'], 'student_id' => $studentId,
            'issued_on' => now('Asia/Dhaka')->toDateString(),
            'due_on' => now('Asia/Dhaka')->addDays(7)->toDateString(),
        ])->assertCreated();

        $this->postJson('/api/library/loans', [
            'book_id' => $book['id'], 'student_id' => $studentId,
            'issued_on' => now('Asia/Dhaka')->toDateString(),
            'due_on' => '2000-01-01',
        ])->assertUnprocessable()
          ->assertJsonFragment(['message' => 'The due date cannot be before the issue date.']);

        $this->assertSame(1, (int) DB::table('library_books')->where('id', $book['id'])->value('copies_available'));
    }
}
