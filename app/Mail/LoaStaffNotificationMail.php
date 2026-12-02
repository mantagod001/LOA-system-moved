<?php

namespace App\Mail;

use App\Models\LoaRequest;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LoaStaffNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $reviewUrl;

    public function __construct(
        public LoaRequest $loa,
        public User $recipient,
    ) {
        $this->reviewUrl = route('staff.loa.show', $this->loa);
    }

    public function envelope(): Envelope
    {
        $kind = $this->loa->isUpdate()
            ? 'Early Return Update'
            : ($this->loa->isExtension() ? 'Leave Extension' : 'New LOA Request');

        return new Envelope(
            subject: "{$kind} — {$this->loa->control_number} | Action Required",
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.loa-staff-notification',
            text: 'emails.loa-staff-notification-text',
        );
    }
}
