<?php

namespace App\Services;

use App\Exceptions\AlertDeliveryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Envía avisos de seguridad por SMS mediante la API de Twilio.
 */
class SmsService
{
    /**
     * Envía el aviso del lote o el mensaje predefinido que admite el modo de prueba.
     *
     * @param string|null $phone Teléfono del cliente con prefijo internacional, cuando está registrado.
     * @param string $lot Número del lote afectado.
     *
     * @return 'sent'|'invalid_phone'|'not_configured'
     *
     * @throws AlertDeliveryException Si Twilio no confirma que aceptó el mensaje.
     */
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

        $url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json';
        $body = config('services.twilio.trial_mode')
            ? 'sms_customer_support'
            : "Your pharmacy has issued a safety alert for lot {$lot} in your purchase. "
                . 'Contact your pharmacy for guidance.';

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
                    'Body' => $body,
                ]);
        } catch (ConnectionException) {
            throw new AlertDeliveryException('Could not connect to the SMS provider.');
        }

        $messageSid = $response->json('sid');

        if (
            $response->status() !== 201 || ! is_string($messageSid)
            || ! preg_match('/^(SM|MM)[0-9a-fA-F]{32}\z/', $messageSid)
            || in_array($response->json('status'), ['failed', 'undelivered', 'canceled'], true)
        ) {
            throw new AlertDeliveryException('The SMS provider did not accept the message.');
        }

        return 'sent';
    }
}
