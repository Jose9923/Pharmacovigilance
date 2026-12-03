<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PatchAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'order_id' => ['sometimes', 'bail', 'required', 'integer', 'numeric', 'min:1', 'exists:orders,id'],
            'medication_id' => ['sometimes', 'bail', 'required', 'integer', 'numeric', 'min:1', 'exists:medications,id'],
            'sent_at' => ['sometimes', 'bail', 'required', 'date', 'before_or_equal:now'],
            'channel' => ['sometimes', 'bail', 'required', 'string', 'in:email,sms'],
        ];
    }

    public function messages(): array
    {
        return [
            'order_id.required' => 'El identificador del pedido es obligatorio.',
            'order_id.integer' => 'El identificador del pedido debe ser un número entero.',
            'order_id.numeric' => 'El identificador del pedido debe ser numérico.',
            'order_id.min' => 'El identificador del pedido debe ser mayor que cero.',
            'order_id.exists' => 'El pedido seleccionado no existe.',
            'medication_id.required' => 'El identificador del medicamento es obligatorio.',
            'medication_id.integer' => 'El identificador del medicamento debe ser un número entero.',
            'medication_id.numeric' => 'El identificador del medicamento debe ser numérico.',
            'medication_id.min' => 'El identificador del medicamento debe ser mayor que cero.',
            'medication_id.exists' => 'El medicamento seleccionado no existe.',
            'sent_at.required' => 'La fecha de envío es obligatoria.',
            'sent_at.date' => 'La fecha de envío debe ser una fecha válida.',
            'sent_at.before_or_equal' => 'La fecha de envío debe ser anterior o igual al momento actual.',
            'channel.required' => 'Indica el canal de envío.',
            'channel.string' => 'El canal de envío debe ser texto.',
            'channel.in' => 'El canal de envío debe ser email o sms.',
        ];
    }
}
