<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleInvoiceResource extends JsonResource
{
    
    public function toArray(Request $request): array
    {
        return [
            'invoice_id' => $this->id ,
            'user' => $this->user->username ,
            'invoice_number' => $this->invoice_number ,
            'date' => $this->date ,
            'items' => $this->saleInvoiceItems->map( function($item){
                return [
                    'item_id' => $item->id ,
                    'batch_id' => $item->batch_id ,
                    'medicine' => $item->batch->medicine->trade_name ,
                    'expiration_date' => $item->batch->expiration_date ,
                    'quantity' => $item->quantity ,
                    'unit_price' => round($item->price,2) ,
                    'subtotal' => round($item->quantity * $item->price , 2) ,
                ];
            } ) ,
            'total_price' => round($this->total_price , 2)
        ];
    }
}
