<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class OrderIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $startDate = $this->input('start_date');

        return [
            'page' => ['sometimes', 'bail', 'required', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'bail', 'required', 'integer', 'between:1,100'],
            'lot' => ['bail', 'present_with:start_date,end_date', 'filled', 'string', 'max:255'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => [
                'bail',
                'nullable',
                'date_format:Y-m-d',
                Rule::when(
                    is_string($startDate) && Carbon::hasFormat($startDate, 'Y-m-d'),
                    'after_or_equal:start_date'
                ),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'page.required' => 'Enter a page number.',
            'page.integer' => 'The page number must be an integer.',
            'page.min' => 'The page number must be at least 1.',
            'per_page.required' => 'Enter the number of orders per page.',
            'per_page.integer' => 'The number of orders per page must be an integer.',
            'per_page.between' => 'Select between 1 and 100 orders per page.',
            'lot.present_with' => 'Enter a lot number to filter orders by date.',
            'lot.filled' => 'Enter a lot number to filter orders.',
            'lot.string' => 'The lot number must be text.',
            'lot.max' => 'The lot number may contain up to 255 characters.',
            'start_date.date_format' => 'Enter a valid start date in YYYY-MM-DD format.',
            'end_date.date_format' => 'Enter a valid end date in YYYY-MM-DD format.',
            'end_date.after_or_equal' => 'The end date must be on or after the start date.',
        ];
    }
}
