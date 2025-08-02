<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class addBatchesToPurchaseInvoiceRequest extends FormRequest
{

    public function authorize(): bool
    {
        return true;
    }


    public function rules(): array
    {
        return [
            'batches' => ['required', 'array', 'min:1'],
            'batches.*.medicine.barcode' => ['required', 'string'  ,'numeric' , 'digits_between:10,10' ],
            'batches.*.medicine.scientific_name_id' => [
                'nullable',
                'integer',
                'exists:scientific_names,id'
            ],
            'batches.*.medicine.scientific_name.name' => [
                'nullable',
                
                'string',
                'min:3',
                'max:50',
            ],
            'batches.*.medicine.scientific_name.warnings' => [
                'nullable',
                'string',
                'min:3',
                'max:250',
            ],
            'batches.*.medicine.trade_name' => [
                'nullable',
                
                'string',
                'min:3',
                'max:50',
            ],
            'batches.*.medicine.manufacturer_name' => [
                'nullable',
                'string',
                'min:3',
                'max:50',
            ],
            'batches.*.medicine.type' => [
                'nullable',
                'string',
                'in:tablet,syrup,injection,ointment,cream,drops'
            ],
            'batches.*.medicine.dose' => [
                'nullable',
                'string',
                'max:50'
            ],
            'batches.*.expiration_date' => ['required', 'date' , 'after:today' ],
            'batches.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'batches.*.purchase_price' => ['required',  'integer'  ,'min:0' , 'max:300000'],
        ];
    }

    public function messages()
    {
        return [
            'batches.required' => 'You must include at least one batch in the invoice.',
            
            'batches.*.medicine.scientific_name_id.exists' => 'The selected scientific name ID does not exist. Please choose a valid scientific name.',

            'batches.*.medicine.type.in' => 'Medicine type must be one of the following: tablet, syrup, injection, ointment, cream, drops. Please select a valid type.',
        
            'batches.*.expiration_date.date' => 'Expiration date must be a valid date in the format 2027-7-7',
            'batches.*.expiration_date.after' => 'Expiration date must be a date in the future.',
            'batches.*.purchase_price.min' => 'purchase price must be at least 0' ,
            'batches.*.purchase_price.max' => 'purchase price must be maximum 300000' ,

        ];
    }
}
