<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolRecord;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchool(string $slug): array
    {
        $plan = Plan::firstOrCreate(['code' => 'basic'], [
            'name' => 'Basic', 'monthly_price' => 499, 'currency' => 'BDT',
            'student_limit' => 300, 'features' => ['students', 'notices'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'School '.$slug, 'slug' => $slug, 'email' => $slug.'@example.test',
            'country_code' => 'BD', 'currency' => 'BDT', 'locale' => 'en',
            'timezone' => 'Asia/Dhaka', 'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $user = User::create([
            'school_id' => $school->id, 'name' => 'Admin '.$slug, 'email' => $slug.'-admin@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'school_admin', 'is_active' => true,
        ]);
        return [$school, $user];
    }

    public function test_dashboard_only_returns_metrics_authorized_for_the_user_role(): void
    {
        [$school, $admin] = $this->makeSchool('role-metrics');
        $school->subscription->plan->update(['features' => ['all_modules']]);

        $teacher = User::create([
            'school_id' => $school->id, 'name' => 'Teacher', 'email' => 'teacher-role-metrics@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'teacher', 'is_active' => true,
        ]);
        $this->actingAs($teacher, 'sanctum')->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonMissingPath('counts.unpaid_fees')
            ->assertJsonMissingPath('counts.staff');

        $accountant = User::create([
            'school_id' => $school->id, 'name' => 'Accountant', 'email' => 'accountant-role-metrics@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'accountant', 'is_active' => true,
        ]);
        $this->actingAs($accountant, 'sanctum')->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('counts.unpaid_fees', 0)
            ->assertJsonMissingPath('counts.attendance_today')
            ->assertJsonMissingPath('counts.staff');
    }

    public function test_student_list_is_scoped_to_authenticated_school(): void
    {
        [$schoolA, $adminA] = $this->makeSchool('alpha');
        [$schoolB] = $this->makeSchool('beta');
        Student::create(['school_id' => $schoolA->id, 'admission_number' => 'A-1', 'name' => 'Alpha Student', 'class_name' => 'Class 1', 'status' => 'active']);
        Student::create(['school_id' => $schoolB->id, 'admission_number' => 'B-1', 'name' => 'Beta Student', 'class_name' => 'Class 1', 'status' => 'active']);

        $this->actingAs($adminA, 'sanctum')->getJson('/api/students')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Alpha Student'])
            ->assertJsonMissing(['name' => 'Beta Student']);
    }

    public function test_school_records_are_scoped_to_authenticated_school(): void
    {
        [$schoolA, $adminA] = $this->makeSchool('gamma');
        [$schoolB, $adminB] = $this->makeSchool('delta');
        SchoolRecord::create(['school_id' => $schoolA->id, 'created_by' => $adminA->id, 'module' => 'notices', 'title' => 'Alpha notice', 'status' => 'active']);
        SchoolRecord::create(['school_id' => $schoolB->id, 'created_by' => $adminB->id, 'module' => 'notices', 'title' => 'Beta notice', 'status' => 'active']);

        $this->actingAs($adminA, 'sanctum')->getJson('/api/records/notices')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Alpha notice'])
            ->assertJsonMissing(['title' => 'Beta notice']);
    }

    public function test_pending_school_cannot_access_school_data(): void
    {
        [$school, $admin] = $this->makeSchool('epsilon');
        $school->update(['status' => 'pending']);

        $this->actingAs($admin, 'sanctum')->getJson('/api/students')->assertForbidden();
    }


    public function test_plan_restrictions_block_unincluded_modules(): void
    {
        [$school, $admin] = $this->makeSchool('zeta');
        $this->actingAs($admin, 'sanctum')->getJson('/api/records/homework')->assertForbidden();
    }

    public function test_disabled_account_cannot_use_an_existing_authenticated_session(): void
    {
        [$school, $admin] = $this->makeSchool('eta');
        $admin->update(['is_active' => false]);
        $this->actingAs($admin, 'sanctum')->getJson('/api/students')->assertForbidden();
    }

    public function test_student_limit_is_enforced_by_the_selected_plan(): void
    {
        [$school, $admin] = $this->makeSchool('theta');
        $school->subscription->plan->update(['student_limit' => 1]);
        Student::create(['school_id' => $school->id, 'admission_number' => 'TH-1', 'name' => 'Existing Student', 'class_name' => 'Class 1', 'status' => 'active']);

        $this->actingAs($admin, 'sanctum')->postJson('/api/students', [
            'admission_number' => 'TH-2', 'name' => 'Extra Student', 'class_name' => 'Class 1',
        ])->assertUnprocessable()->assertJsonFragment(['message' => 'Your current plan student limit has been reached. Upgrade the plan to add more students.']);
    }



    public function test_guardian_can_only_read_results_for_linked_students(): void
    {
        [$school, $admin] = $this->makeSchool('iota');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $linked = Student::create(['school_id' => $school->id, 'admission_number' => 'IO-1', 'name' => 'Linked Student', 'class_name' => 'Class 1', 'status' => 'active']);
        $unlinked = Student::create(['school_id' => $school->id, 'admission_number' => 'IO-2', 'name' => 'Unlinked Student', 'class_name' => 'Class 1', 'status' => 'active']);
        $guardian = User::create([
            'school_id' => $school->id, 'name' => 'Guardian', 'email' => 'guardian-iota@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'guardian', 'is_active' => true,
        ]);
        $guardian->linkedStudents()->attach($linked->id);
        SchoolRecord::create(['school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'results', 'title' => 'Linked result', 'payload' => ['student_id' => $linked->id], 'status' => 'active']);
        SchoolRecord::create(['school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'results', 'title' => 'Unlinked result', 'payload' => ['student_id' => $unlinked->id], 'status' => 'active']);

        $this->actingAs($guardian, 'sanctum')->getJson('/api/records/results')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Linked result'])
            ->assertJsonMissing(['title' => 'Unlinked result']);

        $this->actingAs($guardian, 'sanctum')->getJson('/api/reports/students/'.$linked->id)->assertOk();
        $this->actingAs($guardian, 'sanctum')->getJson('/api/reports/students/'.$unlinked->id)->assertForbidden();
    }



    public function test_fee_payment_marks_fee_paid_and_deletion_reopens_it(): void
    {
        [$school, $admin] = $this->makeSchool('kappa');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $student = Student::create(['school_id' => $school->id, 'admission_number' => 'KA-1', 'name' => 'Fee Student', 'class_name' => 'Class 1', 'status' => 'active']);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'fees',
            'title' => 'Term fee', 'payload' => ['student_id' => $student->id], 'amount' => 250,
            'status' => 'unpaid',
        ]);

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/records/payments', [
            'title' => 'Term fee payment', 'amount' => 250, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated();

        $paymentId = $response->json('data.id');
        $this->assertSame('paid', $fee->fresh()->status);

        // A fee with a ledger entry must remain available for the receipt.
        $this->deleteJson('/api/records/fees/'.$fee->id)->assertStatus(409);
        $this->assertDatabaseHas('school_records', ['id' => $fee->id, 'module' => 'fees']);

        $this->deleteJson('/api/records/payments/'.$paymentId)->assertOk();
        $this->assertSame('unpaid', $fee->fresh()->status);
    }



    public function test_partial_fee_payments_track_balance_and_reconcile_on_deletion(): void
    {
        [$school, $admin] = $this->makeSchool('partial-fee');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'PF-1',
            'name' => 'Partial Fee Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'fees',
            'title' => 'Term fee', 'payload' => ['student_id' => $student->id], 'amount' => 250,
            'status' => 'unpaid',
        ]);

        $this->actingAs($admin, 'sanctum')->postJson('/api/records/payments', [
            'title' => 'First instalment', 'amount' => 100, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated()->assertJsonPath('data.payload.balance_after_payment', 150);
        $this->assertSame('partial', $fee->fresh()->status);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('counts.unpaid_fees', 150);

        $this->postJson('/api/records/payments', [
            'title' => 'Overpayment attempt', 'amount' => 151, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertUnprocessable();
        $this->assertSame('partial', $fee->fresh()->status);

        $second = $this->postJson('/api/records/payments', [
            'title' => 'Final instalment', 'amount' => 150, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated()->assertJsonPath('data.payload.balance_after_payment', 0);
        $this->assertSame('paid', $fee->fresh()->status);

        $this->deleteJson('/api/records/payments/'.$second->json('data.id'))->assertOk();
        $this->assertSame('partial', $fee->fresh()->status);

        $firstPayment = SchoolRecord::where('school_id', $school->id)
            ->where('module', 'payments')
            ->where('payload->fee_record_id', $fee->id)
            ->firstOrFail();
        $this->deleteJson('/api/records/payments/'.$firstPayment->id)->assertOk();
        $this->assertSame('unpaid', $fee->fresh()->status);
    }

    public function test_partial_fee_payments_track_balance_and_reconcile_when_deleted(): void
    {
        [$school, $admin] = $this->makeSchool('partial-fee');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'PF-1',
            'name' => 'Partial Fee Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'fees',
            'title' => 'Annual fee', 'payload' => ['student_id' => $student->id],
            'amount' => 250, 'status' => 'unpaid',
        ]);

        $first = $this->actingAs($admin, 'sanctum')->postJson('/api/records/payments', [
            'title' => 'Annual fee installment 1', 'amount' => 100, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated();
        $firstId = $first->json('data.id');
        $this->assertSame('partial', $fee->fresh()->status);
        $this->getJson('/api/records/fees')
            ->assertOk()
            ->assertJsonPath('data.0.paid_amount', '100.00')
            ->assertJsonPath('data.0.balance_due', '150.00');
        $this->getJson('/api/reports/fee-receipts/'.$firstId)
            ->assertOk()
            ->assertJsonPath('data.fee.paid_amount', '100.00')
            ->assertJsonPath('data.fee.balance_due', '150.00');
        $this->getJson('/api/reports/students/'.$student->id)
            ->assertOk()
            ->assertJsonPath('summary.unpaid_fees', 150)
            ->assertJsonPath('summary.paid_amount', '100.00');
        $this->patchJson('/api/records/fees/'.$fee->id, ['status' => 'paid'])->assertStatus(409);
        $this->assertSame('partial', $fee->fresh()->status);

        $this->postJson('/api/records/payments', [
            'title' => 'Annual fee overpayment', 'amount' => 151, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertUnprocessable();
        $this->assertSame('partial', $fee->fresh()->status);

        $second = $this->postJson('/api/records/payments', [
            'title' => 'Annual fee installment 2', 'amount' => 150, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated();
        $secondId = $second->json('data.id');
        $this->assertSame('paid', $fee->fresh()->status);

        $this->deleteJson('/api/records/payments/'.$secondId)->assertOk();
        $this->assertSame('partial', $fee->fresh()->status);
        $this->deleteJson('/api/records/payments/'.$firstId)->assertOk();
        $this->assertSame('unpaid', $fee->fresh()->status);
    }


    public function test_partial_fee_payments_track_balance_and_recalculate_when_deleted(): void
    {
        [$school, $admin] = $this->makeSchool('partial-fee');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $student = Student::create(['school_id' => $school->id, 'admission_number' => 'PF-1', 'name' => 'Partial Fee Student', 'class_name' => 'Class 1', 'status' => 'active']);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'fees',
            'title' => 'Annual fee', 'payload' => ['student_id' => $student->id], 'amount' => 250,
            'status' => 'unpaid',
        ]);

        $this->actingAs($admin, 'sanctum')->postJson('/api/records/payments', [
            'title' => 'Overpayment', 'amount' => 251, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertUnprocessable();

        $first = $this->postJson('/api/records/payments', [
            'title' => 'First instalment', 'amount' => 100, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated()->json('data.id');
        $this->assertSame('partial', $fee->fresh()->status);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('counts.unpaid_fees', 150);
        $this->getJson('/api/reports/fee-receipts/'.$first)->assertOk()
            ->assertJsonPath('data.fee.paid_amount', 100)
            ->assertJsonPath('data.fee.balance_due', 150)
            ->assertJsonPath('data.payment.amount', '100.00');
        $this->getJson('/api/records/fees')->assertOk()
            ->assertJsonFragment(['paid_amount' => '100.00'])
            ->assertJsonFragment(['balance_due' => '150.00']);

        $second = $this->postJson('/api/records/payments', [
            'title' => 'Final instalment', 'amount' => 150, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated()->json('data.id');
        $this->assertSame('paid', $fee->fresh()->status);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('counts.unpaid_fees', 0);

        $this->deleteJson('/api/records/payments/'.$first)->assertOk();
        $this->assertSame('partial', $fee->fresh()->status);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('counts.unpaid_fees', 100);
        $this->getJson('/api/records/fees')->assertOk()
            ->assertJsonFragment(['paid_amount' => '150.00'])
            ->assertJsonFragment(['balance_due' => '100.00']);

        $this->deleteJson('/api/records/payments/'.$second)->assertOk();
        $this->assertSame('unpaid', $fee->fresh()->status);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('counts.unpaid_fees', 250);
    }


    public function test_payment_cannot_reference_another_schools_fee(): void
    {
        [$schoolA, $adminA] = $this->makeSchool('payment-tenant-a');
        [$schoolB, $adminB] = $this->makeSchool('payment-tenant-b');
        $schoolA->subscription->plan->update(['features' => ['all_modules']]);
        $schoolB->subscription->plan->update(['features' => ['all_modules']]);
        $studentA = Student::create([
            'school_id' => $schoolA->id, 'admission_number' => 'PTA-1',
            'name' => 'Tenant A Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $studentB = Student::create([
            'school_id' => $schoolB->id, 'admission_number' => 'PTB-1',
            'name' => 'Tenant B Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $foreignFee = SchoolRecord::create([
            'school_id' => $schoolB->id, 'created_by' => $adminB->id, 'module' => 'fees',
            'title' => 'Private tenant fee', 'payload' => ['student_id' => $studentB->id],
            'amount' => 300, 'status' => 'unpaid',
        ]);

        $this->actingAs($adminA, 'sanctum')->postJson('/api/records/payments', [
            'title' => 'Attempted cross-tenant payment', 'amount' => 100, 'status' => 'paid',
            'payload' => ['student_id' => $studentA->id, 'fee_record_id' => $foreignFee->id],
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('school_records', [
            'school_id' => $schoolA->id, 'module' => 'payments', 'title' => 'Attempted cross-tenant payment',
        ]);
        $this->assertSame('unpaid', $foreignFee->fresh()->status);
    }


    public function test_library_and_inventory_records_validate_stock_fields(): void
    {
        [$school, $admin] = $this->makeSchool('library-inventory');
        $school->subscription->plan->update(['features' => ['all_modules']]);

        $book = $this->actingAs($admin, 'sanctum')->postJson('/api/records/library', [
            'title' => 'Bangla Grammar',
            'status' => 'active',
            'payload' => ['author' => 'Example Author', 'isbn' => '9780000000001', 'copies_total' => 4],
        ])->assertCreated()->assertJsonPath('data.payload.copies_available', 4);
        $this->assertSame('Bangla Grammar', $book->json('data.title'));

        $this->postJson('/api/records/library', [
            'title' => 'Invalid stock count',
            'status' => 'active',
            'payload' => ['author' => 'Example Author', 'copies_total' => 4, 'copies_available' => 5],
        ])->assertUnprocessable();

        $bookId = $book->json('data.id');
        $this->patchJson('/api/records/library/'.$bookId, [
            'payload' => ['copies_available' => 2],
        ])->assertOk()->assertJsonPath('data.payload.copies_available', 2);
        $this->patchJson('/api/records/library/'.$bookId, [
            'payload' => ['copies_total' => 1],
        ])->assertUnprocessable();

        $inventory = $this->postJson('/api/records/inventory', [
            'title' => 'Exercise books',
            'amount' => 25,
            'status' => 'active',
            'payload' => ['category' => 'Stationery', 'quantity' => 120, 'unit' => 'piece', 'reorder_level' => 20],
        ])->assertCreated()
          ->assertJsonPath('data.payload.category', 'Stationery')
          ->assertJsonPath('data.payload.quantity', 120);
        $this->patchJson('/api/records/inventory/'.$inventory->json('data.id'), [
            'payload' => ['quantity' => 100],
        ])->assertOk()->assertJsonPath('data.payload.quantity', 100);
        $studentRecord = Student::create([
            'school_id' => $school->id, 'admission_number' => 'LI-1',
            'name' => 'Library Reader', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $studentUser = User::create([
            'school_id' => $school->id, 'student_id' => $studentRecord->id,
            'name' => 'Library Reader', 'email' => 'library-reader@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'student', 'is_active' => true,
        ]);
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/records/library')
            ->assertOk()->assertJsonFragment(['title' => 'Bangla Grammar']);
        $this->postJson('/api/records/library', [
            'title' => 'Student-created book', 'status' => 'active',
            'payload' => ['author' => 'Reader', 'copies_total' => 1],
        ])->assertForbidden();
    }


    public function test_results_calculate_percentage_grade_and_gpa_from_marks(): void
    {
        [$school, $admin] = $this->makeSchool('lambda');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $student = Student::create(['school_id' => $school->id, 'admission_number' => 'LA-1', 'name' => 'Marks Student', 'class_name' => 'Class 1', 'status' => 'active']);

        $this->actingAs($admin, 'sanctum')->postJson('/api/records/results', [
            'title' => 'Mathematics result',
            'status' => 'active',
            'payload' => [
                'student_id' => $student->id,
                'subject' => 'Mathematics',
                'marks_obtained' => 45,
                'total_marks' => 50,
            ],
        ])->assertCreated()
          ->assertJsonPath('data.payload.percentage', 90)
          ->assertJsonPath('data.payload.grade', 'A+')
          ->assertJsonPath('data.payload.gpa', 5);
    }


    public function test_student_report_calculates_outstanding_balance_after_partial_payment(): void
    {
        [$school, $admin] = $this->makeSchool('partial-report');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'PR-1',
            'name' => 'Partial Payment Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'fees',
            'title' => 'Term fee', 'payload' => ['student_id' => $student->id],
            'amount' => 250, 'status' => 'unpaid',
        ]);

        $this->actingAs($admin, 'sanctum')->postJson('/api/records/payments', [
            'title' => 'Partial term fee payment', 'amount' => 100, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated();

        $this->assertSame('partial', $fee->fresh()->status);

        $this->getJson('/api/reports/students/'.$student->id)
            ->assertOk()
            ->assertJsonPath('summary.unpaid_fees', 150)
            ->assertJsonPath('summary.paid_amount', 100);

        $studentUser = User::create([
            'school_id' => $school->id, 'student_id' => $student->id,
            'name' => 'Student Login', 'email' => 'partial-report-student@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'student', 'is_active' => true,
        ]);

        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/reports/students/'.$student->id)
            ->assertOk()
            ->assertJsonPath('summary.unpaid_fees', 150)
            ->assertJsonPath('summary.paid_amount', 100);
    }

    public function test_teacher_and_accountant_write_permissions_match_their_modules(): void
    {
        [$school, $admin] = $this->makeSchool('role-matrix');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $teacher = User::create([
            'school_id' => $school->id, 'name' => 'Teacher', 'email' => 'teacher-role-matrix@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'teacher', 'is_active' => true,
        ]);
        $accountant = User::create([
            'school_id' => $school->id, 'name' => 'Accountant', 'email' => 'accountant-role-matrix@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'accountant', 'is_active' => true,
        ]);

        $this->actingAs($teacher, 'sanctum')->postJson('/api/records/fees', [
            'title' => 'Teacher must not create fees', 'amount' => 100,
            'status' => 'unpaid', 'payload' => ['student_id' => 1, 'fee_type' => 'tuition'],
        ])->assertForbidden();

        $this->actingAs($accountant, 'sanctum')->postJson('/api/records/attendance', [
            'title' => 'Accountant must not record attendance',
            'status' => 'present', 'payload' => ['student_id' => 1],
        ])->assertForbidden();
    }

    public function test_accountant_can_create_a_fee_but_cannot_change_its_ledger_status_directly(): void
    {
        [$school, $admin] = $this->makeSchool('accountant-fee');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'AF-1',
            'name' => 'Accountant Fee Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $accountant = User::create([
            'school_id' => $school->id, 'name' => 'Accountant', 'email' => 'accountant-fee@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'accountant', 'is_active' => true,
        ]);

        $created = $this->actingAs($accountant, 'sanctum')->postJson('/api/records/fees', [
            'title' => 'Tuition fee', 'amount' => 500, 'status' => 'unpaid',
            'payload' => ['student_id' => $student->id, 'fee_type' => 'tuition'],
        ])->assertCreated()->assertJsonPath('data.status', 'unpaid');

        $feeId = $created->json('data.id');
        $this->patchJson('/api/records/fees/'.$feeId, ['status' => 'paid'])->assertUnprocessable();
        $this->assertDatabaseHas('school_records', ['id' => $feeId, 'status' => 'unpaid']);
    }


    public function test_student_and_guardian_roles_cannot_create_school_records(): void
    {
        [$school, $admin] = $this->makeSchool('role-guard');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $studentRecord = Student::create([
            'school_id' => $school->id,
            'admission_number' => 'RG-1',
            'name' => 'Read Only Student',
            'class_name' => 'Class 1',
            'status' => 'active',
        ]);
        $student = User::create([
            'school_id' => $school->id,
            'student_id' => $studentRecord->id,
            'name' => 'Student Login',
            'email' => 'role-guard-student@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'student',
            'is_active' => true,
        ]);
        $guardian = User::create([
            'school_id' => $school->id,
            'name' => 'Guardian Login',
            'email' => 'role-guard-guardian@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'guardian',
            'is_active' => true,
        ]);
        $guardian->linkedStudents()->attach($studentRecord->id);

        $payload = ['title' => 'Unauthorized notice', 'payload' => ['body' => 'Should not be created.']];
        $this->actingAs($student, 'sanctum')->postJson('/api/records/notices', $payload)->assertForbidden();
        $this->actingAs($guardian, 'sanctum')->postJson('/api/records/notices', $payload)->assertForbidden();
        $this->assertDatabaseMissing('school_records', ['school_id' => $school->id, 'title' => 'Unauthorized notice']);
    }

    public function test_accountant_cannot_create_or_modify_student_admission_records(): void
    {
        [$school] = $this->makeSchool('accountant-guard');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $accountant = User::create([
            'school_id' => $school->id,
            'name' => 'School Accountant',
            'email' => 'accountant-guard@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'accountant',
            'is_active' => true,
        ]);

        $this->actingAs($accountant, 'sanctum')->postJson('/api/students', [
            'admission_number' => 'AC-1',
            'name' => 'Unauthorized Student',
            'class_name' => 'Class 1',
        ])->assertForbidden();

        $student = Student::create([
            'school_id' => $school->id,
            'admission_number' => 'AC-2',
            'name' => 'Existing Student',
            'class_name' => 'Class 1',
            'status' => 'active',
        ]);
        $this->actingAs($accountant, 'sanctum')->patchJson('/api/students/'.$student->id, [
            'name' => 'Changed by Accountant',
        ])->assertForbidden();
        $this->assertSame('Existing Student', $student->fresh()->name);
    }

    public function test_reactivating_student_reactivates_the_linked_login(): void
    {
        [$school, $admin] = $this->makeSchool('lambda');
        $student = Student::create([
            'school_id' => $school->id,
            'admission_number' => 'LA-1',
            'name' => 'Reactivated Student',
            'class_name' => 'Class 1',
            'status' => 'inactive',
        ]);
        $studentUser = User::create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'name' => $student->name,
            'email' => 'reactivated-student@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'student',
            'is_active' => false,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/students/'.$student->id, ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertTrue($studentUser->fresh()->is_active);
    }

    public function test_inactive_student_record_cannot_have_its_login_reenabled(): void
    {
        [$school, $admin] = $this->makeSchool('mu');
        $student = Student::create([
            'school_id' => $school->id,
            'admission_number' => 'MU-1',
            'name' => 'Inactive Student',
            'class_name' => 'Class 1',
            'status' => 'inactive',
        ]);
        $studentUser = User::create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'name' => $student->name,
            'email' => 'inactive-student-login@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'student',
            'is_active' => false,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/users/'.$studentUser->id.'/status', ['is_active' => true])
            ->assertUnprocessable()
            ->assertJsonFragment(['message' => 'Reactivate the student record before enabling this login.']);

        $this->assertFalse($studentUser->fresh()->is_active);
    }


    public function test_partial_fee_payments_reconcile_the_outstanding_balance(): void
    {
        [$school, $admin] = $this->makeSchool('partial-fees');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'PF-1',
            'name' => 'Partial Payment Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'fees',
            'title' => 'Term fee', 'payload' => ['student_id' => $student->id], 'amount' => 250,
            'status' => 'unpaid',
        ]);

        $this->actingAs($admin, 'sanctum')->postJson('/api/records/payments', [
            'title' => 'First instalment', 'amount' => 100, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated()->assertJsonPath('data.amount', '100.00');
        $this->assertSame('partial', $fee->fresh()->status);

        $this->postJson('/api/records/payments', [
            'title' => 'Final instalment', 'amount' => 150, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated()->assertJsonPath('data.amount', '150.00');
        $this->assertSame('paid', $fee->fresh()->status);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('counts.unpaid_fees', 0);

        $this->postJson('/api/records/payments', [
            'title' => 'Excess payment', 'amount' => 1, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertStatus(409);
        $this->assertDatabaseCount('school_records', 3);
    }

    public function test_payment_cannot_be_applied_to_another_students_fee(): void
    {
        [$school, $admin] = $this->makeSchool('fee-owner-check');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $studentA = Student::create([
            'school_id' => $school->id, 'admission_number' => 'FO-1',
            'name' => 'Student A', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $studentB = Student::create([
            'school_id' => $school->id, 'admission_number' => 'FO-2',
            'name' => 'Student B', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'fees',
            'title' => 'Student A fee', 'payload' => ['student_id' => $studentA->id],
            'amount' => 500, 'status' => 'unpaid',
        ]);

        $this->actingAs($admin, 'sanctum')->postJson('/api/records/payments', [
            'title' => 'Wrong student payment', 'amount' => 100, 'status' => 'paid',
            'payload' => ['student_id' => $studentB->id, 'fee_record_id' => $fee->id],
        ])->assertUnprocessable();

        $this->assertSame('unpaid', $fee->fresh()->status);
        $this->assertDatabaseMissing('school_records', [
            'school_id' => $school->id, 'module' => 'payments', 'title' => 'Wrong student payment',
        ]);
    }

    public function test_teacher_dashboard_does_not_expose_school_wide_fee_totals(): void
    {
        [$school, $admin] = $this->makeSchool('teacher-dashboard');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $teacher = User::create([
            'school_id' => $school->id,
            'name' => 'Dashboard Teacher',
            'email' => 'dashboard-teacher@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'teacher',
            'is_active' => true,
        ]);
        SchoolRecord::create([
            'school_id' => $school->id,
            'created_by' => $admin->id,
            'module' => 'fees',
            'title' => 'Confidential fee total',
            'amount' => 12500,
            'status' => 'unpaid',
        ]);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonMissingPath('counts.unpaid_fees')
            ->assertJsonPath('counts.students', 0)
            ->assertJsonStructure(['counts' => ['attendance_today', 'notices']]);
    }

    public function test_accountant_dashboard_includes_fee_totals_but_not_staff_or_attendance_totals(): void
    {
        [$school] = $this->makeSchool('accountant-dashboard');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $accountant = User::create([
            'school_id' => $school->id,
            'name' => 'Dashboard Accountant',
            'email' => 'dashboard-accountant@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'accountant',
            'is_active' => true,
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $accountant->id, 'module' => 'fees',
            'title' => 'Partial fee', 'payload' => ['student_id' => 999], 'amount' => 500, 'status' => 'partial',
        ]);
        SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $accountant->id, 'module' => 'payments',
            'title' => 'Paid instalment', 'payload' => ['student_id' => 999, 'fee_record_id' => $fee->id],
            'amount' => 200, 'status' => 'paid',
        ]);

        $this->actingAs($accountant, 'sanctum')
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonStructure(['counts' => ['students', 'notices', 'unpaid_fees']])
            ->assertJsonPath('counts.unpaid_fees', 300)
            ->assertJsonMissingPath('counts.staff')
            ->assertJsonMissingPath('counts.attendance_today');
    }

    public function test_deleting_one_partial_payment_reconciles_the_remaining_balance(): void
    {
        [$school, $admin] = $this->makeSchool('partial-delete');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'PD-1',
            'name' => 'Payment Reconciliation Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'fees',
            'title' => 'Annual fee', 'payload' => ['student_id' => $student->id], 'amount' => 300,
            'status' => 'unpaid',
        ]);

        $firstPayment = $this->actingAs($admin, 'sanctum')->postJson('/api/records/payments', [
            'title' => 'First instalment', 'amount' => 100, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/records/payments', [
            'title' => 'Second instalment', 'amount' => 50, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated();

        $this->deleteJson('/api/records/payments/'.$firstPayment)->assertOk();
        $this->assertSame('partial', $fee->fresh()->status);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('counts.unpaid_fees', 250);
    }

    public function test_dashboard_uses_the_school_local_date_for_attendance(): void
    {
        [$school, $admin] = $this->makeSchool('timezone-dashboard');
        $school->update(['timezone' => 'America/Los_Angeles']);

        try {
            \Illuminate\Support\Carbon::setTestNow('2026-12-25 02:00:00 UTC');
            \App\Models\SchoolRecord::create([
                'school_id' => $school->id,
                'created_by' => $admin->id,
                'module' => 'attendance',
                'title' => 'Yesterday in UTC, today at school',
                'record_date' => '2026-12-24',
                'status' => 'present',
            ]);

            $this->actingAs($admin, 'sanctum')->getJson('/api/dashboard')
                ->assertOk()
                ->assertJsonPath('counts.attendance_today', 1);
        } finally {
            \Illuminate\Support\Carbon::setTestNow();
        }
    }

    public function test_school_settings_reject_overlapping_grading_bands(): void
    {
        [$school, $admin] = $this->makeSchool('grading-overlap');

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/school', [
                'grading_scheme' => [
                    ['min' => 0, 'max' => 50, 'grade' => 'C', 'gpa' => 2.0],
                    ['min' => 45, 'max' => 79.99, 'grade' => 'B', 'gpa' => 3.0],
                    ['min' => 80, 'max' => 100, 'grade' => 'A', 'gpa' => 4.0],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonFragment(['message' => 'Grading bands cannot overlap. Adjust the minimum percentage for each band.']);

        $this->assertNull($school->fresh()->grading_scheme);
    }

    public function test_student_notices_are_filtered_by_audience(): void
    {
        [$school, $admin] = $this->makeSchool('notice-audience');
        $studentRecord = Student::create([
            'school_id' => $school->id,
            'admission_number' => 'NA-1',
            'name' => 'Notice Student',
            'class_name' => 'Class 1',
            'status' => 'active',
        ]);
        $studentUser = User::create([
            'school_id' => $school->id,
            'student_id' => $studentRecord->id,
            'name' => 'Notice Student Login',
            'email' => 'notice-student@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'student',
            'is_active' => true,
        ]);
        foreach ([
            ['title' => 'General notice', 'payload' => ['body' => 'General', 'audience' => 'all']],
            ['title' => 'Student notice', 'payload' => ['body' => 'Students', 'audience' => 'students']],
            ['title' => 'Teacher-only notice', 'payload' => ['body' => 'Teachers', 'audience' => 'teachers']],
            ['title' => 'Legacy general notice', 'payload' => ['body' => 'Legacy']],
        ] as $notice) {
            SchoolRecord::create([
                'school_id' => $school->id,
                'created_by' => $admin->id,
                'module' => 'notices',
                'status' => 'active',
            ] + $notice);
        }

        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/records/notices')
            ->assertOk()
            ->assertJsonFragment(['title' => 'General notice'])
            ->assertJsonFragment(['title' => 'Student notice'])
            ->assertJsonFragment(['title' => 'Legacy general notice'])
            ->assertJsonMissing(['title' => 'Teacher-only notice']);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('counts.notices', 3);
    }

    public function test_fee_receipt_rejects_payment_for_a_different_student(): void
    {
        [$school, $admin] = $this->makeSchool('receipt-owner');
        $school->subscription->plan->update(['features' => ['all_modules']]);
        $studentA = Student::create([
            'school_id' => $school->id, 'admission_number' => 'RO-1',
            'name' => 'Receipt Student A', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $studentB = Student::create([
            'school_id' => $school->id, 'admission_number' => 'RO-2',
            'name' => 'Receipt Student B', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'fees',
            'title' => 'Student B fee', 'payload' => ['student_id' => $studentB->id],
            'amount' => 100, 'status' => 'paid',
        ]);
        $payment = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'payments',
            'title' => 'Legacy mismatched payment',
            'payload' => ['student_id' => $studentA->id, 'fee_record_id' => $fee->id],
            'amount' => 100, 'status' => 'paid',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/fee-receipts/'.$payment->id)
            ->assertUnprocessable()
            ->assertJsonFragment(['message' => 'Payment student does not match the fee record.']);
    }

}
