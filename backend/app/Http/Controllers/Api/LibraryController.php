<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LibraryController extends Controller
{
    private function schoolId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user && $user->school_id && in_array($user->role, ['school_admin', 'teacher', 'student', 'guardian'], true), 403, 'A school account is required.');
        abort_unless($user->school && $user->school->status === 'active' && $user->school->subscription?->isAccessible(), 403, 'School access is inactive.');
        $features = $user->school->subscription->plan?->features ?? [];
        abort_unless(
            in_array('all_modules', $features, true) || in_array('library', $features, true),
            403,
            'The library module is not included in the current subscription plan.'
        );
        return (int) $user->school_id;
    }

    public function books(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $query = DB::table('library_books')->where('school_id', $schoolId);
        if ($request->filled('q')) {
            $term = '%'.mb_strtolower(trim((string) $request->query('q'))).'%';
            $query->where(fn ($q) => $q->whereRaw('LOWER(title) LIKE ?', [$term])
                ->orWhereRaw('LOWER(COALESCE(author, \'\')) LIKE ?', [$term])
                ->orWhereRaw('LOWER(COALESCE(isbn, \'\')) LIKE ?', [$term]));
        }
        return response()->json(['books' => $query->orderBy('title')->limit(300)->get()]);
    }

    public function storeBook(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        abort_unless($request->user()->role === 'school_admin', 403, 'Only a school administrator can manage the book catalogue.');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'author' => ['nullable', 'string', 'max:160'],
            'isbn' => ['nullable', 'string', 'max:40', Rule::unique('library_books', 'isbn')->where('school_id', $schoolId)],
            'category' => ['nullable', 'string', 'max:100'],
            'copies_total' => ['sometimes', 'integer', 'min:1', 'max:10000'],
        ]);
        $copies = (int) ($data['copies_total'] ?? 1);
        $id = DB::table('library_books')->insertGetId([
            'school_id' => $schoolId,
            'title' => trim($data['title']),
            'author' => isset($data['author']) ? trim($data['author']) : null,
            'isbn' => isset($data['isbn']) && trim($data['isbn']) !== '' ? trim($data['isbn']) : null,
            'category' => isset($data['category']) ? trim($data['category']) : null,
            'copies_total' => $copies,
            'copies_available' => $copies,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return response()->json(['book' => DB::table('library_books')->where('id', $id)->first()], 201);
    }

    public function loans(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $query = DB::table('library_loans as l')
            ->join('library_books as b', 'b.id', '=', 'l.book_id')
            ->join('students as s', 's.id', '=', 'l.student_id')
            ->where('l.school_id', $schoolId)
            ->select('l.id', 'l.book_id', 'l.student_id', 'l.issued_on', 'l.due_on', 'l.returned_on', 'b.title as book_title', 's.name as student_name', 's.class_name', 's.roll_number as roll');
        if ($request->user()->role === 'student') {
            abort_unless($request->user()->student_id, 403, 'This account is not linked to a student record.');
            $query->where('l.student_id', $request->user()->student_id);
        } elseif ($request->user()->role === 'guardian') {
            $studentIds = $request->user()->linkedStudents()->where('students.status', 'active')->pluck('students.id')->all();
            if (!$studentIds) return response()->json(['loans' => []]);
            $query->whereIn('l.student_id', $studentIds);
        }
        return response()->json(['loans' => $query->orderByDesc('l.created_at')->limit(500)->get()]);
    }

    public function storeLoan(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        abort_unless(in_array($request->user()->role, ['school_admin', 'teacher'], true), 403, 'Only school administrators and teachers can issue books.');
        $data = $request->validate([
            'book_id' => ['required', 'integer', Rule::exists('library_books', 'id')->where('school_id', $schoolId)],
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)->where('status', 'active')],
            'issued_on' => ['required', 'date'],
            'due_on' => ['required', 'date'],
        ]);
        $timezone = $request->user()->school->timezone ?: config('app.timezone');
        $issuedOn = $data['issued_on'] ?? now($timezone)->toDateString();
        abort_if($data['due_on'] < $issuedOn, 422, 'The due date cannot be before the issue date.');

        $loan = DB::transaction(function () use ($data, $schoolId, $request, $issuedOn) {
            $book = DB::table('library_books')->where('school_id', $schoolId)->where('id', $data['book_id'])->lockForUpdate()->first();
            abort_unless($book && $book->copies_available > 0, 409, 'No available copies of this book.');
            $id = DB::table('library_loans')->insertGetId([
                'school_id' => $schoolId,
                'book_id' => $book->id,
                'student_id' => $data['student_id'],
                'issued_by' => $request->user()->id,
                'issued_on' => $issuedOn,
                'due_on' => $data['due_on'],
                'returned_on' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('library_books')->where('id', $book->id)->decrement('copies_available');
            return DB::table('library_loans as l')->join('library_books as b', 'b.id', '=', 'l.book_id')
                ->join('students as s', 's.id', '=', 'l.student_id')->where('l.id', $id)
                ->select('l.*', 'b.title as book_title', 's.name as student_name', 's.class_name', 's.roll_number as roll')->first();
        });
        return response()->json(['loan' => $loan], 201);
    }

    public function returnLoan(Request $request, int $loan): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        abort_unless(in_array($request->user()->role, ['school_admin', 'teacher'], true), 403, 'Only school administrators and teachers can record book returns.');
        $returned = DB::transaction(function () use ($loan, $schoolId, $request) {
            $record = DB::table('library_loans')->where('school_id', $schoolId)->where('id', $loan)->lockForUpdate()->first();
            abort_unless($record, 404, 'Loan record not found.');
            abort_if($record->returned_on, 409, 'This book has already been returned.');
            DB::table('library_loans')->where('id', $record->id)->update(['returned_on' => now($request->user()->school->timezone ?: config('app.timezone'))->toDateString(), 'updated_at' => now()]);
            DB::table('library_books')->where('school_id', $schoolId)->where('id', $record->book_id)->increment('copies_available');
            return DB::table('library_loans')->where('id', $record->id)->first();
        });
        return response()->json(['loan' => $returned]);
    }
}
