<?php

namespace App\Http\Requests;

class ExportOrdersRequest extends OrderIndexRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['format'] = ['sometimes', 'bail', 'required', 'string', 'in:csv'];

        return $rules;
    }
}
