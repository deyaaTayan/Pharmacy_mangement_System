<?php

namespace App\Http\Controllers;

use App\DateRange;
use App\Http\Requests\addBatchesToPurchaseInvoiceRequest;
use App\Http\Requests\CreatePurchaseInvoiceRequest;
use App\Http\Requests\editBatchesInPurchaseInvoiceequest;
use App\Http\Requests\EditBatchesInPurchaseInvoiceRequest;
use App\Http\Requests\EditPurchaseInvoiceRequest;
use App\Http\Resources\PurchaseInvoiceResource;
use App\Http\Resources\PurchaseInvoiveResource;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\PurchaseInvoice;
use App\Models\ScientificName;
use Carbon\Carbon;
use Exception;
use Faker\Provider\Medical;
use Illuminate\Auth\Events\Validated;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseInvoiceController extends Controller
{
    // public function checkIfTradeNameIsUnique($validated)
    // {
    //     $tradeNames = [];
    //     foreach ($validated['batches'] as $batchData) {
    //         if (!empty($batchData['medicine']['trade_name'])) {
    //             $tradeName = $batchData['medicine']['trade_name'];
    //             if (in_array($tradeName, $tradeNames)) {
    //                 return false;
    //             }
    //             $tradeNames[] = $tradeName;
    //         }
    //     }
    //     return true;
    // }

    public function checkIfTradeNameAndDoseAreDuplicate($validated)
    {
        $tradeNameAndDose = [];
        foreach ($validated['batches'] as $batchData) {

            if (!empty($batchData['medicine']['trade_name']) &&  !empty($batchData['medicine']['dose'])) {
                // check duplicate in the request
                $key = $batchData['medicine']['trade_name'] . '|' . $batchData['medicine']['dose'];
                if (in_array($key, $tradeNameAndDose)) {
                    return [
                        'duplicate' => true,
                        'message' => 'trade name and dose must to be unique in the request !'
                    ];
                }
                $tradeNameAndDose[] = $key;

                // check duplicate in dataBase
                $duplicate = Medicine::where('trade_name', $batchData['medicine']['trade_name'])
                    ->where('dose', $batchData['medicine']['dose'])->exists();
                if ($duplicate) {
                    return [
                        'duplicate' => true,
                        'message' => 'trade name and dose are already exists !',
                    ];
                }
            }
        }
        return ['duplicate' => false];
    }

    public function checkIfBatchDataAreDuplicate($validated, $purchaseInvoice)
    {
        $barcodeAndBatch = [];
        foreach ($validated['batches'] as $batchData) {
            if (!empty($batchData['expiration_date']) && !empty($batchData['medicine']['barcode'])) {
                // check duplicate in the request
                $key = $batchData['medicine']['barcode'] . '|' . $batchData['expiration_date'];
                if (in_array($key, $barcodeAndBatch)) {
                    return [
                        'duplicate' => true,
                        'message' => 'medicine and bathes are duplicate in the same request (invoice) , you cannot add same medicine with the same batch , send another barcode or another expiration_date'
                    ];
                }
                $barcodeAndBatch[] = $key;
                // check duplicate in the dataBase
                $duplicate = Batch::where('expiration_date', $batchData['expiration_date'])
                    ->where('purchase_invoice_id', $purchaseInvoice->id)
                    ->whereHas('medicine', fn($medicine) => $medicine->where('barcode', $batchData['medicine']['barcode']))
                    ->exists();
                if ($duplicate) {
                    return [
                        'duplicate' => true,
                        'message' => 'medicine and bathes are duplicate in the the same invoice , you cannot add same medicine with the same batch . send another barcode or another expiration_date'
                    ];
                }
            }
        }
        return ['duplicate' => false];
    }


    public function generateInvoiceAndBatchNumber($model, $string)
    {
        $date = now()->format('YmdH');
        $count = $model::whereDate('created_at', now()->toDateString())->count();

        $number = $count % 100;
        $sequence = str_pad($number, 2, '0', STR_PAD_LEFT);
        return $string . '_' . Auth::user()->id  . '_' . $date . '_' . $sequence;
    }

    // __________________________________________________________________________________________________________//

    // if barcode not exist the another fields must be required .
    public function checkIfBarcodeExist($validated)
    {
        foreach ($validated['batches'] as $batch) {
            $barcode = $batch['medicine']['barcode'];
            $exists = Medicine::where('barcode', $barcode)->exists();
            if (!$exists) {
                $requiredFields = [

                    'trade_name' => $batch['medicine']['trade_name'] ?? null,
                    'manufacturer_name' => $batch['medicine']['manufacturer_name'] ?? null,
                    'type' => $batch['medicine']['type'] ?? null,
                    'dose' => $batch['medicine']['dose'] ?? null,
                ];

                $scID = $batch['medicine']['scientific_name_id'] ?? null;
                $scName = $batch['medicine']['scientific_name']['name'] ?? null;
                if (empty($scID) && empty($scName)) {
                    throw ValidationException::withMessages([
                        'batches' => ["Barcode {$barcode} does not exist, so ID or name of scientific name  and all medicine info are required "]
                    ]);
                }

                foreach ($requiredFields as $key => $value) {
                    if (empty($value)) {
                        throw ValidationException::withMessages([
                            'batches' => ["Barcode {$barcode} does not exist, so {$key} and all medicine info are required "]
                        ]);
                    }
                }
            }
        }
    }


    public function createPurchaseInvoice(CreatePurchaseInvoiceRequest $request)
    {
        $validated = $request->validated();

        // if barcode not exist the another fields must be required .
        $this->checkIfBarcodeExist($validated);


        $duplicate = $this->checkIfTradeNameAndDoseAreDuplicate($validated);
        if ($duplicate['duplicate']) {
            return response()->json([
                'message' => $duplicate['message']
            ], 422);
        }


        $transaction = DB::transaction(function () use ($request, $validated) {
            // create invoice 
            do {

                $invoiceNumber  = $this->generateInvoiceAndBatchNumber(PurchaseInvoice::class, 'PUR_INV');
            } while (PurchaseInvoice::where('invoice_number', $invoiceNumber)->exists());

            $purchaseInvoice = PurchaseInvoice::create([
                'user_id' => $request->user()->id,
                'supplier_id' => $validated['supplier_id'],
                'date' => now(),
                'invoice_number' => $invoiceNumber,
                'total_price' => 0,
            ]);


            foreach ($validated['batches'] as $batchData) {
                //  if medicine exists :
                $barcode = $batchData['medicine']['barcode'];

                $medicine = Medicine::where('barcode', $barcode)->first();
                //  if medicine exists :
                if ($medicine) {
                    $medicine->selling_price = $batchData['purchase_price'] * 1.1;
                    $medicine->save();
                }

                // if medicine not exists :
                else {
                    // if scientific name exists
                    if (!empty($batchData['medicine']['scientific_name_id'])) {
                        $scientificName = ScientificName::find($batchData['medicine']['scientific_name_id']);
                        // if scientific name not exists 
                    } else {

                        if (filled($batchData['medicine']['scientific_name']['name'])) {
                            $name = $batchData['medicine']['scientific_name']['name'];
                            $warnings = $batchData['medicine']['scientific_name']['warnings'];
                            $scientificName = ScientificName::firstOrCreate(
                                ['name' => $name],
                                ['warnings' => $warnings ?? null]
                            );
                        }
                    }
                    // create new medicine
                    if (filled($batchData['medicine']['trade_name'])) {

                        $barcode = $batchData['medicine']['barcode'];
                        $medicine = Medicine::create([
                            'scientific_name_id' => $scientificName->id,
                            'trade_name' => $batchData['medicine']['trade_name'],
                            'manufacturer_name' => $batchData['medicine']['manufacturer_name'],
                            'selling_price' => $batchData['purchase_price'] * 1.1,
                            'barcode' => $barcode,
                            'type' => $batchData['medicine']['type'],
                            'dose' => $batchData['medicine']['dose'],
                            'quantity' =>  0
                        ]);
                    }
                }
                // create batch :
                if (filled($batchData['expiration_date'])) {
                    $batchNumber = $this->generateInvoiceAndBatchNumber(Batch::class, 'BH');
                    $batch = Batch::create([
                        'medicine_id' => $medicine->id,
                        'purchase_invoice_id' => $purchaseInvoice->id,
                        'batch_number' =>  $batchNumber,
                        'expiration_date' => $batchData['expiration_date'],
                        'quantity' => $batchData['quantity'],
                        'purchase_price' => $batchData['purchase_price'],
                    ]);
                }
                $quantityOfMedicine = $medicine->batches->filter(fn($batch) => $batch->expiration_date > now()
                    && $batch->disabled == false)->sum('quantity');
                $medicine->quantity = $quantityOfMedicine;
                $medicine->save();
            }
            $totalPrice = collect($validated['batches'])->sum(
                fn($b) => $b['purchase_price'] * $b['quantity']
            );
            $purchaseInvoice->total_price = $totalPrice;
            $purchaseInvoice->save();

            return $purchaseInvoice->load(['batches.medicine', 'user']); // user
        });

        return response()->json([
            'message' => 'purchase invoices has been created successfully',
            'purchase invoices' => new PurchaseInvoiceResource($transaction)
        ], 200);
    }

    // __________________________________________________________________________________________________________//


    public function showAllPurchaseInvoices()
    {
        $purchaseInvoices = PurchaseInvoice::with('batches.medicine')->orderBy('created_at', 'desc')
            ->get();
        if ($purchaseInvoices->isEmpty()) {
            return response()->json([
                'message' => 'No purchase invoices have been created yet !',
            ], 404);
        }
        return response()->json([
            'message' => 'purchase invoices retrieved successfully ordered by latest',
            'the count of purchase_invoices :' => $purchaseInvoices->count(),
            'purchase_invoices' => PurchaseInvoiceResource::collection($purchaseInvoices),
        ], 200);
    }

    // __________________________________________________________________________________________________________//

    // to show invoice by ID or invoice_number
    public function showSpecificPurchaseInvoiceDetails($value)
    {
        $purchaseInvoice = PurchaseInvoice::where('id', $value)->orWhere('invoice_number', $value)
            ->with('batches.medicine')->first();
        if (!$purchaseInvoice) {
            return response()->json([
                'message' => 'Purchase invoice not found. make sure that your are sending id or invoice_number correctly',
            ], 404);
        }

        $formattedInvoice = [

            'invoice_details' => [
                'id' => $purchaseInvoice->id,
                'user' => $purchaseInvoice->user->username,
                'supplier' => $purchaseInvoice->supplier->name,
                'invoice_number' => $purchaseInvoice->invoice_number,
                'date' => $purchaseInvoice->date,
                'total_price' => $purchaseInvoice->total_price,

                'medicine_details' => $purchaseInvoice->batches->map(function ($batch) {
                    return [
                        'medicine_id' => $batch->medicine->id,
                        'scientific_name' => $batch->medicine->scientificName->name,
                        'barcode' => $batch->medicine->barcode,
                        'trade_name' => $batch->medicine->trade_name,
                        'manufacturer_name' => $batch->medicine->manufacturer_name,
                        'type' => $batch->medicine->type,
                        'dose' => $batch->medicine->dose,
                        'batch_id' => $batch->id,
                        'batch_number' => $batch->batch_number,
                        'quantity' => $batch->quantity,
                        'purchase_price' => $batch->purchase_price,
                        'expiration_date' => $batch->expiration_date,
                    ];
                })
            ]
        ];

        return response()->json([
            'message' => 'Purchase invoice retrieved successfully.',
            'purchase_invoice' => $formattedInvoice,
        ], 200);
    }


    // __________________________________________________________________________________________________________//

    // by sending id or invoice number
    // delete invoice => update medicine quantity , update selling price by bring  the lase batch added price * 1.1
    public function deleteAnInvoice(Request $request, $value)
    {
        $purchaseInvoice = PurchaseInvoice::with('batches.medicine')->where('id', $value)->orWhere('invoice_number', $value)->first();
        if (!$purchaseInvoice) {
            return response()->json([
                'message' => 'Purchase invoice not found. make sure that your are sending id or invoice_number correctly',
            ], 404);
        }
        try {
            DB::transaction(function () use ($purchaseInvoice) {


                $purchaseInvoice->batches->each(function ($batch) {
                    $medicine = $batch->medicine;

                    if ($batch->saleInvoiceItems()->exists()) {
                        throw new Exception("Not allowed to delete an invoice that has batches associated with sale record");
                    } // 409 conflict
                    $latestBatchOfMedicine = null;
                    if ($medicine) {
                        $batch->medicine->quantity =  max(0, $medicine->quantity - $batch->quantity);
                        $batch->medicine->save();
                        $batch->delete();

                        $latestBatchOfMedicine = Batch::where('medicine_id', $medicine->id)->where('id', '!=', $batch->id)->latest()->first();
                    }


                    if ($latestBatchOfMedicine) {

                        $medicine->selling_price = $latestBatchOfMedicine->purchase_price * 1.1;
                    }
                    $medicine->save();
                });

                $purchaseInvoice->delete();
            });

            return response()->json([
                'message' => 'purchase_invoice and associated batches have been deleted successfully , and the medicines quantity have been updated',
            ], 200);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 400);
        }
    }


    // __________________________________________________________________________________________________________//
    // edit supplier id only

    public function editPurchaseInvoice(Request $request, $value)
    {

        $purchaseInvoice = PurchaseInvoice::with('batches.medicine')->where('id', $value)
            ->orWhere('invoice_number', $value)
            ->first();

        if (!$purchaseInvoice) {
            return response()->json([
                'message' => 'Purchase invoice not found. make sure that your are sending id or invoice_number correctly'
            ], 404);
        }

        $validator = Validator::make(
            $request->all(),
            [
                'supplier_id' => ['sometimes', 'integer', 'exists:suppliers,id'],
            ],
            [
                'supplier_id.exists' =>  'supplier not exist.'
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Invalid input',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        if (isset($validated['supplier_id'])) {
            if ($purchaseInvoice->supplier_id == $validated['supplier_id']) {
                return response()->json([
                    'message' => 'No changes were made.',
                ], 422);
            }

            $purchaseInvoice->supplier_id = $validated['supplier_id'];
            $purchaseInvoice->user_id = $request->user()->id;
            $purchaseInvoice->save();

            return response()->json([
                'message' => 'Purchase invoice updated successfully.',
                'purchase_invoice' => new PurchaseInvoiceResource($purchaseInvoice),
            ], 200);
        }

        return response()->json([
            'message' => 'No fields were provided for update.',
        ], 422);
    }

    // __________________________________________________________________________________________________________//




    public function addBatchesToPurchaseInvoice($value, addBatchesToPurchaseInvoiceRequest $request)


    {
        $purchaseInvoice = PurchaseInvoice::where('id', $value)
            ->orWhere('invoice_number', $value)->with('batches.medicine')->first();

        if (!$purchaseInvoice) {
            return response()->json([
                'message' => 'Purchase invoice not found. make sure that your are sending id or invoice_number correctly'
            ], 404);
        }
        $validated = $request->validated();

        $this->checkIfBarcodeExist($validated);


        $duplicateName = $this->checkIfTradeNameAndDoseAreDuplicate($validated);
        if ($duplicateName['duplicate']) {
            return response()->json([
                'message' => $duplicateName['message']
            ], 422);
        }

        $duplicateBatch = $this->checkIfBatchDataAreDuplicate($validated, $purchaseInvoice);
        if ($duplicateBatch['duplicate']) {
            return response()->json([
                'message' => $duplicateBatch['message']
            ], 422);
        }




        $transaction = DB::transaction(function () use ($validated, $purchaseInvoice) {

            foreach ($validated['batches'] as $batchData) {
                // if medicine exists :
                $medicine = Medicine::where('barcode', $batchData['medicine']['barcode'])->first();
                if ($medicine) {
                    $medicine->selling_price = $batchData['purchase_price'] * 1.1;
                    $medicine->save();
                } else {
                    // if medicine not exists :
                    // and if scientific name exists :
                    if (!empty($batchData['medicine']['scientific_name_id'])) {
                        $scientificName = ScientificName::find($batchData['medicine']['scientific_name_id']);
                    }
                    // if scientific name not exists :
                    else {
                        if (filled($batchData['medicine']['scientific_name']['name'])) {
                            $scientificName = ScientificName::firstOrCreate(
                                [
                                    'name' => $batchData['medicine']['scientific_name']['name']
                                ],
                                [
                                    'warnings' => $batchData['medicine']['scientific_name']['warnings'] ?? null
                                ]
                            );
                        }
                    }
                    // else of if medicine not exists => create new medicine :
                    if (filled($batchData['medicine']['trade_name'])) {

                        $barcode = $batchData['medicine']['barcode'];

                        $medicine = Medicine::create([
                            'scientific_name_id' => $scientificName->id,
                            'trade_name' => $batchData['medicine']['trade_name'],
                            'manufacturer_name' => $batchData['medicine']['manufacturer_name'],
                            'selling_price' => $batchData['purchase_price'] * 1.1,
                            'barcode' => $barcode,
                            'type' => $batchData['medicine']['type'],
                            'dose' => $batchData['medicine']['dose'],
                            'quantity' => 0
                        ]);
                    }
                }
                if (filled($batchData['expiration_date'])) {

                    $batch = Batch::create([
                        'medicine_id' => $medicine->id,
                        'purchase_invoice_id' => $purchaseInvoice->id,
                        'batch_number' => $this->generateInvoiceAndBatchNumber(Batch::class, 'BH'),
                        'expiration_date' => $batchData['expiration_date'],
                        'quantity' => $batchData['quantity'],
                        'purchase_price' => $batchData['purchase_price'],
                    ]);
                }

                $medicine->quantity =  $medicine->batches->filter(
                    fn($batch) =>
                    $batch->expiration_date > now() && $batch->disabled == false
                )->sum('quantity');

                $medicine->save();
            }

            $oldTotalPriceOfInvoice = $purchaseInvoice->total_price;

            $newTotalPriceOfInvoice = collect($validated['batches'])->sum(
                fn($batch) => $batch['quantity'] * $batch['purchase_price']
            );

            $purchaseInvoice->total_price = $oldTotalPriceOfInvoice + $newTotalPriceOfInvoice;
            $purchaseInvoice->user_id = Auth::user()->id;
            $purchaseInvoice->save();
            $purchaseInvoice->refresh();
            return $purchaseInvoice;
        }); // close bracket of transaction 

        return response()->json([
            'message' => 'batches have been added and the purchase_invoice has been updated successfully ',
            'purchase_invoice' => new PurchaseInvoiceResource($transaction)
        ], 200);
    
    }

    // __________________________________________________________________________________________________________//

    public function deleteBathesFromInvoice($value, Request $request)
    {
        $purchaseInvoice = PurchaseInvoice::with('batches.medicine')->where('id', $value)->orWhere('invoice_number', $value)
            ->first();

        if (!$purchaseInvoice) {
            return response()->json([
                'message' => 'Purchase invoice not found. make sure that your are sending id or invoice_number correctly'
            ], 404);
        }

        if (!$purchaseInvoice->batches()->exists()) {
            return response()->json([
                'message' => 'there are no batches in this invoice'
            ], 404);
        }

        $validator = Validator::make(
            $request->all(),
            [
                'batches_id' => ['required', 'array', 'min:1'],
                'batches_id.*' => ['integer', 'exists:batches,id'],

            ],
            [
                'batches_id' => 'You must provide at least one item ID to delete.',
                'batches_id.*.exists' => 'One or more of the sale invoice items does not exist.'
            ]

        );

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Invalid input',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();
        try {
            $transaction = DB::transaction(function () use ($validated, $purchaseInvoice) {
                foreach ($validated['batches_id'] as $batchID) {
                    $batch = $purchaseInvoice->batches()->where('id', $batchID)->first();
                    if (!$batch) {
                        throw new Exception('the batch ID ' . $batchID . ' not correct or not associated to this invoice');
                    }
                    if ($batch->saleInvoiceItems()->exists()) {
                        throw new Exception('the batch ID ' . $batchID . ' belong to sales invoice and not allowed to delete it');
                    }
                    $medicine = $batch->medicine;

                    $medicine->quantity = max(0, $medicine->quantity - $batch->quantity);


                    $batch->delete();

                    $lastBatchOfMedicine = Batch::where('medicine_id', $medicine->id)
                        ->latest()->first();
                    if ($lastBatchOfMedicine) {

                        $medicine->selling_price = $lastBatchOfMedicine->purchase_price * 1.1;
                    }
                    $medicine->save();
                }
                $purchaseInvoice->refresh();
                if ($purchaseInvoice->batches->isEmpty()) {
                    $purchaseInvoice->total_price = 0;

                    $purchaseInvoice->delete();
                    $purchaseInvoice->refresh();
                    // throw new Exception("you have been delete all batches from this invoice so this invoice deleted ");



                } else {
                    $purchaseInvoice->total_price = $purchaseInvoice->batches->sum(
                        fn($batch) => $batch->quantity * $batch->purchase_price
                    );
                }
                $purchaseInvoice->user_id = Auth::user()->id;
                $purchaseInvoice->save();
                $purchaseInvoice->refresh();


                return $purchaseInvoice;
            });

            if ($purchaseInvoice->batches->isEmpty()) {
                $purchaseInvoice->delete();
                return response()->json([
                    'message' => 'All batches have been deleted from the purchase_invoice and purchase_invoice now does not have any batch in it , sale_invoice deleted successfully',
                ],200);
            }

            return response()->json([
                'message' => 'batches you provide have been deleted and purchase invoice have been updated successfully',
                'purchase_invoice' => new PurchaseInvoiceResource($transaction)
            ],200);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ],400);
        }
    }

    // __________________________________________________________________________________________________________//

    public function editBatchesInPurchaseInvoice(Request $request, $value)
    {

        $purchaseInvoice = PurchaseInvoice::with(['user', 'supplier', 'batches.medicine'])
            ->where('id', $value)
            ->orWhere('invoice_number', $value)->first();

        if (!$purchaseInvoice) {
            return response()->json([
                'message' => 'Purchase invoice not found. make sure that your are sending id or invoice_number correctly',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'batches' => ['required', 'array', 'min:1'],
            'batches.*.id' => ['required', 'integer', 'exists:batches,id'],
            'batches.*.quantity' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'batches.*.purchase_price' => ['sometimes', 'numeric', 'max:1000'],
            'batches.*.expiration_date' => ['sometimes', 'date'],
        ]);




        if ($validator->fails()) {
            return response()->json([
                'message' => 'Invalid input',
                'errors' => $validator->errors(),
            ], 422);
        }


        if ($purchaseInvoice->batches->isEmpty()) {
            return response()->json([
                'message' => 'The purchase invoice does not have any batches.'
            ], 404);
        }

        $validated = $validator->validated();
        try {
            $transaction = DB::transaction(function () use ($purchaseInvoice, $validated) {
                $somethingChanged  = false;
                foreach ($validated['batches'] as $batchData) {
                    // if send id
                    $batch = $purchaseInvoice->batches()->where('id', $batchData['id'])->first();
                    if (!$batch) {

                        throw new Exception("batch ID {$batchData['id']} not belong to this invoice");
                    }

                    if ($batch->saleInvoiceItems()->exists()) {

                        throw new Exception("cannot edit this batch {$batch->batch_number} because it has sales records !");
                    }

                    $newData = [];

                    if (isset($batchData['quantity']) && $batchData['quantity'] != $batch->quantity) {
                        $newData['quantity'] = $batchData['quantity'];
                    }

                    if (isset($batchData['purchase_price']) && $batchData['purchase_price'] != $batch->purchase_price) {
                        $newData['purchase_price'] = $batchData['purchase_price'];
                    }

                    if (
                        isset($batchData['expiration_date']) &&
                        Carbon::parse($batchData['expiration_date'])->ne($batch->expiration_date)
                    ) {
                        $newData['expiration_date'] = $batchData['expiration_date'];
                    }

                    $medicine = $batch->medicine;
                    if (!empty($newData)) {
                        $batch->update($newData);

                        $medicine->quantity = $medicine->batches->filter(
                            fn($batch) => $batch->expiration_date > now() && $batch->disabled == false
                        )->sum('quantity');
                        $medicine->selling_price = $batch->purchase_price * 1.1;
                        $medicine->save();
                        $somethingChanged  = true;
                    }
                }

                if (!$somethingChanged) {

                    throw new Exception("No changes were made.");
                }
                $purchaseInvoice->refresh();

                $purchaseInvoice->total_price = $purchaseInvoice->batches->sum(
                    fn($batch) => $batch['quantity'] * $batch['purchase_price']
                );
                $purchaseInvoice->user_id = Auth::user()->id;
                $purchaseInvoice->save();

                $purchaseInvoice->refresh();

                return $purchaseInvoice;
            });


            return response()->json([
                'message' => 'Batches updated successfully.',
                'purchase_invoice' => new PurchaseInvoiceResource($transaction)
            ], 200);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 400);
        }
    }

    //_______________________________________________________________________________________________________________
    use DateRange ;

    // authorized by admin -> filter invoices by from , to or filter 
    public function showPurchaseInvoicesFilteredByDate(Request $request)
    {
        
        // dd(Carbon::now()->startOfWeek());
        $startOfWeek = now()->startOfWeek(Carbon::SATURDAY);
        $endOfWeek = $startOfWeek->copy()->addDays(6)->endOfDay();
        // dd(now()->startOfWeek());
        // dd(now()->endOfWeek());
        // dd($startOfWeek);
        // dd($endOfWeek);
        // dd(now()->startOfDay());
        // dd(now()->endOfDay());
        // $filter = str_replace(' ', '_', strtolower($request->query((string)'filter', '')));

        $filter = strtolower(str_replace(' ', '_', $request->query((string) 'filter', '')));
        $from = $request->query('from');
        $to = $request->query('to');

        $invoices = PurchaseInvoice::query();

        if ($from || $to) {


            if ($from && preg_match('/^\d{4}$/', $from)) {
                $from = $from . '-1-1';
            }

            if ($to && preg_match('/^\d{4}$/', $to)) {
                $to = $to . '-12-31';
            }

            try {
                if ($from) Carbon::parse($from);
                if ($to) Carbon::parse($to);
            } catch (Exception $e) {
                return response()->json(['message' => 'invalid date format , use only YYYY-MM-DD or YYYY'] ,422);
            }


            if ($from && $to) {
                $invoices->whereBetween('created_at', [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()]);
            } elseif ($from) {
                $invoices->where('created_at', '>=', Carbon::parse($from)->startOfDay());
            } elseif ($to) {
                $invoices->where('created_at', '<=', Carbon::parse($to)->endOfDay());
            }
        } elseif ($filter != '') {
            $matchFilterValid = match ($filter) {
                'all' => $invoices,
                'this_year' => $invoices->whereYear('created_at', now()->year),
                'this_month' => $invoices->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()]),
                'this_week' => $invoices->whereBetween('created_at', [$startOfWeek, $endOfWeek]),
                'this_day' => $invoices->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()]),
                // 'this_hour' => $invoices->whereBetween('created_at', [now()->startOfHour(), now()->endOfHour()]),
                // 'this_minute' => $invoices->whereBetween('created_at', [now()->startOfMinute(), now()->endOfMinute()]),
                default => null,
            };
        } else {
            return response()->json(['message' => 'Please provide either a valid filter or from->to dates'], 400);
        }

        if ($filter) {
            if (!$matchFilterValid) {
                return response()->json(['message' => 'invalid filter value , you can provide only this_year , this_month , this_week , this_day'],400);
            }
        }

        $invoices = $invoices->get();
        if ($invoices->isEmpty()) {
            return response()->json(['message' => 'No purchase invoices found for date you provided.'],404);
        }

        $totalPriceForAllInvoices = $invoices->sum('total_price');
        $results = PurchaseInvoiceResource::collection($invoices);
        return response()->json([
            'message' => 'purchase_invoice retrieved successfully',
            'duration' => $this->getDateRange($filter , $from , $to) ,
            'All_total_prices' => $totalPriceForAllInvoices,
            'count' => $results->count(),
            'purchase_invoices' => $results,
        ],200);
    }

    

}
