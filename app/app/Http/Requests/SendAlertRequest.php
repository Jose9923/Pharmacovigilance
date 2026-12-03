<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class SendAlertRequest extends FormRequest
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
            'order_ids' => ['bail', 'required', 'list', 'min:1'],
            'order_ids.*' => ['bail', 'required', 'integer', 'numeric', 'min:1', 'distinct'],
            'channels' => ['sometimes', 'bail', 'required', 'list', 'min:1', 'max:2'],
            'channels.*' => ['bail', 'required', 'string', 'distinct:strict', 'in:email,sms'],
            'subject' => ['sometimes', 'bail', 'required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'body' => ['sometimes', 'bail', 'required', 'string', 'max:20000'],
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
            'order_ids.required' => 'Selecciona al menos un pedido.',
            'order_ids.list' => 'Envía los identificadores de los pedidos en una lista.',
            'order_ids.min' => 'Selecciona al menos un pedido.',
            'order_ids.*.required' => 'Cada pedido debe tener un identificador.',
            'order_ids.*.integer' => 'El identificador de cada pedido debe ser un número entero.',
            'order_ids.*.numeric' => 'El identificador de cada pedido debe ser numérico.',
            'order_ids.*.min' => 'El identificador de cada pedido debe ser mayor que cero.',
            'order_ids.*.distinct' => 'Cada pedido debe aparecer una sola vez en la lista.',
            'channels.required' => 'Selecciona al menos un canal.',
            'channels.list' => 'Envía los canales en una lista.',
            'channels.min' => 'Selecciona al menos un canal.',
            'channels.max' => 'Selecciona como máximo dos canales.',
            'channels.*.required' => 'Indica el nombre del canal.',
            'channels.*.string' => 'El canal debe ser texto.',
            'channels.*.distinct' => 'Cada canal debe aparecer una sola vez.',
            'channels.*.in' => 'Los canales disponibles son email y sms.',
            'subject.required' => 'Escribe el asunto del correo.',
            'subject.string' => 'El asunto debe ser texto.',
            'subject.max' => 'El asunto admite hasta 255 caracteres.',
            'subject.not_regex' => 'El asunto debe escribirse en una sola línea y sin caracteres de control.',
            'body.required' => 'Escribe el cuerpo del correo.',
            'body.string' => 'El cuerpo del correo debe ser texto.',
            'body.max' => 'El cuerpo del correo admite hasta 20000 caracteres.',
        ];
    }
}
