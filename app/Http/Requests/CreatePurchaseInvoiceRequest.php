<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreatePurchaseInvoiceRequest extends FormRequest
{

    public function authorize(): bool
    {
        return true;
    }


    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'batches' => ['required', 'min:1', 'array'],

            'batches.*.medicine.barcode' => [
                'required',
                'string',
                'numeric',
                'digits_between:10,10'
            ],
            'batches.*.medicine.scientific_name_id' => [
                // 'required_without:batches.*.medicine.scientific_name.name',
                'nullable',
                'integer',
                'exists:scientific_names,id',
            ],
            'batches.*.medicine.scientific_name.name' => [
                // 'required_without:batches.*.medicine.scientific_name_id',
                'nullable',
                'string',
                // 'unique:scientific_names,name',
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
                // 'required_without:batches.*.medicine.barcode',
                'string',
                'min:3',
                'max:50',
            ],
            'batches.*.medicine.manufacturer_name' => [
                'nullable',
                // 'required_without:batches.*.medicine.barcode',
                'string',
                'min:3',
                'max:50',
            ],
            'batches.*.medicine.type' => [
                'nullable',
                // 'required_without:batches.*.medicine.barcode',
                'string',
                'in:tablet,syrup,injection,ointment,cream,drops'
            ],
            'batches.*.medicine.dose' => [
                'nullable',
                // 'required_without:batches.*.medicine.barcode',
                'string',
                'max:50',
            ],
            'batches.*.expiration_date' => ['required', 'date', 'after:now'],
            'batches.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'batches.*.purchase_price' => [
                'required',
                'gt:0',
                'max:300000',
                'regex:/^\d+(\.\d{1,2})?$/'
            ],

        ];
    }

    public function messages()
    {
        return [

            'batches.required' => 'You must include at least one batch in the invoice.',

            'batches.*.medicine.scientific_name_id.exists' => 'The selected scientific name ID does not exist. Please choose a valid scientific name.',

            'batches.*.medicine.scientific_name_id' => 'Scientific name ID is required when name scientific name  are not provided',

            'batches.*.medicine.scientific_name.name.required_without' => 'Scientific name is required when scientific name ID are not provided',

            'batches.*.medicine.type.in' => 'Medicine type must be one of the following: tablet, syrup, injection, ointment, cream, drops. Please select a valid type.',

            'batches.*.expiration_date.date' => 'Expiration date must be a valid date in the format 2027-7-7',

            'batches.*.expiration_date.after' => 'Expiration date must be a date in the future',

            'batches.*.purchase_price.regex' => 'purchase_price must be a valid number with up to 2 decimal places.',


        ];
    }
}
