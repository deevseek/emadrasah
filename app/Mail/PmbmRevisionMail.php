<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\PmbmApplicant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PmbmRevisionMail extends Mailable
{
    use Queueable, SerializesModels;
    public function __construct(public PmbmApplicant $applicant, public string $documentLabel, public ?string $note) {}
    public function envelope(): Envelope { return new Envelope(subject: '[PMBM] Perbaikan Berkas '.$this->applicant->registration_number); }
    public function content(): Content { return new Content(view: 'emails.pmbm-revision'); }
}
