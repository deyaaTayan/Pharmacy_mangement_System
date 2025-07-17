<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseInvoiceResource extends JsonResource
{

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => $this->user->username,
            'supplier' => $this->supplier->name,
            'items' =>  $this->batches->map(function($batch){
                return [
                    'medicine_id' => $batch->medicine->id ,
                    'barcode' => $batch->medicine->barcode ,
                    'trade_name' => $batch->medicine->trade_name ,
                    'dose' => $batch->medicine->dose ,
                    'quantity_of_medicine' => $batch->medicine->quantity ,
                    'batch_id' => $batch->id ,
                    'batch_number' => $batch->batch_number ,
                    'quantity_of_batch' => $batch->quantity ,
                    'purchase_price' => $batch->purchase_price ,
                    'expiration_date' => $batch->expiration_date ,
                    'batch_number' => $batch->batch_number 
                ];
            }) ,
            'invoice_number' => $this->invoice_number,
            'date' => Carbon::parse($this->date)->format('Y-m-d h:i'),
            'total_price' => $this->total_price,
        ];
    }
}
