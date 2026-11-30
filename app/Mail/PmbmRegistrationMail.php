<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\PmbmApplicant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PmbmRegistrationMail extends Mailable
{
    use Queueable, SerializesModels;
    public function __construct(public PmbmApplicant $applicant, public string $token) {}
    public function envelope(): Envelope { return new Envelope(subject: '[TANDA TERIMA PMBM] Pendaftaran '.$this->applicant->registration_number); }
    public function content(): Content { return new Content(view: 'emails.pmbm-registration'); }
}
