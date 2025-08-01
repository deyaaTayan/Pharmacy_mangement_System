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
use Illuminate\Validation\Rule;
use PDO;

class MedicineController extends Controller
{
    // get all medicine without batches info
    public function getAllMedicine()
    {
        // get all medicine with non-expired batches 
        $medicines = Medicine::with([
            'batches' => fn($batch) => $batch->where('expiration_date', '>', now())
                ->where('disabled', false)
        ])
            ->orderBy('trade_name', 'asc')
            ->get();

        if ($medicines->isEmpty()) {
            return response()->json([
                'message' => 'there are no medicine in store!'
            ], 404);
        }

        return response()->json([
            'message' => 'medicines retrieved successfully ordered by alphabetic trade_name',
            'count' => $medicines->count(),
            'medicine' => MedicineResource::collection($medicines),
        ], 200);
    }
    //___________________________________________________________________________________________________________________________

    // show medicine with non-expired batches info
    public function showSpecificMedicine($value)
    {
        $medicine = Medicine::where('barcode', $value)
            ->orWhere('id', $value)
            ->with([
                'batches' => fn($b) => $b->where('disabled', false)->where('expiration_date', '>', now())
                    ->orderBy('expiration_date', 'asc')
            ])->first();

        if (!$medicine) {
            return response()->json([
                'message' => 'no medicine found ! , please send ID or barcode correctly',
            ], 404);
        }

        $expired = $medicine->batches()->where('disabled', false)->where('expiration_date', '<', now())
            ->get(); // collection 
        $resource = new MedicineResource($medicine);
        $resource->includeBatches = true;
        $resource->includeMoreInfo = true;
        return response()->json([
            'message' =>  $expired->isNotEmpty() ?
                'medicine retrieved successfully and ' . $expired->count() . ' batch(es) of this medicine is expired-date ' :
                'medicine retrieved successfully',

            'medicine' => $resource,

        ], 200);
    }
    //____________________________________________________________________________________________________________________________

    public function searchForMedicine(Request $request)
    {
        $medicines = Medicine::with(['scientificName', 'batches']);

        $search = trim($request->query('search'));
        if (!$search) {
            return response()->json([
                'message' => 'Please provide barcode or any character from trade_name , scientific_name or manufacturer_name '
            ], 400);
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
            ], 404);
        }


        $expired = $medicines->flatMap(function ($medicine) {
            return $medicine->batches->filter(
                fn($batch) => $batch->expiration_date <= now() && $batch->disabled == false
            );
        });



        $message = 'searched medicines retrieved successfully';
        return response()->json([
            'message' => $expired->isNotEmpty() ?
                $message . ' and ' . $expired->count() . ' batch(es) of medicines are expired-date' :
                $message,
            'medicine-results-count' => $medicines->count(),
            'medicines' => MedicineResource::collection($medicines)

        ], 200);
    }
    //____________________________________________________________________________________________________________________________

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
            ->with([
                'batches' => fn($b) => $b->where('disabled', false)->where('expiration_date', '>', now())
                    ->orderByDesc('expiration_date')
            ])->get();



        // to calculate number of expired batch // reload the alternative then filter expired batches
        $expired = $scientificName->medicines()->where('id', '!=', $medicine->id)
            ->with(['batches' => fn($batch) => $batch->where('disabled', false)])
            ->get()->flatMap(fn($medicine) => $medicine->batches->filter(fn($batch) => $batch->expiration_date <= now()));

        $message = 'alternative medicines retrieved successfully';
        if ($alternatives->isNotEmpty()) {
            $resource = MedicineResource::collection($alternatives);
            $resource->each(fn($alter) => $alter->includeBatches = true && $alter->includeMoreInfo = true);

            return response()->json([
                'message' => $expired->isNotEmpty() ?
                    $message . ' and ' . $expired->count() . ' batch(es) of alternative medicines are expired-date' :
                    $message,
                'alternative-count' => $alternatives->count(),
                'alternative' => $resource
            ]);
        } else {
            return response()->json(['message' => 'there are no alternative medicines found for the medicine you provided ']);
        }
    }

    //____________________________________________________________________________________________________________________________

    public function checkIfTradeNameAndDoseAreDuplicate($medicine, $validated)
    {
        return Medicine::where('id', '!=', $medicine->id)->where('trade_name', $validated['trade_name'])
            ->where('dose',  $validated['dose'])
            ->exists();
    }

    public function editMedicine($value, Request $request)
    {
        $medicine = Medicine::with([
            'scientificName',
            'batches' => fn($b) => $b->where('disabled', false)->where('expiration_date', '>', now())
        ])
            ->where('id', $value)->orWhere('barcode', $value)->first();


        if (!$medicine) {
            return response()->json([
                'message' => 'there are no ID or barcode matched with any medicine ,make sure you are sending ID or Barcode correctly ',
            ], 404);
        }


        $validator = Validator::make($request->all(), [
            'scientific_name' => [
                'sometimes',
                'nullable',
                'string',
                'min:3',
                'max:50',
                Rule::unique('scientific_names', 'name')->ignore($medicine->scientificName->id)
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
        $duplicate = $this->checkIfTradeNameAndDoseAreDuplicate($medicine, $validated);
        if ($duplicate) {
            return response()->json([
                'message' => 'Another medicine with the same trade name and dose already exists '
            ],422);
        }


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
            $duplicate = false;
            foreach (ScientificName::pluck('name') as $rName) {
                if ($scientificName->name == $rName) {
                    $duplicate = true;
                }
            }
            if ($duplicate) {
                return response()->json(['message' => 'sc dup']);
            }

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
        // $formattedMedicine = [
        //     'scientific_name' => [
        //         'id' => $scientificName->id,
        //         'name' => $scientificName->name,
        //         'warnings' => $scientificName->warnings,
        //     ],
        //     'medicine' => [
        //         'id' => $medicine->id,
        //         'barcode' => $medicine->barcode,
        //         'trade_name' => $medicine->trade_name,
        //         'manufacturer_name' => $medicine->manufacturer_name,
        //         'type' => $medicine->type,
        //         'dose' => $medicine->dose,
        //         'selling_price' => $medicine->selling_price,
        //         'quantity' => $medicine->quantity
        //     ]
        // ];

        $resource = new MedicineResource($medicine);
        $resource->includeBatches = true;
        $resource->includeMoreInfo = true;

        return response()->json([
            'message' => 'medicine updated successfully ',
            'medicine updated' => $resource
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
