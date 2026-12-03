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
            'page.required' => 'Indica el número de página.',
            'page.integer' => 'El número de página debe ser un entero.',
            'page.min' => 'La primera página es la 1.',
            'per_page.required' => 'Indica cuántos pedidos quieres por página.',
            'per_page.integer' => 'La cantidad de pedidos por página debe ser un entero.',
            'per_page.between' => 'Selecciona entre 1 y 100 pedidos por página.',
            'lot.present_with' => 'Ingresa el número de lote para filtrar los pedidos por fecha.',
            'lot.filled' => 'Ingresa el número de lote para filtrar los pedidos.',
            'lot.string' => 'El número de lote debe ser texto.',
            'lot.max' => 'El número de lote admite hasta 255 caracteres.',
            'start_date.date_format' => 'La fecha inicial debe ser una fecha válida con formato AAAA-MM-DD.',
            'end_date.date_format' => 'La fecha final debe ser una fecha válida con formato AAAA-MM-DD.',
            'end_date.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
        ];
    }
}
