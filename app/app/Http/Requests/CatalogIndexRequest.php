<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CatalogIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'bail', 'required', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'bail', 'required', 'integer', 'between:1,100'],
        ];
    }

    public function messages(): array
    {
        return [
            'page.required' => 'Enter a page number.',
            'page.integer' => 'The page number must be an integer.',
            'page.min' => 'The page number must be at least 1.',
            'per_page.required' => 'Enter the number of records per page.',
            'per_page.integer' => 'The number of records per page must be an integer.',
            'per_page.between' => 'Select between 1 and 100 records per page.',
        ];
    }
}
