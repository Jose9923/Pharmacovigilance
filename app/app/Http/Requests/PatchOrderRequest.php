<?php

namespace App\Http\Requests;

class PatchOrderRequest extends OrderRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['customer_id'] = ['sometimes', 'bail', 'required', 'integer', 'numeric', 'min:1', 'exists:customers,id'];
        $rules['purchase_date'] = ['sometimes', 'bail', 'required', 'date'];

        return $rules;
    }
}
