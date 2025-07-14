<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BatchResource extends JsonResource
{
   
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id ,
            'medicine_id' => $this->medicine_id ,
            'trade_name' => $this->medicine->trade_name ,
            'purchase_invoice_id' => $this->purchase_invoice_id,
            'batch_number' => $this->batch_number ?? null ,
            'quantity' => $this->quantity ,
            'purchase_price' => $this->purchase_price,
            'expiration_date' => $this->expiration_date 
        ];
    }
}
