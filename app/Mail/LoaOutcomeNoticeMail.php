<?php

namespace App\Mail;

use App\Models\LoaRequest;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LoaOutcomeNoticeMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $recordUrl;

    public function __construct(
        public LoaRequest $loa,
        public User $recipient,
        public string $outcome = 'approved',
    ) {
        $this->recordUrl = route('staff.loa.show', $this->loa);
    }

    public function envelope(): Envelope
    {
        $kind = $this->loa->isUpdate()
            ? 'Early Return Update'
            : ($this->loa->isExtension() ? 'Leave Extension' : 'LOA Request');

        return new Envelope(
            subject: "{$kind} Approved — {$this->loa->control_number} | For Office Record",
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.loa-outcome-notice',
            text: 'emails.loa-outcome-notice-text',
        );
    }
}
