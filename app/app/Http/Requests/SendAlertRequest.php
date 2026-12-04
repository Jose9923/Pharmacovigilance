<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Valida las compras y los canales seleccionados para enviar una alerta de lote.
 */
class SendAlertRequest extends FormRequest
{
    /**
     * Permite que Laravel valide el envío de alertas.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Exige pedidos distintos y un mensaje cuando el envío incluye correo electrónico.
     *
     * @return array<string, list<string|object>>
     */
    public function rules(): array
    {
        $startDate = $this->input('start_date');
        $includesEmail = $this->missing('channels') || in_array('email', $this->array('channels'), true);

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
            'order_ids' => ['bail', 'required', 'list', 'min:1'],
            'order_ids.*' => ['bail', 'required', 'integer', 'numeric', 'min:1', 'distinct'],
            'channels' => ['sometimes', 'bail', 'required', 'list', 'min:1', 'max:2'],
            'channels.*' => ['bail', 'required', 'string', 'distinct:strict', 'in:email,sms'],
            'subject' => ['sometimes', 'bail', 'required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'body' => ['bail', Rule::requiredIf($includesEmail), 'string', 'max:20000'],
        ];
    }

    /**
     * Define los mensajes de validación para el envío de alertas.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lot.required' => 'Enter the lot number.',
            'lot.string' => 'The lot number must be text.',
            'lot.max' => 'The lot number may contain up to 255 characters.',
            'start_date.date_format' => 'Enter a valid start date in YYYY-MM-DD format.',
            'end_date.date_format' => 'Enter a valid end date in YYYY-MM-DD format.',
            'end_date.after_or_equal' => 'The end date must be on or after the start date.',
            'order_ids.required' => 'Select at least one order.',
            'order_ids.list' => 'Provide the order IDs as a list.',
            'order_ids.min' => 'Select at least one order.',
            'order_ids.*.required' => 'Each order must have an ID.',
            'order_ids.*.integer' => 'Each order ID must be an integer.',
            'order_ids.*.numeric' => 'Each order ID must be numeric.',
            'order_ids.*.min' => 'Each order ID must be greater than zero.',
            'order_ids.*.distinct' => 'List each order only once.',
            'channels.required' => 'Select at least one delivery channel.',
            'channels.list' => 'Provide the delivery channels as a list.',
            'channels.min' => 'Select at least one delivery channel.',
            'channels.max' => 'Select no more than two delivery channels.',
            'channels.*.required' => 'Enter a channel name.',
            'channels.*.string' => 'The channel name must be text.',
            'channels.*.distinct' => 'List each delivery channel only once.',
            'channels.*.in' => 'The available delivery channels are email and sms.',
            'subject.required' => 'Enter the email subject.',
            'subject.string' => 'The subject must be text.',
            'subject.max' => 'The subject may contain up to 255 characters.',
            'subject.not_regex' => 'Enter the subject on a single line without control characters.',
            'body.required' => 'Enter a message before sending the email.',
            'body.string' => 'The email body must be text.',
            'body.max' => 'The email body may contain up to 20,000 characters.',
        ];
    }
}
