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
            'lot.required' => 'Ingresa el número de lote.',
            'lot.string' => 'El número de lote debe ser texto.',
            'lot.max' => 'El número de lote admite hasta 255 caracteres.',
            'start_date.date_format' => 'La fecha inicial debe ser una fecha válida con formato AAAA-MM-DD.',
            'end_date.date_format' => 'La fecha final debe ser una fecha válida con formato AAAA-MM-DD.',
            'end_date.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
        ];
    }
}
