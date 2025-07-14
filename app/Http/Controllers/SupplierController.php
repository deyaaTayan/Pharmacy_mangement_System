<?php

namespace App\Http\Controllers;

use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    
    public function create(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'min:3', 'max:50', 'unique:suppliers,name'],
            'phone' => ['required', 'string', 'regex:/^(09[0-9]{8}|\+[1-9][0-9]{7,14})$/', 'unique:suppliers,phone'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'invalid inputs',
                'errors' => $validator->errors()
            ], 422);
        }
        $supplier = Supplier::create($request->only(['name', 'phone', 'address']));

        return response()->json([
            'message' => 'Supplier has been created successfully',
            'supplier' => new SupplierResource($supplier),
            // 'created_by' => $request->user()->username 
        ], 201);
    }


    public function update(Request $request, $id)
    {

        $supplier = Supplier::where('id', $id)->where('disabled', false)->first();

        if (!$supplier) {
            return response()->json(['message' => 'supplier not found!'], 404);
        }
        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'string', 'min:3', 'max:50', Rule::unique('suppliers', 'name')->ignore($id)],
            'phone' => [
                'sometimes',
                'string',
                'regex:/^(09[0-9]{8}|\+[1-9][0-9]{7,14})$/',
                Rule::unique('suppliers', 'phone')->ignore($id)
            ],

            'address' => ['sometimes', 'string', 'min:3', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'invalid inputs',
                'errors' => $validator->errors()
            ], 422);
        }

        $validated = $validator->validated();

        $newData = [];

        if (isset($validated['name']) && $validated['name'] != $supplier->name) {
            $newData['name'] = $validated['name'];
        }
        if (isset($validated['phone']) && $validated['phone'] != $supplier->phone) {
            $newData['phone'] = $validated['phone'];
        }
        if (isset($validated['address']) && $validated['address'] != $supplier->address) {
            $newData['address'] = $validated['address'];
        }

        if (empty($newData)) {
            return response()->json(['message' => 'no changes were made']);
        }

        $supplier->update($newData);

        return response()->json([
            'message' => 'Supplier has been updated successfully',
            'supplier' => new SupplierResource($supplier),
            // 'created_by' => $request->user()->username 
        ], 200);
    }


    public function getAllSuppliers()
    {
        $suppliers = Supplier::where('disabled', false)->get();
        if ($suppliers->count() === 0) {
            return response()->json(['no suppliers found !'], 404);
        }

        return SupplierResource::collection($suppliers);
    }


    public function deleteSupplier(Request $request, $id)
    {
        $supplier = Supplier::where('id', $id)->where('disabled', false)->first();
        if (!$supplier) {
            return response()->json(['message' => 'supplier not found!'], 404);
        }

        $supplier->disabled = true;
        $supplier->save();

        return response()->json([
            'message' => "The supplier {$supplier->username} has been deleted successfully "
        ], 200);
    }


    public function searchForSuppliers(Request $request)
    {
        $suppliers = Supplier::where('disabled', false);

        if ($request->filled('search')) {
            $searchKey = trim($request->search);


            $suppliers->where(function ($q) use ($searchKey) {
                $q->where('name', 'LIKE',  "%$searchKey%")
                    ->orWhere('phone', 'LIKE', "%$searchKey%")
                    ->orWhere('address', 'LIKE', "%$searchKey%");
            });
        }

        $results = $suppliers->get();
        if ($results->isEmpty()) {
            return response()->json([
                'message' => 'no suppliers found'
            ], 404);
        }

        return SupplierResource::collection($results);
    }
}
