<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreatePurchaseInvoiceRequest;
use App\Http\Resources\PurchaseInvoiceResource;
use App\Http\Resources\PurchaseInvoiveResource;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\PurchaseInvoice;
use App\Models\ScientificName;
use Faker\Provider\Medical;
use Illuminate\Auth\Events\Validated;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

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

    public function generateInvoiceAndBatchNumber($model , $string){
        $date = now()->format('ymd');
            $count = $model::whereDate('created_at' , now()->toDateString())->count() ;
        
        $number = $count % 100 ;
        $sequence = str_pad($number , 2 , '0' , STR_PAD_LEFT);
        return $string .'_'. $date .'_'.$sequence ; 
    }

    // __________________________________________________________________________________________________________//

    public function createPurchaseInvoice(CreatePurchaseInvoiceRequest $request)
    {
        // dd(PurchaseInvoice::count() );

        $validated = $request->validated();

        $duplicate = $this->checkIfTradeNameAndDoseAreDuplicate($validated);
        if ($duplicate['duplicate']) {
            return response()->json([
                'message' => $duplicate['message']
            ]);
        }


        $transaction = DB::transaction(function () use ($request, $validated) {
            // create invoice 
            $invoiceNumber  = $this->generateInvoiceAndBatchNumber(PurchaseInvoice::class , 'PUR_INV') ;
            $purchaseInvoice = PurchaseInvoice::create([
                'user_id' => $request->user()->id,
                'supplier_id' => $validated['supplier_id'],
                'date' => now(),
                'invoice_number' => $invoiceNumber,
                'total_price' => 0,
            ]);
            

            foreach ($validated['batches'] as $batchData) {
                // if filled barcode to medicine (if medicine exists)
                if (!empty($batchData['medicine']['barcode'])) {
                    $barcode = $batchData['medicine']['barcode'];
                    $medicine = Medicine::where('barcode', $barcode)->first();
                    // if($medicine)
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
                        do { // note
                            $barcode = Str::upper(Str::random(10)) ;
                        } while (Medicine::where('barcode', $barcode)->exists());

                        $medicine = Medicine::create([
                            'scientific_name_id' => $scientificName->id,
                            'trade_name' => $batchData['medicine']['trade_name'],
                            'manufacturer_name' => $batchData['medicine']['manufacturer_name'],
                            'selling_price' => $batchData['purchase_price'] * 1.1,
                            'barcode' => $barcode,
                            'type' => $batchData['medicine']['type'],
                            'dose' => $batchData['medicine']['dose'],
                        ]);
                    }
                }
                // create batch :
                if (filled($batchData['expiration_date'])) {
                    $batchNumber = $this->generateInvoiceAndBatchNumber(Batch::class , 'BH');
                    $batch = Batch::create([
                        'medicine_id' => $medicine->id,
                        'purchase_invoice_id' => $purchaseInvoice->id,
                        'batch_number' =>  $batchNumber,
                        'expiration_date' => $batchData['expiration_date'],
                        'quantity' => $batchData['quantity'],
                        'purchase_price' => $batchData['purchase_price'],
                    ]);
                }
            }
            $totalPrice = collect($validated['batches'])->sum(
                fn($b) => $b['purchase_price'] * $b['quantity']
            );
            $purchaseInvoice->total_price = $totalPrice;
            $purchaseInvoice->save();
            return $purchaseInvoice->load(['batches.medicine', 'user']);
        });

        return response()->json([
            'message' => 'purchase invoices has been created successfully',
            'purchase invoices' => new PurchaseInvoiceResource($transaction)
        ]);
    }


    

}
