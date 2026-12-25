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

class LibraryInventoryTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchool(string $slug): array
    {
        $plan = Plan::firstOrCreate(['code' => 'basic'], [
            'name' => 'Basic', 'monthly_price' => 499, 'currency' => 'BDT',
            'student_limit' => 300, 'features' => ['all_modules'], 'is_active' => true,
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
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'Admin '.$slug, 'email' => $slug.'-admin@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'school_admin', 'is_active' => true,
        ]);
        return [$school, $admin];
    }

    public function test_library_issue_and_return_keep_available_copies_consistent(): void
    {
        [$school, $admin] = $this->makeSchool('library-ledger');
        $student = DB::table('students')->insertGetId([
            'school_id' => $school->id, 'admission_number' => 'LIB-1', 'name' => 'Library Student',
            'class_name' => 'Class 1', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $book = $this->actingAs($admin, 'sanctum')->postJson('/api/library/books', [
            'title' => 'Science', 'author' => 'A. Writer', 'isbn' => 'LIB-ISBN-1', 'copies_total' => 1,
        ])->assertCreated()->json('book');

        $loan = $this->postJson('/api/library/loans', [
            'book_id' => $book['id'], 'student_id' => $student,
            'issued_on' => today()->toDateString(), 'due_on' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json('loan');

        $this->assertSame(0, (int) DB::table('library_books')->where('id', $book['id'])->value('copies_available'));
        $this->postJson('/api/library/loans', [
            'book_id' => $book['id'], 'student_id' => $student,
            'issued_on' => today()->toDateString(), 'due_on' => today()->addDays(7)->toDateString(),
        ])->assertStatus(409);

        $this->patchJson('/api/library/loans/'.$loan['id'].'/return')->assertOk();
        $this->assertSame(1, (int) DB::table('library_books')->where('id', $book['id'])->value('copies_available'));
        $this->patchJson('/api/library/loans/'.$loan['id'].'/return')->assertStatus(409);
    }

    public function test_library_and_inventory_queries_are_tenant_scoped(): void
    {
        [$schoolA, $adminA] = $this->makeSchool('library-alpha');
        [$schoolB, $adminB] = $this->makeSchool('library-beta');
        DB::table('library_books')->insert([
            'school_id' => $schoolB->id, 'title' => 'Private Beta Book', 'copies_total' => 1,
            'copies_available' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('inventory_items')->insert([
            'school_id' => $schoolB->id, 'item_name' => 'Private Beta Item', 'quantity' => 4,
            'unit' => 'piece', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($adminA, 'sanctum')->getJson('/api/library/books')
            ->assertOk()->assertJsonMissing(['title' => 'Private Beta Book']);
        $this->getJson('/api/inventory')
            ->assertOk()->assertJsonMissing(['item_name' => 'Private Beta Item']);
        $this->assertSame(0, DB::table('library_books')->where('school_id', $schoolA->id)->count());
    }

    public function test_accountant_can_manage_inventory_but_cannot_add_new_items(): void
    {
        [$school, $admin] = $this->makeSchool('inventory-role');
        $accountant = User::create([
            'school_id' => $school->id, 'name' => 'Accountant', 'email' => 'inventory-accountant@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'accountant', 'is_active' => true,
        ]);
        $this->actingAs($admin, 'sanctum')->postJson('/api/inventory', [
            'item_name' => 'Exercise books', 'category' => 'Stationery', 'quantity' => 25, 'unit' => 'pack',
        ])->assertCreated();

        $this->actingAs($accountant, 'sanctum')->getJson('/api/inventory')
            ->assertOk()->assertJsonFragment(['item_name' => 'Exercise books']);
        $this->postJson('/api/inventory', [
            'item_name' => 'New item', 'quantity' => 1,
        ])->assertForbidden();
    }
    public function test_library_and_inventory_require_plan_features(): void
    {
        [$school, $admin] = $this->makeSchool('feature-gates');
        $school->subscription->plan->update(['features' => ['students', 'notices']]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/library/books')
            ->assertForbidden()
            ->assertJsonFragment(['message' => 'The library module is not included in the current subscription plan.']);

        $this->getJson('/api/inventory')
            ->assertForbidden()
            ->assertJsonFragment(['message' => 'The inventory module is not included in the current subscription plan.']);
    }


    public function test_library_and_inventory_respect_subscription_feature_limits(): void
    {
        [$school, $admin] = $this->makeSchool('module-limits');
        $school->subscription->plan->update(['features' => ['students', 'attendance']]);

        $this->actingAs($admin, 'sanctum')->getJson('/api/library/books')->assertForbidden();
        $this->getJson('/api/inventory')->assertForbidden();
    }


    public function test_guardian_library_history_is_limited_to_linked_students(): void
    {
        [$school, $admin] = $this->makeSchool('guardian-library');
        $linkedId = DB::table('students')->insertGetId([
            'school_id' => $school->id, 'admission_number' => 'GL-1', 'name' => 'Linked Library Student',
            'class_name' => 'Class 1', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $unlinkedId = DB::table('students')->insertGetId([
            'school_id' => $school->id, 'admission_number' => 'GL-2', 'name' => 'Unlinked Library Student',
            'class_name' => 'Class 1', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $guardian = User::create([
            'school_id' => $school->id, 'name' => 'Library Guardian', 'email' => 'guardian-library@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'guardian', 'is_active' => true,
        ]);
        $guardian->linkedStudents()->attach($linkedId);

        $book = $this->actingAs($admin, 'sanctum')->postJson('/api/library/books', [
            'title' => 'Shared Catalogue Book', 'copies_total' => 2,
        ])->assertCreated()->json('book');
        foreach ([$linkedId, $unlinkedId] as $studentId) {
            $this->postJson('/api/library/loans', [
                'book_id' => $book['id'], 'student_id' => $studentId,
                'issued_on' => today()->toDateString(), 'due_on' => today()->addDays(7)->toDateString(),
            ])->assertCreated();
        }

        $this->actingAs($guardian, 'sanctum')->getJson('/api/library/loans')
            ->assertOk()
            ->assertJsonFragment(['student_name' => 'Linked Library Student'])
            ->assertJsonMissing(['student_name' => 'Unlinked Library Student']);
    }

}
