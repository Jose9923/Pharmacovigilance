<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use Symfony\Component\Mime\Email;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;

/**
 * Construye las versiones HTML y de texto de un correo a partir del asunto y el cuerpo recibidos.
 */
class MessageMail extends Mailable
{
    private readonly string $title;

    /**
     * Conserva el texto original para usarlo en ambas versiones del correo.
     *
     * @param string $subject Asunto del mensaje.
     * @param string $body Texto para el destinatario.
     */
    public function __construct(string $subject, private readonly string $body)
    {
        $this->title = $subject;
    }

    /**
     * Define el asunto y conserva el texto original aunque Blade recorte espacios al renderizarlo.
     *
     * @return Envelope
     */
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

    /**
     * Selecciona las plantillas HTML y de texto y les entrega el asunto y el cuerpo.
     *
     * @return Content
     */
    public function content(): Content
    {
        return new Content(
            view: $this->view ?? 'emails.message',
            text: 'emails.message-text',
            with: ['title' => $this->title, 'body' => $this->body],
        );
    }

    /**
     * Aplica los estilos de email.css directamente al HTML para los lectores de correo.
     *
     * @return array{html: \Closure, text: string|null}
     */
    protected function buildView(): array
    {
        return [
            'html' => function (array $data): HtmlString {
                $html = $this->html ?? view($this->view, $data)->render();
                $css = File::get(public_path('css/email.css'));

                return new HtmlString((new CssToInlineStyles())->convert($html, $css));
            },
            'text' => $this->textView,
        ];
    }
}
