<?php

namespace App\Mail;

use App\Services\EmailOtp;
use Illuminate\Mail\Mailable;

class OtpMail extends Mailable
{
    public function __construct(public string $code, public string $purpose) {}

    public function build(): self
    {
        return $this
            ->subject("{$this->code} is your Tracely code")
            ->view('emails.otp', [
                'intro' => $this->purpose === 'register'
                    ? 'Use this code to confirm your email and finish signing up for Tracely.'
                    : 'Use this code to set a new Tracely password.',
                'minutes' => EmailOtp::MINUTES,
            ]);
    }
}
