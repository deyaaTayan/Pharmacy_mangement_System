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
                'nullable',
                'string',
                'exists:medicines,barcode'
            ],
            'batches.*.medicine.scientific_name_id' => [
                'nullable',
                // 'required_without:batches.*.medicine.scientific_name.name',
                // 'required_without_all:batches.*.medicine.barcode,batches.*.medicine.scientific_name.name',
                'integer',
                'exists:scientific_names,id',
            ],
            'batches.*.medicine.scientific_name.name' => [
                'nullable',
                'required_without_all:batches.*.medicine.barcode,batches.*.medicine.scientific_name_id',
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
                'required_without:batches.*.medicine.barcode',
                'string',
                'min:3',
                'max:50',
            ],
            'batches.*.medicine.manufacturer_name' => [
                'nullable',
                'required_without:batches.*.medicine.barcode',
                'string',
                'min:3',
                'max:50',
            ],
            'batches.*.medicine.type' => [
                'nullable',
                'required_without:batches.*.medicine.barcode',
                'string',
                'in:tablet,syrup,injection,ointment,cream,drops'
            ],
            'batches.*.medicine.dose' => [
                'nullable',
                'required_without:batches.*.medicine.barcode',
                'string',
                'max:50' ,
            ],
            'batches.*.expiration_date' => ['required', 'date', 'after:now'],
            'batches.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'batches.*.purchase_price' => [
                'required',
                'gt:0',
                'max:1000',
                'regex:/^\d+(\.\d{1,2})?$/'
            ],

        ];
    }

    public function messages()
    {
        return [

            'batches.required' => 'You must include at least one batch in the invoice.',

            'batches.*.medicine.barcode.exists' => 'medicine barcode not correct or not exists . please enter a valid barcode or create an new medicine with batch info.',

            'batches.*.medicine.scientific_name_id.exists' => 'The selected scientific name ID does not exist. Please choose a valid scientific name.',

            'batches.*.medicine.scientific_name.name.required_without_all' => 'Scientific name is required when both barcode and scientific name ID are not provided. Please provide a scientific name for the new medicine.',

            'batches.*.medicine.scientific_name.name.unique' => 'This scientific name is already exists. you can select an existing scientific name ID .',

            'batches.*.medicine.trade_name.required_without' => 'Trade name is required if barcode is not provided,',

            'batches.*.medicine.manufacturer_name.required_without' => 'Manufacturer name is required if barcode is not provided. ',

            'batches.*.medicine.type.required_without' => 'Medicine type is required if barcode is not provided.',

            'batches.*.medicine.type.in' => 'Medicine type must be one of the following: tablet, syrup, injection, ointment, cream, drops. Please select a valid type.',

            'batches.*.medicine.dose.required_without' => 'Dose information is required if barcode is not provided. Please specify the dosage form or strength.',

            'batches.*.expiration_date.date' => 'Expiration date must be a valid date in the format 2027-7-7',
            'batches.*.expiration_date.after' => 'Expiration date must be a date in the future.',
            'batches.*.purchase_price.regex' => 'purchase_price must be a valid number with up to 2 decimal places.',


        ];
    }
}
