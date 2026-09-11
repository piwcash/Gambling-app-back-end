<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SendCustomMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $subjectText,
        public string $bodyText
    ) {
    }

    public function build()
    {
        return $this->subject($this->subjectText)
            ->view('emails.admin-reply')
            ->with([
                'subjectText' => $this->subjectText,
                'bodyText' => $this->bodyText,
            ]);
    }
}
