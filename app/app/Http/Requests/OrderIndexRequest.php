<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Valida los filtros que admite la bandeja de pedidos.
 */
class OrderIndexRequest extends FormRequest
{
    /**
     * Permite que Laravel valide los filtros de pedidos.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Comprueba la página, el estado de la alerta, los lotes y el intervalo de compra.
     *
     * @return array<string, list<string|object>>
     */
    public function rules(): array
    {
        $startDate = $this->input('start_date');

        return [
            'page' => ['sometimes', 'bail', 'required', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'bail', 'required', 'integer', 'between:1,100'],
            'alert_status' => ['sometimes', 'bail', 'required', 'string', 'in:pending,sent,email_pending,sms_pending'],
            'lot' => [
                'bail',
                'missing_with:lots',
                'exclude_with:lots',
                'present_with:start_date,end_date',
                'filled',
                'string',
                'max:255',
            ],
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
     * Define los mensajes de validación para los filtros de pedidos.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'page.required' => 'Enter a page number.',
            'page.integer' => 'The page number must be an integer.',
            'page.min' => 'The page number must be at least 1.',
            'per_page.required' => 'Enter the number of orders per page.',
            'per_page.integer' => 'The number of orders per page must be an integer.',
            'per_page.between' => 'Select between 1 and 100 orders per page.',
            'alert_status.required' => 'Select an alert status.',
            'alert_status.string' => 'The alert status must be text.',
            'alert_status.in' => 'Select a valid alert status.',
            'lot.present_with' => 'Enter a lot number to filter orders by date.',
            'lot.filled' => 'Enter a lot number to filter orders.',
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
