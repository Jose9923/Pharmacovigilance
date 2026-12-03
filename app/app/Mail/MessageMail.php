<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Symfony\Component\Mime\Email;

class MessageMail extends Mailable
{
    private readonly string $title;

    public function __construct(string $subject, private readonly string $body)
    {
        $this->title = $subject;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->title,
            using: [function (Email $message): void {
                // Blade recorta el espacio inicial de la vista de texto al renderizarla.
                if ($message->getTextBody() !== $this->body) {
                    $message->text($this->body);
                }
            }],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.message',
            text: 'emails.message-text',
            with: ['title' => $this->title, 'body' => $this->body],
        );
    }
}
