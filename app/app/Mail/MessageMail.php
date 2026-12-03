<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use Symfony\Component\Mime\Email;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;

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
            view: $this->view ?? 'emails.message',
            text: 'emails.message-text',
            with: ['title' => $this->title, 'body' => $this->body],
        );
    }

    protected function buildView(): array
    {
        return [
            'html' => function (array $data): HtmlString {
                $html = $this->html ?? view($this->view, $data)->render();
                $css = File::get(public_path('css/email.css'));

                return new HtmlString((new CssToInlineStyles)->convert($html, $css));
            },
            'text' => $this->textView,
        ];
    }
}
