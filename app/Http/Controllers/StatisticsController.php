<?php

namespace App\Http\Controllers;

use App\DateRange;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\PurchaseInvoice;
use App\Models\SaleInvoice;
use App\Models\SaleInvoiceItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpParser\Node\Expr\FuncCall;

class StatisticsController extends Controller
{
    use DateRange;



    public function filterDate($filter)
    {
        $startOfWeek = now()->startOfWeek(Carbon::SATURDAY);
        $endOfWeek = $startOfWeek->copy()->addDays(6)->endOfDay();
        return match ($filter) {
            'this_year' => [now()->startOfYear(), now()->endOfYear()],
            'this_month' => [now()->startOfMonth(), now()->endOfMonth()],
            'this_week' => [$startOfWeek, $endOfWeek],
            'all' => null,
            'default' => null
        };
    }


    public function topSellingMedicine(Request $request)
    {
        $topLimitRequested = $request->query('limit', '');
        $filter = strtolower(str_replace(' ', '_', $request->query('filter')));
        $allowedFilter = ['all', 'this_month', 'this_year'];


        $topLimit = is_numeric($topLimitRequested) ? (int) $topLimitRequested : 3;
        // $filter = in_array($filterRequested, $allowedFilter) ?  $filterRequested : 'all';

        if (!in_array($filter, $allowedFilter)) {
            return response()->json(['message' => 'invalid filter value , you can provide only [all , this_month , this_year ']);
        }

        $filterDate = $this->filterDate($filter);

        if (!SaleInvoiceItem::exists()) {
            return response()->json(['message' => 'there are no sale records'], 404);
        }

        $topMedicines = Medicine::select(
            'medicines.id as medicine_id',
            'scientific_names.name as scientific_name',
            'medicines.trade_name',
            'medicines.dose',

            DB::raw('SUM(sale_invoice_items.quantity) as total_quantity_sold'),
            // DB::raw('SUM(sale_invoice_items.price * sale_invoice_items.quantity) -SUM(batches.purchase_price * sale_invoice_items.quantity) as profit  ')
        )
            ->join('scientific_names', 'medicines.scientific_name_id', '=', 'scientific_names.id')
            ->join('batches', 'batches.medicine_id', '=', 'medicines.id')
            ->join('sale_invoice_items', 'sale_invoice_items.batch_id', '=', 'batches.id')
            ->join('sale_invoices', 'sale_invoices.id', '=', 'sale_invoice_items.sale_invoice_id')
            // ->join('purchase_invoice_items', 'purchase_invoice_items.batch_id', '=', 'batches.id')
            ->groupBy('medicines.id', 'medicines.trade_name', 'medicines.dose', 'scientific_names.name')
            ->when(
                $filterDate,
                fn($q) => $q->whereBetween('sale_invoices.created_at', $filterDate)
            )

            ->orderByDesc('total_quantity_sold')
            ->limit($topLimit)
            ->get();


        if ($topMedicines->isEmpty()) {
            return response()->json(['message' => 'no medicine sale found in the selected duration'], 404);
        }

        return response()->json([
            'message' => "top {$topLimit} selling medicines in {$filter} duration retrieved successfully",
            'duration' => $this->getDateRange($filter),
            'medicines' => $topMedicines,
        ], 200);
    }

    //!_________________________________________________________________________________________________________________

    public function profits(Request $request)
    {
        $filterRequested = strtolower(str_replace(' ', '_', $request->query('filter')));
        $allowedFilter = ['this_year', 'this_month', 'this_week', 'all'];
        $filter = in_array($filterRequested, $allowedFilter) ? $filterRequested : 'all';
        if (!in_array($filterRequested, $allowedFilter)) {
            return response()->json(['message' => 'invalid filter value , you can provide only [all , this_year , this_month , this_week]']);
        }
        $filterDate = $this->filterDate($filter);

        $startOfWeek = now()->startOfWeek(Carbon::SATURDAY);
        $endOfWeek = $startOfWeek->copy()->addDays(6)->endOfDay();

        $saleInvoiceItems = SaleInvoiceItem::whereHas('saleInvoice', function ($query)
        use ($filter, $startOfWeek, $endOfWeek, $filterDate) {
            $query->when(
                $filterDate,
                fn($q) => $q->whereBetween('created_at', $filterDate)
            );
        })->with('batch')->get();

        $totalSelling = 0;
        $totalPurchase = 0;
        $totalSellingQuantity = 0;
        $totalProfit = 0;
        // calculate sell price * sell quantity - - purchase price * sell quantity
        foreach ($saleInvoiceItems as $item) {
            $sl_price = $item->price;
            $pur_price = $item->batch->purchase_price;
            $sl_quantity = $item->quantity;

            $totalSelling += $sl_price * $sl_quantity;
            $totalPurchase += $pur_price * $sl_quantity;
            // $totalSellingQuantity += $sl_quantity;
        }


        $totalProfit = ($totalSelling - $totalPurchase);

        return response()->json([
            'message' => "profits in {$filter} duration retrieved successfully",
            'duration' => $this->getDateRange($filter),
            'all selling prices' => $totalSelling,
            'all purchasing prices' => $totalPurchase,
            // 'all selling quantities' => $totalSellingQuantity,
            'profits' => $totalProfit
        ]);
    }
    //!_________________________________________________________________________________________________________________

    public function losses(Request $request)
    {

        $filterRequested = strtolower(str_replace(' ', '_', $request->query('filter')));
        $allowedFilter = ['this_year', 'this_month', 'this_week', 'all'];
        $filter = in_array($filterRequested, $allowedFilter) ? $filterRequested : 'all';
        if (!in_array($filterRequested, $allowedFilter)) {
            return response()->json(['message' => 'invalid filter value , you can provide only [all , this_year , this_month , this_week]']);
        }
        $filterDate = $this->filterDate($filter);

        if (!PurchaseInvoice::exists()) {
            return response()->json([
                'message' => 'there are no purchase invoice records !'
            ]);
        }

        $startOfWeek = now()->startOfWeek(Carbon::SATURDAY);
        $endOfWeek = $startOfWeek->copy()->addDays(6)->endOfDay();

        // get expired batch where quantity > 0
        $expiredBatch = Batch::where('quantity', '>', 0)
            ->where('expiration_date', '<=', now());




        // filter batch by date invoice creation
        $expiredBatch = $expiredBatch->whereHas(
            'purchaseInvoice',
            function ($query) use ($filterDate, $filter, $startOfWeek, $endOfWeek) {
                $query->when($filterDate, fn($q) => $q->whereBetween('created_at', $filterDate));
            }
        )->get();


        $totalExpiredLoss = 0;
        $totalSellingLoss = 0;
        $lossDetails = [];
        // calculate losses from expired batches
        foreach ($expiredBatch as $batch) {
            $purchasePrice = $batch->purchase_price;
            $quantity = $batch->quantity;
            $loss = $purchasePrice * $quantity;
            $totalExpiredLoss += $loss;
            $lossDetails[] =
                [
                    'type' => 'expired batches',
                    'medicine_id' => $batch->medicine_id,
                    'trade_name' => $batch->medicine->trade_name,
                    'batch_id' => $batch->id,
                    'expiration_date' => $batch->expiration_date ,
                    'purchase_price' => $batch->purchase_price,
                    'quantity' => $batch->quantity,
                    'loss_value' => $loss,
                ];
        }

        // get items of sale invoices 
        $saleInvoiceItems = SaleInvoiceItem::whereHas('saleInvoice', function ($query) use ($filterDate, $filter, $startOfWeek, $endOfWeek) {
            $query->when(
                $filterDate,
                fn($q) => $q->whereBetween('created_at', $filterDate)

            );
        })->with('batch.medicine')->get();


        // calculate losses if purchase price become greater than selling price
        foreach ($saleInvoiceItems as $item) {
            $sellPrice = $item->price;
            $purPrice = $item->batch->purchase_price;
            $sellQuantity = $item->quantity;
            if ($sellPrice < $purPrice) {
                $loss = ($purPrice - $sellPrice) * $sellQuantity;
                $totalSellingLoss += $loss;
                $lossDetails[] = [
                    'type' => 'purchase price greater than selling price',
                    'medicine_id' => $item->batch->medicine_id,
                    'trade_name' => $item->batch->medicine->trade_name,
                    'sale_invoice_id' => $item->saleInvoice->id,
                    'item_id' => $item->id,
                    'batch_id' => $item->batch->id,
                    'selling_quantity' => $sellQuantity,
                    'purchase_price' => $purPrice,
                    'selling_price' => $sellPrice,
                    'loss' => $loss
                ];
            }
        }

        return response()->json([
            'message' => "losses in {$filter} duration retrieved successfully",
            'duration' => $this->getDateRange($filter),
            'total_expired_loss' => $totalExpiredLoss,
            'total_selling_loss' => $totalSellingLoss,
            'total_loss' => $totalExpiredLoss + $totalSellingLoss,
            'loss_details' => $lossDetails ?? null
        ]);
    }
}
