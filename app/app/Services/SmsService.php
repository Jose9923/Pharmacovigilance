<?php

namespace App\Services;

use App\Exceptions\AlertDeliveryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class SmsService
{
    public function send(?string $phone, string $lot): string
    {
        $recipient = str_replace([' ', '-', '(', ')'], '', $phone ?? '');

        if (! preg_match('/^\+[1-9][0-9]{1,14}\z/', $recipient)) {
            return 'invalid_phone';
        }

        $sid = config('services.twilio.sid');
        $token = config('services.twilio.token');
        $from = config('services.twilio.from');

        if (blank($sid) || blank($token) || blank($from)) {
            return 'not_configured';
        }

        $url = 'https://api.twilio.com/2010-04-01/Accounts/'.rawurlencode($sid).'/Messages.json';

        try {
            $response = Http::asForm()
                ->withBasicAuth($sid, $token)
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout(8)
                ->post($url, [
                    'From' => $from,
                    'To' => $recipient,
                    'Body' => "La farmacia ha emitido una alerta sobre el lote {$lot} de su compra. Contacte a la farmacia para recibir indicaciones.",
                ]);
        } catch (ConnectionException) {
            throw new AlertDeliveryException('No se pudo conectar con el proveedor de SMS.');
        }

        $messageSid = $response->json('sid');

        if ($response->status() !== 201 || ! is_string($messageSid)
            || ! preg_match('/^(SM|MM)[0-9a-fA-F]{32}\z/', $messageSid)
            || in_array($response->json('status'), ['failed', 'undelivered', 'canceled'], true)) {
            throw new AlertDeliveryException('El proveedor no aceptó el SMS.');
        }

        return 'sent';
    }
}
