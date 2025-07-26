<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateSaleInvoiceRequest extends FormRequest
{

    public function authorize(): bool
    {
        return true;
    }


    public function rules(): array
    {
        return [
            'medicines' => ['required', 'array', 'min:1'],
            'medicines.*.barcode' => ['required', 'string', 'exists:medicines,barcode'], // m
            'medicines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'medicines.*.batch_id' => ['nullable', 'exists:batches,id'],//m
        ];
    }

    public function messages()
    {
        return [
            'medicines.required' => 'You must provide at least one medicine.',
            
            'medicines.min' => 'You must add at least one medicine to the invoice.',

            'medicines.*.barcode.exists' => 'The provided barcode does not exist in the system.',

            'medicines.*.quantity.required' => 'You must set the quantity for each medicine.',
            'medicines.*.quantity.integer' => 'The quantity must be an integer number.',
            'medicines.*.quantity.min' => 'The quantity must be at least 1.',
            'medicines.*.quantity.max' => 'The quantity must not exceed 1000.',

            'medicines.*.batch_id.required_without' => 'You must provide a batch_id if the barcode not provided',
            'medicines.*.batch_id.exists' => 'The selected batch ID  does not exist.',
        ];
    }
}
