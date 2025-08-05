<?php

namespace App\Http\Controllers;

use App\DateRange;
use App\Http\Requests\CreateSaleInvoiceRequest;
use App\Http\Resources\SaleInvoiceResource;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\SaleInvoice;
use App\Models\SaleInvoiceItem;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SaleInvoiceController extends Controller
{

    public function generateSaleInvoiceNumber()
    {
        $date = now()->format('YmdH');
        $count = SaleInvoice::whereDate('created_at', now()->toDateString())->count();
        $number = $count % 100;
        $sequence = str_pad($number, 2, '0', STR_PAD_LEFT);
        return 'SL_INV_' . Auth::user()->id .'_' .  $date . '_' . $sequence;
    }

    public function checkIfBarcodeAndBatchAreDuplicate($validated)
    {
        $BarcodeAndBAtch = [];
        foreach ($validated['medicines'] as $medicineData) {
            if (!empty($medicineData['barcode']) && !empty($medicineData['batch_id'])) {
                $key = $medicineData['barcode'] . '|' . $medicineData['batch_id'];
                if (in_array($key, $BarcodeAndBAtch)) {
                    return [
                        'duplicate' => true,
                        'message' => 'not allowed to duplicate the same medicine and batch in the same request!'
                    ];
                }
                $BarcodeAndBAtch[] = $key;
            }
        }
        return ['duplicate' => false];
    }

//*_________________________________________________________________________________________________________________

    public function createSaleInvoice(CreateSaleInvoiceRequest $request)
    {

        $validated = $request->validated();

        $duplicate = $this->checkIfBarcodeAndBatchAreDuplicate($validated);
        if ($duplicate['duplicate']) {
            return response()->json(['message' => $duplicate['message']] , 422 );
        }

        try {
            $transaction = DB::transaction(function () use ($validated, $request) {
                $totalPrice = 0;
                $user = $request->user();
                $saleInvoice = SaleInvoice::create([
                    'user_id' => $user->id,
                    'invoice_number' => $this->generateSaleInvoiceNumber(),
                    'date' => now()->format('Y-m-d h:i'),
                    'total_price' => $totalPrice
                ]);

                foreach ($validated['medicines'] as $medicineData) {


                    // bring medicine
                    $medicine = Medicine::where('barcode', $medicineData['barcode'])->first();
                    if (!$medicine) {
                        throw new Exception("barcode does not match any medicine !");
                    }
                    //if isset batch with barcode
                    if (isset($medicineData['batch_id']) && !empty($medicineData['batch_id'])) {
                        $batch = Batch::where('medicine_id', $medicine->id)
                            ->where('id', $medicineData['batch_id'])->where('disabled', false)
                            ->where('expiration_date', '>', now())->first();
                        // if batch not exist
                        if (!$batch) {
                            throw new Exception('The batch you provided is expired, not found, or not related to the selected medicine.');
                        }
                        // if quantity not enough
                        if ($batch->quantity < $medicineData['quantity']) {
                            throw new Exception("No enough quantity for the batch_id: {$batch->id}. the available quantity is : {$batch->quantity}");
                        }
                    }
                    // if not set batch with barcode
                    else {
                        // bring the batch that is near to expired
                        // if the batch has no enough quantity -> search for the last expired has enough quantity
                        $batch = Batch::where('medicine_id', $medicine->id)
                            ->where('expiration_date', '>', now())
                            ->where('disabled', false)
                            ->where('quantity', '>=', $medicineData['quantity'])
                            ->orderBy('expiration_date', 'asc')
                            ->first();

                        if (!$batch) {
                            throw new Exception("there is no available or(non-expired) batch with enough quantity for the medicine  '{$medicine->trade_name}'.");
                        }
                    }
                    if ($batch->quantity < $medicineData['quantity']) {
                        throw new Exception("not enough quantity in batch ID {$batch->id}. the available quantity is : {$batch->quantity}");
                    }

                    if ($medicine->quantity < $medicineData['quantity']) {
                        throw new Exception(" not enough quantity in medicine '{$medicine->trade_name}'. Available: {$medicine->quantity}");
                    }

                    $saleInvoiceItem = SaleInvoiceItem::create([
                        'sale_invoice_id' => $saleInvoice->id,
                        'batch_id' => $batch->id,
                        'quantity' => $medicineData['quantity'],
                        'price' => $medicine->selling_price,
                    ],200);



                    $batch->decrement('quantity', $medicineData['quantity']);
                    $medicine->decrement('quantity', $medicineData['quantity']);

                    $totalPrice += $saleInvoiceItem->quantity * $saleInvoiceItem->price;
                }

                $saleInvoice->total_price = $totalPrice;
                $saleInvoice->save();



                return $saleInvoice;
            });



            return response()->json([
                'message' => 'sale invoice has been created successfully',
                'saleInvoice' => new SaleInvoiceResource($transaction)
            ],200);
        } catch (Exception $e) {
            return response()->json(['errors' => $e->getMessage()], 422);
        }
    }

    public function showAllSaleInvoices(Request $request)
    {
        $saleInvoices = SaleInvoice::with('saleInvoiceItems.batch.medicine')->orderBy('created_at', 'desc')->get();
        if ($saleInvoices->isEmpty()) {
            return response()->json([
                'message' => 'No sale invoices have been created yet !',
            ], 404);
        }

        return response()->json([
            'message' => 'sale invoices retrieved successfully',
            'the count of sale invoices :' => $saleInvoices->count(),
            'sale_invoices' => SaleInvoiceResource::collection($saleInvoices)
        ]);
    }

    public function deleteSaleInvoice($value)
    {
        $saleInvoice = SaleInvoice::with('saleInvoiceItems.batch.medicine')
            ->where('id', $value)->orWhere('invoice_number', $value)->first();
        if (!$saleInvoice) {
            return response()->json([
                'message' => 'sale invoice not found. make sure that your are sending ID or invoice_number correctly',
            ], 404);
        }

        try {
            $transaction = DB::transaction(function () use ($saleInvoice) {
                $saleInvoice->saleInvoiceItems->each(function ($item) {
                    if ($item && $item->batch && $item->batch->medicine) {
                        $item->batch->increment('quantity', $item->quantity);
                        $item->batch->medicine->increment('quantity', $item->quantity);
                        $item->delete();
                    }
                });
                $saleInvoice->delete();

                return $saleInvoice;
            });

            return response()->json([
                'message' => "sale invoice {$saleInvoice->invoice_number} deleted successfully !",
            ],200);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 400);
        }
    }


    public function addItemsToSaleInvoice(CreateSaleInvoiceRequest $request, $value)
    {
        $saleInvoice = SaleInvoice::with('saleInvoiceItems.batch.medicine')
            ->where('id', $value)->orWhere('invoice_number', $value)->first();
        if (!$saleInvoice) {
            return response()->json([
                'message' => 'sale invoice not found. make sure that your are sending ID or invoice_number correctly',
            ], 404);
        }

        $validated = $request->validated();

        $duplicate = $this->checkIfBarcodeAndBatchAreDuplicate($validated);
        if ($duplicate['duplicate']) {
            return response()->json([
                'message' => $duplicate['message']
            ],422);
        }

        try {

            $transaction = DB::transaction(function () use ($validated, $saleInvoice) {
                $incrementTotalPrice = 0;
                foreach ($validated['medicines'] as $medicineData) {
                    $medicine = Medicine::where('barcode', $medicineData['barcode'])->first();
                    if (!$medicine) {
                        throw new Exception("barcode does not match any medicine !");
                    }
                    //if isset batch with barcode
                    if (isset($medicineData['batch_id']) && !empty($medicineData['batch_id'])) {
                        $batch = Batch::where('medicine_id', $medicine->id)
                            ->where('id', $medicineData['batch_id'])
                            ->where('disabled', false)->where('expiration_date', '>', now())
                            ->first();
                        // if batch not found or expired
                        if (!$batch) {
                            throw new Exception('The batch you provided is expired, not found, or not related to the selected medicine.');
                        }
                        // if no enough quantity
                        if ($batch->quantity < $medicineData['quantity']) {
                            throw new Exception("No enough quantity for the batch_id: {$batch->id}. the available quantity is : {$batch->quantity}");
                        }
                    }
                    // if not set batch with barcode
                    else {
                        $batch = Batch::where('medicine_id', $medicine->id)
                            ->where('quantity', '>=', $medicineData['quantity'])
                            ->where('disabled', false)
                            ->where('expiration_date', '>', now())
                            ->orderBy('expiration_date', 'asc')
                            ->first();
                        if (!$batch) {
                            throw new Exception("there is no available or(non-expired) batch with enough quantity for the medicine  '{$medicine->trade_name}'.");
                        }
                    }
                    if ($batch->quantity < $medicineData['quantity']) {
                        throw new Exception("not enough quantity in batch ID {$batch->id}. the available quantity is : {$batch->quantity}");
                    }

                    if ($medicine->quantity < $medicineData['quantity']) {
                        throw new Exception(" not enough quantity in medicine '{$medicine->trade_name}'. Available: {$medicine->quantity}");
                    }

                    $saleInvoiceItems = SaleInvoiceItem::create([
                        'sale_invoice_id' => $saleInvoice->id,
                        'batch_id' => $batch->id,
                        'quantity' => $medicineData['quantity'],
                        'price' => $medicine->selling_price
                    ]);

                    $batch->decrement('quantity', $medicineData['quantity']);
                    $medicine->decrement('quantity', $medicineData['quantity']);

                    $incrementTotalPrice += $saleInvoiceItems->quantity * $saleInvoiceItems->price;
                }
                $saleInvoice->increment('total_price', $incrementTotalPrice);
                $saleInvoice->refresh();

                return $saleInvoice;
            });

            return response()->json([
                'message' => 'items have been added to the sale_invoice and sale_invoice updated successfully',
                'sale_invoice' => new SaleInvoiceResource($transaction)
            ],200);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 422);
        }
    }


    public function deleteItemsFromSaleInvoice(Request $request, $value)
    {
        $saleInvoice = SaleInvoice::with('saleInvoiceItems.batch.medicine')
            ->where('id', $value)->orWhere('invoice_number', $value)->first();
        if (!$saleInvoice) {
            return response()->json([
                'message' => 'sale invoice not found. make sure that your are sending ID or invoice_number correctly',
            ], 404);
        }

        $validator = Validator::make(
            $request->all(),
            [
                'item_ids' => ['required', 'array', 'min:1'],
                'item_ids.*' => ['required', 'exists:sale_invoice_items,id'],
            ],
            [
                'item_ids.required' => 'You must provide at least one item ID to delete.',
                'item_ids.*.exists' => 'One or more of the sale invoice items does not exist.',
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

            $transaction = DB::transaction(function () use ($validated, $saleInvoice) {
                foreach ($validated['item_ids'] as $itemId) {
                    $saleInvoiceItem = SaleInvoiceItem::where('sale_invoice_id', $saleInvoice->id)
                        ->where('id', $itemId)->first();
                    if (!$saleInvoiceItem) {
                        throw new Exception("sale_invoice_item not found !");
                    }
                    if ($saleInvoiceItem->batch && $saleInvoiceItem->batch->medicine) {

                        $saleInvoiceItem->batch->increment('quantity', $saleInvoiceItem->quantity);
                        $saleInvoiceItem->batch->medicine->increment('quantity', $saleInvoiceItem->quantity);
                    }

                    $saleInvoiceItem->delete();
                }
                $saleInvoice->refresh();

                $totalPrice = $saleInvoice->saleInvoiceItems->sum(
                    fn($item) => $item->quantity * $item->price
                );
                $saleInvoice->total_price = $totalPrice;
                $saleInvoice->save();
                $saleInvoice->refresh();



                return $saleInvoice;
            });

            if ($saleInvoice->saleInvoiceItems->isEmpty()) {
                $saleInvoice->delete();
                return response()->json([
                    'message' => 'items have been deleted from the sale_invoice and sale_invoice now does not have any item in it 
                        , sale_invoice deleted successfully',

                ],200);
            }

            return response()->json([
                'message' => 'items have been deleted from the sale_invoice and sale_invoice updated successfully',
                'sale_invoice' => new SaleInvoiceResource($transaction)
            ],200);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 422);
        }
    }

    public function editItemsInSaleInvoice(Request $request, $value)
    {
        $saleInvoice = SaleInvoice::with('saleInvoiceItems.batch.medicine')
            ->where('id', $value)
            ->orWhere('invoice_number', $value)->first();
        if (!$saleInvoice) {
            return response()->json([
                'message' => 'sale invoice not found , make sure that you are sending ID or invoice_number correctly',
            ], 404);
        }


        $validator = Validator::make(
            $request->all(),
            [
                'items' => ['required', 'array', 'min:1'],
                'items.*.id' => ['required', 'integer', 'exists:sale_invoice_items,id'],
                'items.*.quantity' => ['required', 'integer', 'min:1',],
            ],
            [
                'items.required' => 'You must provide at least one item',
                'items.*.id.required' => 'You must provide the item ID',
                'items.*.id.exists' => 'Item does not exist',
                'items.*.quantity.required' => 'Quantity is required for each item',
                'items.*.quantity.min' => 'Quantity must be at least 1',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'message' => 'invalid input',
                'errors' => $validator->errors()
            ],422);
        }

        $validated = $validator->validated();

        try {

            $transaction = DB::transaction(function () use ($validated, $saleInvoice) {
                $quantityChanged = false;
                foreach ($validated['items'] as $item) {
                    $saleInvoiceItem = SaleInvoiceItem::where('id', $item['id'])
                        ->where('sale_invoice_id', $saleInvoice->id)->first();
                    if (!$saleInvoiceItem) {
                        throw new Exception("Item with ID {$item['id']} is not related to this sale invoice.");
                    }

                    if ($item['quantity'] != $saleInvoiceItem->quantity) {

                        $quantityChanged = true;
                    }
                    $batch = $saleInvoiceItem->batch;
                    if (!$batch) {
                        throw new Exception("the batch is not exist or went expired-date , you cannot edit it , you can only delete it");
                    }
                    $medicine = $saleInvoiceItem->batch->medicine;
                    if (!$medicine) {
                        throw new Exception("the medicine is not exist  you cannot edit it , you can delete this item");
                    }
                    $oldQuantity = $saleInvoiceItem->quantity;
                    $batch->increment('quantity', $oldQuantity);
                    $medicine->increment('quantity', $oldQuantity);
                    // may cause logic error 
                    $batch->save();
                    $medicine->save();

                    if ($item['quantity'] > $batch->quantity) {
                        throw new Exception("there is now enough quantity of the batch {$batch->id} , the available quantity is {$batch->quantity} ");
                    }
                    if ($item['quantity'] > $medicine->quantity) {
                        throw new Exception("there is now enough quantity of the medicine {$medicine->trade_name} , the available quantity is {$medicine->quantity} ");
                    }

                    // $saleInvoiceItem->quantity = $item['quantity'] ;


                    $saleInvoiceItem->quantity = $item['quantity'];
                    $saleInvoiceItem->save();

                    $batch->decrement('quantity', $item['quantity']);
                    $medicine->decrement('quantity', $item['quantity']);
                }
                if (!$quantityChanged) {
                    throw new Exception("no changes were made");
                }

                $saleInvoice->refresh();
                $saleInvoice->total_price = $saleInvoice->saleInvoiceItems->sum(function ($item) {
                    return $item->quantity * $item->price;
                });
                $saleInvoice->save();
                $saleInvoice->refresh();

                return $saleInvoice;
            });

            return response()->json([
                'message' => 'Items updated successfully and total price recalculated.',
                'sale_invoice' => new SaleInvoiceResource($transaction),
            ],200);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }
    use DateRange ;
    public function showSaleInvoicesFilteredByDate(Request $request)
    {
        $query = SaleInvoice::with('saleInvoiceItems.batch.medicine');



        // $saleInvoices = SaleInvoice::query();

        $from = $request->query('from');
        $to = $request->query('to');
        $filter = strtolower(str_replace(' ', '_', $request->query('filter')));
        $startOfWeek = now()->startOfWeek(Carbon::SATURDAY);
        $endOfWeek = $startOfWeek->copy()->addDays(6)->endOfDay();
        // dd($startOfWeek , $endOfWeek);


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
                return response()->json(['message' => 'invalid date format , use only YYYY-MM-DD or YYYY'],400);
            }


            if ($from && $to) {
                $query->whereBetween('created_at', [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()]);
            } else if ($from) {
                $query->where('created_at', '>=', Carbon::parse($from)->startOfDay());
            } else if ($to) {
                $query->where('created_at', '<=', Carbon::parse($to)->endOfDay());
            }
        } else if ($filter) {
            switch ($filter) {
                case 'all':
                    // Show all sale invoices, no date filtering
                    break;
                case 'this_year':
                    $query->whereBetween('created_at', [now()->startOfYear(), now()->endOfYear()]);
                    break;
                case 'this_month':
                    $query->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()]);
                    break;
                case 'this_week':
                    $query->whereBetween('created_at', [$startOfWeek, $endOfWeek]);
                    break;
                case 'this_day':
                    $query->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()]);
                    break;
                default:
                    return response()->json(['message' => 'invalid filter value , you can provide only [all , this_year , this_month , this_week , this_day'],400);
            }
        } else {
            return response()->json(['message' => 'Please provide either a valid filter or from->to dates'], 400);
        }

        $saleInvoices = $query->orderBy('created_at' , 'desc')-> get();
        if ($saleInvoices->isEmpty()) {
            return response()->json(['message' => 'No sale invoices found for date you provided.'],404);
        }
        $totalPriceForAllInvoices = $saleInvoices->sum('total_price');
        // $allTotalPrice = $saleInvoices
        return response()->json([
            'message' => 'sale_invoices in  retrieved successfully',
            'duration' => $this->getDateRange($filter , $from , $to) ,
            'count' => $saleInvoices->count(),
            'All_total_prices' => $totalPriceForAllInvoices ,
            'sale_invoices' => SaleInvoiceResource::collection($saleInvoices)
        ],200);
    }
    
}
