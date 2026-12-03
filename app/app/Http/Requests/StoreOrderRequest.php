<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['bail', 'required', 'integer', 'numeric', 'min:1', 'exists:customers,id'],
            'purchase_date' => ['bail', 'required', 'date'],
            'medication_ids' => ['bail', 'required', 'list', 'min:1'],
            'medication_ids.*' => ['bail', 'required', 'integer', 'numeric', 'min:1', 'exists:medications,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'A customer ID is required.',
            'customer_id.integer' => 'The customer ID must be an integer.',
            'customer_id.numeric' => 'The customer ID must be numeric.',
            'customer_id.min' => 'The customer ID must be greater than zero.',
            'customer_id.exists' => 'The selected customer does not exist.',
            'purchase_date.required' => 'A purchase date is required.',
            'purchase_date.date' => 'Enter a valid purchase date.',
            'medication_ids.required' => 'Select at least one medication.',
            'medication_ids.list' => 'Provide the medications as a list.',
            'medication_ids.min' => 'Select at least one medication.',
            'medication_ids.*.required' => 'Select a medication for each line.',
            'medication_ids.*.integer' => 'Select a valid medication.',
            'medication_ids.*.numeric' => 'Select a valid medication.',
            'medication_ids.*.min' => 'Select a valid medication.',
            'medication_ids.*.exists' => 'The selected medication does not exist.',
        ];
    }
}
