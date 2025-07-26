<?php

namespace App\Http\Controllers;

use App\Http\Resources\MedicineResource;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\ScientificName;
use Faker\Provider\Medical;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class MedicineController extends Controller
{
    // get medicine only that has non expired batches => get batches non expired 
    public function getAllMedicine()
    {

        $medicines = Medicine::whereHas(
            'batches',
            fn($batch) => $batch->where('expiration_date', '>', now()->today())
        )->with(['batches'
        => fn($batch) => $batch->where('expiration_date', '>', now()->today())])
            ->orderBy('trade_name')
            ->get(); // 2025-7-20 > 2025-7-19 : true

        // $medicines = Medicine::with(['batches' => fn($query) => $query->where('expiration_date', '>', now())])
        //     ->orderBy('trade_name')
        //     ->get(); // bring all medicines that has batches , if medicine no have batches [] , 
        // if medicine has expired  batches []
        // if medicine has non expired batches bring medicine with batches


        if ($medicines->isEmpty()) {
            return response()->json([
                'message' => 'there are no medicines (non-expired date) in store!'
            ]);
        }


        $medicine = MedicineResource::collection($medicines);
        return response()->json([
            'message' => 'medicines with batches (non-expired date) retrieved successfully ordered by alphabetic trade_name',
            'medicine' => $medicine,
        ]);
    }

    public function showSpecificMedicine($value)
    {
        $medicine = Medicine::where('barcode', $value)
            ->orWhere('id', $value)->with(['batches' => fn($b)=> $b->where('disabled' , false)
            ->orderByDesc('expiration_date')
            ])->first(); // object (eloquent model)
        if (!$medicine) {
            return response()->json([
                'message' => 'no medicine found ! , please send ID or barcode correctly',
            ]);
        }

        $expired = $medicine->batches()->where('disabled', false)->where('expiration_date', '<', now())
            ->get(); // collection 
        $resource = new MedicineResource($medicine);
        $resource->includeMoreInfo = true;
        return response()->json([
            'message' =>  $expired->isNotEmpty() ?
                'medicine retrieved successfully and ' . $expired->count() . ' batch(es) of this medicine is expired-date ' :
                'medicine retrieved successfully',

            'medicine' => $resource,

        ]);
    }
    //____________________________________________________________________________________________________________________________

    public function searchForMedicine(Request $request)
    {
        $medicines = Medicine::with(['scientificName', 'batches' => fn($batch) => $batch->orderByDesc('expiration_date')
        ->where('disabled' , false)]);

        $search = trim($request->query('search'));
        if (!$search) {
            return response()->json([
                'message' => 'Please provide barcode or any character from trade_name , scientific_name or manufacturer_name '
            ]);
        }

        $medicines->where(function ($query) use ($search) {
            $query->where('barcode', $search)
                ->orWhere('trade_name', 'LIKE', "%$search%")
                ->orWhere('manufacturer_name', 'LIKE', "%$search%")
                ->orWhereHas(
                    'scientificName',
                    fn($q) => $q->where('name', 'LIKE', "%$search%")->orderBy('name')
                );
        })->orderBy('trade_name');
        // ->get();

        $medicines = $medicines->get();

        if ($medicines->isEmpty()) {
            return response()->json([
                'message' => 'no medicine matching for the search key ! '
            ]);
        }
        // $expired = collect();
        // foreach ($medicines as $medicine) {
        //     $expiredBatches = $medicine->batches->filter(fn($batch) => $batch->expiration_date < now());
        //     $expired = $expired->merge($expiredBatches);
        // }

        // $expired = $medicines->flatMap(function ($medicine) {
        //     return $medicine->batches->filter(fn($b) => $b->expiration_date < now());
        // });


        $expired = $medicines->flatMap(function ($medicine) {
            return $medicine->batches->filter(
                fn($batch) => $batch->expiration_date <= now()
            );
        });

        $message = 'searched medicines retrieved successfully';
        return response()->json([
            'message' => $expired->isNotEmpty() ?
                $message . ' and ' . $expired->count() . ' batch(es) of medicines are expired-date' :
                $message,
            'medicines' => MedicineResource::collection($medicines)

        ]);
    }
    // expiration
    public function showAlternativeMedicines($value)
    {
        $medicine = Medicine::with(['scientificName', 'batches'])->where('id', $value)
            ->orWhere('barcode', $value)->first();
        if (!$medicine) {
            return response()->json([
                'message' => 'there are no ID or barcode matched with any medicine ,make sure you are sending ID or Barcode correctly ',
            ]);
        }
        $scientificName = $medicine->scientificName;
        if (!$scientificName) {
            return response()->json([
                'message' => 'there is no scientificName for this medicine',
            ]);
        }
        $alternatives = $scientificName->medicines()->where('id', '!=', $medicine->id)
            ->with(['batches' => fn($b) => $b->where('disabled', false)->orderByDesc('expiration_date')
            ])->get();
            

        $expired = $alternatives->flatMap(function ($alternative) {
            return $alternative->batches->filter(fn($batch) => $batch->expiration_date <= now());
        });
        $message = 'alternative medicines retrieved successfully';
        if ($alternatives->isNotEmpty()) {
            return response()->json([
                'message' => $expired->isNotEmpty() ?
                    $message . ' and ' . $expired->count() . ' batch(es) of alternative medicines are expired-date' :
                    $message,
                '$alternative' => MedicineResource::collection($alternatives)
            ]);
        } else {
            return response()->json(['message' => 'there are no alternative medicines found for the medicine you provided ']);
        }
    }

    public function editMedicine($value, Request $request)
    {
        $medicine = Medicine::with(['scientificName'])->where('id', $value)
            ->orWhere('barcode', $value)
            ->with(['batches' => fn($b) => $b->where('disabled', false)])
            ->first();
        if (!$medicine) {
            return response()->json([
                'message' => 'there are no ID or barcode matched with any medicine ,make sure you are sending ID or Barcode correctly ',
            ]);
        }

        $validator = Validator::make($request->all(), [
            'scientific_name' => [
                'sometimes',
                'nullable',
                'string',
                'min:3',
                'max:50',
            ],
            'scientific_warning' => [
                'sometimes',
                'nullable',
                'min:3',
                'max:250',
            ],
            'trade_name' => [
                'sometimes',
                'nullable',
                'string',
                'min:3',
                'max:50',
            ],
            'manufacturer_name' => [
                'sometimes',
                'nullable',
                'string',
                'min:3',
                'max:50',
            ],
            'type' => [
                'sometimes',
                'nullable',
                'string',
                'in:tablet,syrup,injection,ointment,cream,drops'
            ],
            'dose' => [
                'sometimes',
                'nullable',
                'string',
                'max:50'
            ],
            'selling_price' => [
                'sometimes',
                'nullable',
                'numeric',
                'gt:0',
                'max:1000',
                'regex:/^\d+(\.\d{1,2})?$/'
            ]
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'invalid input',
                'errors' => $validator->errors(),
            ], 422);
        }
        $validated = $validator->validated();

        $scientificName = $medicine->scientificName;
        $scientificNameChanged = false;
        if (isset($validated['scientific_name'])) {
            $scientificName->name = $validated['scientific_name'];
            unset($validated['scientific_name']); // unset to not set this filed to medicine validated to check if is dirty
        }
        if (isset($validated['scientific_warning'])) {
            $scientificName->warnings = $validated['scientific_warning'];
            unset($validated['scientific_warning']);
        }
        if ($scientificName->isDirty()) {
            $scientificName->save();
            $scientificNameChanged = true;
        }
        $medicineChanged = collect($validated)->filter(fn($value) => !is_null($value))->toArray(); // to not send null value to fill()

        $medicine->fill($medicineChanged);
        if (!$medicine->isDirty() && !$scientificNameChanged) { // if medicine not changed and scientific name not changed
            return response()->json([
                'message' => 'no changes were made , send different values to update'
            ]);
        }

        $medicine->save();
        $formattedMedicine = [
            'scientific_name' => [
                'id' => $scientificName->id,
                'name' => $scientificName->name,
                'warnings' => $scientificName->warnings,
            ],
            'medicine' => [
                'id' => $medicine->id,
                'barcode' => $medicine->barcode,
                'trade_name' => $medicine->trade_name,
                'manufacturer_name' => $medicine->manufacturer_name,
                'type' => $medicine->type,
                'dose' => $medicine->dose,
                'selling_price' => $medicine->selling_price,
                'quantity' => $medicine->quantity
            ]
        ];

        return response()->json([
            'message' => 'medicine updated successfully ',
            'medicine updated' => $formattedMedicine
        ]);
    }

    // get medicine that only have expired batches and load only those expired batches
    public function expiredMedicinesArchive()
    {
        // $medicines = Medicine::with(['scientificName' , 'batches'])->get();


        // $a = $medicines->flatMap(function($medicine){
        //     return $medicine->batches->filter( fn($batch)=> $batch->expiration_date <= now() ) ;
        // });

        //        $medicines = Medicine::with(['batches' => function ($query) {
        //     $query->where('expiration_date', '<=', now());
        // }, 'scientificName'])->get();

        $medicines = Medicine::query();
        if (!$medicines) {
            return response()->json([
                'message' => 'there are no medicine found !'
            ], 404);
        }
        $onlyExpiredBatches = $medicines
            ->whereHas('batches', fn($b) => $b->where('expiration_date', '<=', now())->where('disabled', false))
            ->with(['batches' => fn($b) => $b->where('expiration_date', '<=', now())->where('disabled', false)])
            ->get();
        if ($onlyExpiredBatches->isEmpty()) {
            return response()->json([
                'message' => 'Archive is empty , there are no expired batches found ! '
            ], 404);
        }

        $message = 'medicine expired batches retrieved successfully';
        $totalExpiredBatches = $onlyExpiredBatches->sum(fn($medicine) => $medicine->batches->count());
        return response()->json(
            [
                'message' => $message . 'and batches expired batches count = ' . $totalExpiredBatches,
                'expired_batches' =>  MedicineResource::collection($onlyExpiredBatches)
            ]
        );
    }

    public function deleteExpiredDateBatch($id)
    {
        $batch = Batch::with('medicine')->where('disabled', false)
            ->find($id);
        if (!$batch) {
            return response()->json([
                'message' => 'batch not found or is already deleted!'
            ]);
        }

        if ($batch->expiration_date > now()) {
            // 2025-7-23 > 2025-7-23
            Log::warning('Tried to delete non-expired batch', [
                'batch_id' => $batch->id,
                'expiration_date' => $batch->expiration_date,
            ]);
            return response()->json([
                'message' => 'you cannot delete (non-expired) batch !'
            ]);
        }

        $batch->disabled = true;
        $batch->save();
        
        return response()->json([
            'message' => 'batch has been deleted successfully',
        ]);
    }
}
