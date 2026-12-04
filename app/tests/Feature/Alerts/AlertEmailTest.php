<?php

namespace Tests\Feature\Alerts;

use App\Mail\MessageMail;
use App\Models\Medication;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;

class AlertEmailTest extends AlertTestCase
{
    public function test_a_custom_email_subject_keeps_the_lot_guidance_and_pharmacy_message(): void
    {
        $subject = 'Notice <2026> & details';
        $lot = 'LOT<&42>';
        $this->customer->update(['name' => 'Mary <Jones>']);
        $this->medication->update(['name' => 'Product <A> & B', 'lot_number' => $lot]);
        $orderId = $this->createOrder();

        $response = $this->postJson('/api/alerts/send', [
            'lot' => $lot,
            'order_ids' => [$orderId],
            'subject' => $subject,
            'body' => self::EMAIL_MESSAGE,
        ]);

        $response->assertAccepted();
        $this->runEmailWorker();
        $email = $this->sentEmails()->sole()->getOriginalMessage();
        $html = $email->getHtmlBody();
        $text = $email->getTextBody();
        $this->assertSame($subject, $email->getSubject());
        $this->assertStringContainsString('Your pharmacy has issued a safety alert for lot '.$lot, $text);

        foreach ([$this->customer->name, $this->medication->name, $lot] as $field) {
            $this->assertStringContainsString(e($field), $html);
            $this->assertStringNotContainsString($field, $html);
            $this->assertStringContainsString($field, $text);
        }

        $this->assertStringContainsString(e($subject), $html);
        $this->assertMatchesRegularExpression('/<li\b[^>]*>Product &lt;A&gt; &amp; B<\/li>/', $html);
        $this->assertMatchesRegularExpression('/class="email-guidance-content"[^>]*style="[^"]*border-left:/', $html);
        $this->assertStringContainsString(self::EMAIL_MESSAGE, $html);
    }

    #[DataProvider('emptyEmailMessages')]
    public function test_missing_email_text_prevents_delivery_on_all_requested_channels(array $fields): void
    {
        Http::fake();
        $orderId = $this->createOrder();

        $this->postJson('/api/alerts/send', ['lot' => self::LOT, 'order_ids' => [$orderId]] + $fields)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');

        $this->assertCount(0, $this->sentEmails());
        Http::assertNothingSent();
        $this->assertDatabaseCount('alerts', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public static function emptyEmailMessages(): array
    {
        return [
            'default email channel without body' => [[]],
            'email with empty body' => [['channels' => ['email'], 'body' => '']],
            'both channels with only whitespace' => [['channels' => ['sms', 'email'], 'body' => " \t\n "]],
        ];
    }

    public function test_custom_multiline_body_is_plain_text_and_keeps_the_default_subject(): void
    {
        $body = "Consulte <indicaciones> & horarios.\nLlame a la farmacia.";
        $this->medication->update(['name' => 'Producto Alfa']);
        $secondMedication = Medication::query()->create(['name' => 'Producto Beta', 'lot_number' => self::LOT]);
        $orderIds = [$this->createOrder(), $this->createOrder(medication: $secondMedication)];

        $response = $this->postJson('/api/alerts/send', [
            'lot' => self::LOT,
            'order_ids' => $orderIds,
            'body' => $body,
        ]);

        $response->assertAccepted();
        $this->runEmailWorker();
        $email = $this->sentEmails()->sole()->getOriginalMessage();
        $html = $email->getHtmlBody();
        $text = $email->getTextBody();
        $this->assertSame('Medication safety alert', $email->getSubject());
        $this->assertStringContainsString($body, $text);
        $this->assertStringContainsString('Message from your pharmacy', $html);
        $this->assertMatchesRegularExpression('/Consulte &lt;indicaciones&gt; &amp; horarios\.<br\s*\/?>\s*Llame a la farmacia\./', $html);
        $this->assertStringNotContainsString('<indicaciones>', $html);

        foreach ([$text, $html] as $version) {
            $this->assertStringContainsString('Your pharmacy has issued a safety alert for lot', $version);
            $this->assertStringContainsString(self::LOT, $version);
            $this->assertStringContainsString('Producto Alfa', $version);
            $this->assertStringContainsString('Producto Beta', $version);
            $this->assertStringContainsString('Contact the pharmacy', $version);
        }
    }

    public function test_generic_mail_still_renders_arbitrary_subject_and_body(): void
    {
        $subject = 'Office <hours>';
        $body = "\nFirst & second\nFinal <line>\n";
        $message = new MessageMail($subject, $body);

        $preview = $message->render();

        $this->assertMatchesRegularExpression('/class="email-header"[^>]*style="[^"]*background-color:/', $preview);
        $this->assertStringNotContainsString('<link', $preview);

        Mail::to($this->customer->email)->send($message);

        $email = $this->sentEmails()->sole()->getOriginalMessage();
        $html = $email->getHtmlBody();
        $this->assertSame($preview, $html);
        $this->assertSame($subject, $email->getSubject());
        $this->assertSame($body, $email->getTextBody());
        $this->assertStringContainsString(e($subject), $html);
        $this->assertStringContainsString(nl2br(e($body), false), $html);
        $this->assertStringNotContainsString('Medications in this lot', $html);
    }

    #[DataProvider('subjectLineBreaks')]
    public function test_a_line_break_in_the_subject_prevents_delivery(string $lineBreak): void
    {
        $orderId = $this->createOrder();
        $subject = 'Aviso'.$lineBreak.'Segunda línea';

        $response = $this->postJson('/api/alerts/send', [
            'lot' => self::LOT,
            'order_ids' => [$orderId],
            'subject' => $subject,
            'body' => self::EMAIL_MESSAGE,
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('subject');
        $this->assertCount(0, $this->sentEmails());
        $this->assertDatabaseCount('alerts', 0);
    }

    public static function subjectLineBreaks(): array
    {
        return [
            'CR' => ["\r"],
            'LF' => ["\n"],
            'CRLF' => ["\r\n"],
        ];
    }
}
