<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SendAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'lot' => ['bail', 'required', 'string', 'max:255'],
            'order_ids' => ['bail', 'required', 'list', 'min:1'],
            'order_ids.*' => ['bail', 'required', 'integer', 'numeric', 'min:1', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'lot.required' => 'Ingresa el número de lote.',
            'lot.string' => 'El número de lote debe ser texto.',
            'lot.max' => 'El número de lote admite hasta 255 caracteres.',
            'order_ids.required' => 'Selecciona al menos un pedido.',
            'order_ids.list' => 'Envía los identificadores de los pedidos en una lista.',
            'order_ids.min' => 'Selecciona al menos un pedido.',
            'order_ids.*.required' => 'Cada pedido debe tener un identificador.',
            'order_ids.*.integer' => 'El identificador de cada pedido debe ser un número entero.',
            'order_ids.*.numeric' => 'El identificador de cada pedido debe ser numérico.',
            'order_ids.*.min' => 'El identificador de cada pedido debe ser mayor que cero.',
            'order_ids.*.distinct' => 'Cada pedido debe aparecer una sola vez en la lista.',
        ];
    }
}
