<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class EventiaNotificationMail extends Mailable
{
    public function __construct(
        private readonly string $title,
        private readonly ?string $eventTitle,
        private readonly string $body,
        private readonly string $actionLabel,
        private readonly string $actionUrl,
        private readonly string $reason,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::cleanSubject($this->title));
    }

    public static function cleanSubject(string $subject): string
    {
        return trim(str_replace(["\r", "\n"], ' ', $subject));
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.eventia-notification',
            text: 'emails.eventia-notification-text',
            with: [
                'title' => $this->envelope()->subject,
                'eventTitle' => $this->eventTitle,
                'body' => $this->body,
                'actionLabel' => $this->actionLabel,
                'actionUrl' => $this->actionUrl,
                'reason' => $this->reason,
            ],
        );
    }
}
