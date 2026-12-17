<?php

namespace App\Http\Controllers;

use App\Models\Warehouse;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class WarehouseController
{
    public function index()
    {
        return Warehouse::with(['branch', 'status'])
            ->where('warehouse_status_id', '!=', 0)
            ->orderBy('warehouse_status_id', 'asc')
            ->orderBy('name')
            ->get();
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'warehouse_code' => 'required|string|max:50|unique:warehouses,warehouse_code',
            'name_th' => 'required|string|max:255',
            'name_en' => 'nullable|string|max:255',
            'address_th' => 'nullable|string',
            'address_en' => 'nullable|string',
            'phone_number' => 'nullable|string|max:20',
            'email' => 'bail|nullable|string|max:100|not_regex:/[\r\n]/|email',
            'is_active' => 'boolean',
            'is_main_warehouse' => 'boolean',
            'description' => 'nullable|string',
            'contact_name' => 'nullable|string|max:100',
            'contact_email' => 'bail|nullable|string|max:100|not_regex:/[\r\n]/|email',
            'contact_mobile' => 'nullable|string|max:20',
        ]);

        $warehouse = Warehouse::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Warehouse created successfully!',
            'warehouse' => $warehouse->load('branch')
        ], 201);
    }

    public function show(Warehouse $warehouse)
    {
        return response()->json([
            'success' => true,
            'warehouse' => $warehouse->load('branch')
        ]);
    }

    public function update(Request $request, Warehouse $warehouse)
    {
        $validated = $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'warehouse_code' => 'required|string|max:50|unique:warehouses,warehouse_code,' . $warehouse->id,
            'name_th' => 'required|string|max:255',
            'name_en' => 'nullable|string|max:255',
            'address_th' => 'nullable|string',
            'address_en' => 'nullable|string',
            'phone_number' => 'nullable|string|max:20',
            'email' => 'bail|nullable|string|max:100|not_regex:/[\r\n]/|email',
            'is_active' => 'boolean',
            'is_main_warehouse' => 'boolean',
            'description' => 'nullable|string',
            'contact_name' => 'nullable|string|max:100',
            'contact_email' => 'bail|nullable|string|max:100|not_regex:/[\r\n]/|email',
            'contact_mobile' => 'nullable|string|max:20',
        ]);

        $warehouse->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Warehouse updated successfully!',
            'warehouse' => $warehouse->load('branch')
        ]);
    }

    public function destroy(Warehouse $warehouse)
    {
        try {
            $warehouse->update(['warehouse_status_id' => 0]);
        } catch (QueryException $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete warehouse. Please try again.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Warehouse deleted successfully!'
        ]);
    }
}
