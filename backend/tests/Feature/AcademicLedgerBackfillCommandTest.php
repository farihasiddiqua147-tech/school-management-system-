<?php

namespace Tests\Feature;

use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolRecord;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class AcademicLedgerBackfillCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_ledger_backfill_is_dry_runnable_and_idempotent(): void
    {
        $school = School::create([
            'name' => 'Ledger Test School', 'slug' => 'ledger-test-school',
            'email' => 'ledger-test@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'LEDGER-1',
            'name' => 'Ledger Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $class = SchoolRecord::create([
            'school_id' => $school->id, 'module' => 'classes', 'title' => 'Class 1',
            'payload' => ['class_name' => 'Class 1', 'section' => 'A'], 'status' => 'active',
        ]);
        $routine = SchoolRecord::create([
            'school_id' => $school->id, 'module' => 'routines', 'title' => 'Math period',
            'payload' => ['class_name' => 'Class 1', 'subject' => 'Math', 'weekday' => 'Monday', 'start_time' => '09:00', 'end_time' => '09:45'],
            'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'module' => 'fees', 'title' => 'Tuition fee',
            'payload' => ['student_id' => $student->id], 'amount' => 1000,
            'status' => 'unpaid',
        ]);
        $payment = SchoolRecord::create([
            'school_id' => $school->id, 'module' => 'payments', 'title' => 'Tuition payment',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id, 'method' => 'bank'],
            'amount' => 250, 'status' => 'paid',
        ]);

        $this->assertSame(0, Artisan::call('school:backfill-academic-ledger', ['--dry-run' => true]));
        $this->assertDatabaseCount('school_classes', 0);
        $this->assertDatabaseCount('fee_invoices', 0);

        $this->assertSame(0, Artisan::call('school:backfill-academic-ledger'));
        $this->assertDatabaseCount('school_classes', 1);
        $this->assertDatabaseCount('class_routines', 1);
        $this->assertDatabaseCount('fee_invoices', 1);
        $this->assertDatabaseCount('fee_payments', 1);
        $this->assertSame($class->id, SchoolClass::firstOrFail()->source_record_id);
        $this->assertSame($fee->id, FeeInvoice::firstOrFail()->source_record_id);
        $this->assertSame($payment->id, FeePayment::firstOrFail()->source_record_id);

        $this->assertSame(0, Artisan::call('school:backfill-academic-ledger'));
        $this->assertDatabaseCount('school_classes', 1);
        $this->assertDatabaseCount('fee_payments', 1);
    }

    public function test_ledger_backfill_rejects_invalid_payment_without_partial_writes(): void
    {
        $school = School::create([
            'name' => 'Ledger Invalid School', 'slug' => 'ledger-invalid-school',
            'email' => 'ledger-invalid@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'LEDGER-2',
            'name' => 'Ledger Student 2', 'class_name' => 'Class 2', 'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'module' => 'fees', 'title' => 'Fee',
            'payload' => ['student_id' => $student->id], 'amount' => 100, 'status' => 'unpaid',
        ]);
        SchoolRecord::create([
            'school_id' => $school->id, 'module' => 'payments', 'title' => 'Invalid payment',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
            'amount' => 150, 'status' => 'paid',
        ]);

        $this->assertSame(1, Artisan::call('school:backfill-academic-ledger'));
        $this->assertDatabaseCount('fee_invoices', 0);
        $this->assertDatabaseCount('fee_payments', 0);
    }

    public function test_routines_map_to_the_correct_class_section(): void
    {
        $school = School::create([
            'name' => 'Section Mapping School', 'slug' => 'section-mapping-school',
            'email' => 'section-mapping@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        $sectionA = SchoolRecord::create([
            'school_id' => $school->id, 'module' => 'classes', 'title' => 'Class 1 A',
            'payload' => ['class_name' => 'Class 1', 'section' => 'A'], 'status' => 'active',
        ]);
        $sectionB = SchoolRecord::create([
            'school_id' => $school->id, 'module' => 'classes', 'title' => 'Class 1 B',
            'payload' => ['class_name' => 'Class 1', 'section' => 'B'], 'status' => 'active',
        ]);
        SchoolRecord::create([
            'school_id' => $school->id, 'module' => 'routines', 'title' => 'Section B Math',
            'payload' => [
                'class_name' => 'Class 1', 'section' => 'B', 'subject' => 'Math',
                'weekday' => 'Monday', 'start_time' => '09:00', 'end_time' => '09:45',
            ],
            'status' => 'active',
        ]);

        $this->assertSame(0, Artisan::call('school:backfill-academic-ledger'));
        $mappedClass = SchoolClass::where('source_record_id', $sectionB->id)->firstOrFail();
        $this->assertNotSame($sectionA->id, $mappedClass->source_record_id);
        $this->assertDatabaseHas('class_routines', [
            'subject' => 'Math',
            'class_id' => $mappedClass->id,
            'school_id' => $school->id,
        ]);
    }

    public function test_routine_without_section_rejects_ambiguous_class_name(): void
    {
        $school = School::create([
            'name' => 'Ambiguous Section School', 'slug' => 'ambiguous-section-school',
            'email' => 'ambiguous-section@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        foreach (['A', 'B'] as $section) {
            SchoolRecord::create([
                'school_id' => $school->id, 'module' => 'classes', 'title' => 'Class 1 '.$section,
                'payload' => ['class_name' => 'Class 1', 'section' => $section], 'status' => 'active',
            ]);
        }
        SchoolRecord::create([
            'school_id' => $school->id, 'module' => 'routines', 'title' => 'Unassigned Math',
            'payload' => [
                'class_name' => 'Class 1', 'subject' => 'Math',
                'weekday' => 'Monday', 'start_time' => '09:00', 'end_time' => '09:45',
            ],
            'status' => 'active',
        ]);

        $this->assertSame(1, Artisan::call('school:backfill-academic-ledger'));
        $this->assertDatabaseCount('class_routines', 0);
    }

}
