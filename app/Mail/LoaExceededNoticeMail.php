<?php

namespace App\Mail;

use App\Models\LoaRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LoaExceededNoticeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public LoaRequest $loa,
        public string $statusUrl,
        public string $extendUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Notice: LOA Expected Return Date Exceeded — {$this->loa->control_number} | EVSU Ormoc Campus",
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.loa-exceeded-notice',
            text: 'emails.loa-exceeded-notice-text',
        );
    }
}
