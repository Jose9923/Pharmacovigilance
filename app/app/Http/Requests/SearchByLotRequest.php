<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Valida la búsqueda de medicamentos por lote y fechas de compra.
 */
class SearchByLotRequest extends FormRequest
{
    /**
     * Permite que Laravel valide la búsqueda por lote.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Acepta un lote o una lista de lotes distintos y comprueba el orden de las fechas.
     *
     * @return array<string, list<string|object>>
     */
    public function rules(): array
    {
        $startDate = $this->input('start_date');

        return [
            'lot' => ['bail', 'missing_with:lots', 'exclude_with:lots', 'required', 'string', 'max:255'],
            'lots' => ['sometimes', 'bail', 'required', 'list', 'min:1'],
            'lots.*' => ['bail', 'required', 'string', 'max:255', 'distinct:strict'],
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

    /**
     * Define los mensajes de validación para la búsqueda por lote.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lot.required' => 'Enter the lot number.',
            'lot.missing_with' => 'Use either the lot number or the list of lots.',
            'lot.string' => 'The lot number must be text.',
            'lot.max' => 'The lot number may contain up to 255 characters.',
            'lots.required' => 'Select at least one lot.',
            'lots.list' => 'Provide the lot numbers as a list.',
            'lots.min' => 'Select at least one lot.',
            'lots.*.required' => 'Enter a lot number for each selected lot.',
            'lots.*.string' => 'Each lot number must be text.',
            'lots.*.max' => 'Each lot number may contain up to 255 characters.',
            'lots.*.distinct' => 'List each lot number only once.',
            'start_date.date_format' => 'Enter a valid start date in YYYY-MM-DD format.',
            'end_date.date_format' => 'Enter a valid end date in YYYY-MM-DD format.',
            'end_date.after_or_equal' => 'The end date must be on or after the start date.',
        ];
    }
}
