<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida los campos de una entrega del historial en una modificación parcial.
 */
class PatchAlertRequest extends FormRequest
{
    /**
     * Permite que Laravel valide los cambios en la alerta.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Comprueba el pedido, el medicamento, la fecha y el canal que se incluyan en el cambio.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'order_id' => ['sometimes', 'bail', 'required', 'integer', 'numeric', 'min:1', 'exists:orders,id'],
            'medication_id' => [
                'sometimes',
                'bail',
                'required',
                'integer',
                'numeric',
                'min:1',
                'exists:medications,id',
            ],
            'sent_at' => ['sometimes', 'bail', 'required', 'date', 'before_or_equal:now'],
            'channel' => ['sometimes', 'bail', 'required', 'string', 'in:email,sms'],
        ];
    }

    /**
     * Define los mensajes de validación para los cambios en la alerta.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'order_id.required' => 'An order ID is required.',
            'order_id.integer' => 'The order ID must be an integer.',
            'order_id.numeric' => 'The order ID must be numeric.',
            'order_id.min' => 'The order ID must be greater than zero.',
            'order_id.exists' => 'The selected order does not exist.',
            'medication_id.required' => 'A medication ID is required.',
            'medication_id.integer' => 'The medication ID must be an integer.',
            'medication_id.numeric' => 'The medication ID must be numeric.',
            'medication_id.min' => 'The medication ID must be greater than zero.',
            'medication_id.exists' => 'The selected medication does not exist.',
            'sent_at.required' => 'A delivery date is required.',
            'sent_at.date' => 'Enter a valid delivery date.',
            'sent_at.before_or_equal' => 'The delivery date must be in the past or present.',
            'channel.required' => 'Enter the delivery channel.',
            'channel.string' => 'The delivery channel must be text.',
            'channel.in' => 'The delivery channel must be email or sms.',
        ];
    }
}
