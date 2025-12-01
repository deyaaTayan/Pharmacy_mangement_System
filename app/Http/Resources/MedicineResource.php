<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MedicineResource extends JsonResource
{

    public bool $includeMoreInfo = false;
    public bool $includeBatches = false;
    public function toArray(Request $request): array
    {


        $data = [
            'medicine_id' => $this->id,
            'scientific_name_id' => $this->scientific_name_id,
            'scientific_name' => $this->scientificName?->name,
            'scientific_name_warnings' => $this->scientificName?->warnings,
            'barcode' => $this->barcode,
            'trade_name' => $this->trade_name,
            'manufacturer_name' => $this->manufacturer_name,
            'type' => $this->type,
            'dose' => $this->dose,
            'available_quantity' => $this->quantity ,
            
            'selling_price' => $this->selling_price
        ];
        if ($this->includeBatches) {
            $batches = $this->batches->map(function ($batch) {
                $batchData = [
                    'batch_id'  => $batch->id,
                    'purchase_invoice_id' => $batch->purchase_invoice_id,
                    'quantity_of_batch' => $batch->quantity,
                    'expiration_date' => $batch->expiration_date,
                    'purchase_price' => $batch->purchase_price,
                ];
                if ($this->includeMoreInfo) {
                    $batchData['batch_number'] = $batch->batch_number;
                    $batchData['supplier_id'] = $batch->purchaseInvoice->supplier->id;
                    $batchData['supplier_name'] = $batch->purchaseInvoice->supplier->name;
                    $batchData['pharmacist_purchaser_name'] = $batch->purchaseInvoice->user->username;
                    $batchData['purchase_invoice_date'] = $batch->purchaseInvoice->date;
                }
                return $batchData;
            });
            if ($batches->isEmpty()) {
                $data['batches_info'] = 'No available batches. All batches of the medicine are expired or not exist';
            } else {
                $data['batches_info'] = $batches;
            }
        }
        return $data;
    }











    //    if ($this->includeBatches) {
    //                     $data['batches_info']   =  $this->batches->map(function ($batch) {
    //                         $batchData[

    //                    'batch_id'  => $batch->id ,

    //                     'purchase_invoice_id' => $batch->purchase_invoice_id ,
    //                     'quantity_of_batch' => $batch->quantity ,
    //                     'expiration_date' => $batch->expiration_date ,
    //                     'purchase_price' => $batch->purchase_price ,
    //                     // 'supplier_id' => $batch->purchaseInvoice->supplier->id,
    //                         ];
    //                         // 
    //                         if ($this->includeMoreInfo) {
    //                             $data['batch_number'] = $batch->batch_number;
    //                             $data['supplier_id'] = $batch->purchaseInvoice->supplier->id;
    //                             $data['supplier_name'] = $batch->purchaseInvoice->supplier->name;
    //                             $data['pharmacist_purchaser_name'] = $batch->purchaseInvoice->user->username;
    //                             $data['purchase_invoice_date'] = $batch->purchaseInvoice->date;
    //                         }
    //                     }
    //             }) 

    //         return $data;


}
