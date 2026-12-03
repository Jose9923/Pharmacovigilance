<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class SearchByLotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $startDate = $this->input('start_date');

        return [
            'lot' => ['bail', 'required', 'string', 'max:255'],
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
            'lot.required' => 'Enter the lot number.',
            'lot.string' => 'The lot number must be text.',
            'lot.max' => 'The lot number may contain up to 255 characters.',
            'start_date.date_format' => 'Enter a valid start date in YYYY-MM-DD format.',
            'end_date.date_format' => 'Enter a valid end date in YYYY-MM-DD format.',
            'end_date.after_or_equal' => 'The end date must be on or after the start date.',
        ];
    }
}
