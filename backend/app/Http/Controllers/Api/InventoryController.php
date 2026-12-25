<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    private function schoolId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user && $user->school_id && in_array($user->role, ['school_admin', 'accountant'], true), 403, 'An administrator or accountant account is required.');
        abort_unless($user->school && $user->school->status === 'active' && $user->school->subscription?->isAccessible(), 403, 'School access is inactive.');
        $features = $user->school->subscription->plan?->features ?? [];
        abort_unless(
            in_array('all_modules', $features, true) || in_array('inventory', $features, true),
            403,
            'The inventory module is not included in the current subscription plan.'
        );
        return (int) $user->school_id;
    }

    public function index(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $query = DB::table('inventory_items')->where('school_id', $schoolId);
        if ($request->filled('q')) {
            $term = '%'.mb_strtolower(trim((string) $request->query('q'))).'%';
            $query->where(fn ($q) => $q->whereRaw('LOWER(item_name) LIKE ?', [$term])
                ->orWhereRaw('LOWER(COALESCE(category, \'\')) LIKE ?', [$term]));
        }
        return response()->json(['items' => $query->orderBy('item_name')->limit(500)->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        abort_unless($request->user()->role === 'school_admin', 403, 'Only a school administrator can add inventory items.');
        $data = $request->validate([
            'item_name' => ['required', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:100'],
            'quantity' => ['sometimes', 'numeric', 'min:0', 'max:1000000000'],
            'unit' => ['sometimes', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $id = DB::table('inventory_items')->insertGetId([
            'school_id' => $schoolId,
            'item_name' => trim($data['item_name']),
            'category' => isset($data['category']) ? trim($data['category']) : null,
            'quantity' => $data['quantity'] ?? 0,
            'unit' => trim($data['unit'] ?? 'piece') ?: 'piece',
            'notes' => isset($data['notes']) ? trim($data['notes']) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return response()->json(['item' => DB::table('inventory_items')->where('id', $id)->first()], 201);
    }

    public function update(Request $request, int $item): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        $existing = DB::table('inventory_items')->where('school_id', $schoolId)->where('id', $item)->first();
        abort_unless($existing, 404, 'Inventory item not found.');
        $data = $request->validate([
            'item_name' => ['sometimes', 'required', 'string', 'max:200'],
            'category' => ['sometimes', 'nullable', 'string', 'max:100'],
            'quantity' => ['sometimes', 'required', 'numeric', 'min:0', 'max:1000000000'],
            'unit' => ['sometimes', 'required', 'string', 'max:40'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        if (array_key_exists('item_name', $data)) $data['item_name'] = trim($data['item_name']);
        if (array_key_exists('category', $data) && $data['category'] !== null) $data['category'] = trim($data['category']);
        if (array_key_exists('unit', $data)) $data['unit'] = trim($data['unit']) ?: 'piece';
        if (array_key_exists('notes', $data) && $data['notes'] !== null) $data['notes'] = trim($data['notes']);
        $data['updated_at'] = now();
        DB::table('inventory_items')->where('school_id', $schoolId)->where('id', $item)->update($data);
        return response()->json(['item' => DB::table('inventory_items')->where('school_id', $schoolId)->where('id', $item)->first()]);
    }

    public function destroy(Request $request, int $item): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        abort_unless($request->user()->role === 'school_admin', 403, 'Only a school administrator can delete inventory items.');
        $deleted = DB::table('inventory_items')->where('school_id', $schoolId)->where('id', $item)->delete();
        abort_unless($deleted, 404, 'Inventory item not found.');
        return response()->json(['message' => 'Inventory item deleted.']);
    }
}
