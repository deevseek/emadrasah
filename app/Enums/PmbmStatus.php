<?php

declare(strict_types=1);

namespace App\Enums;

enum PmbmStatus: string
{
    case Draft = 'draft';
    case FormSubmitted = 'form_submitted';
    case Submitted = 'submitted';
    case WaitingPayment = 'waiting_payment';
    case PaymentVerification = 'payment_verification';
    case PaymentConfirmed = 'payment_confirmed';
    case InitialPaymentVerified = 'initial_payment_verified';
    case Legacy = '__legacy__';
    case WaitingFitting = 'waiting_fitting';
    case FittingCompleted = 'fitting_completed';
    case WaitingDocumentVerification = 'waiting_document_verification';
    case DocumentVerified = 'document_verified';
    case WaitingInterview = 'waiting_interview';
    case InterviewCompleted = 'interview_completed';
    case WaitingDecision = 'waiting_decision';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Enrolled = 'enrolled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft', self::FormSubmitted, self::Submitted => 'Formulir Dikirim',
            self::WaitingPayment => 'Menunggu Pembayaran', self::PaymentVerification => 'Verifikasi Pembayaran',
            self::PaymentConfirmed => 'Pembayaran Terkonfirmasi', self::InitialPaymentVerified => 'Pembayaran Awal Terverifikasi', self::Legacy => 'Status lama', self::WaitingFitting => 'Menunggu Fitting',
            self::FittingCompleted => 'Fitting Selesai', self::WaitingDocumentVerification => 'Verifikasi Dokumen',
            self::DocumentVerified => 'Dokumen Terverifikasi', self::WaitingInterview => 'Menunggu Wawancara',
            self::InterviewCompleted => 'Wawancara Selesai', self::WaitingDecision => 'Menunggu Keputusan',
            self::Accepted => 'Diterima', self::Rejected => 'Tidak Diterima', self::Enrolled => 'Menjadi Siswa',
        };
    }

    public function next(): array
    {
        return match ($this) {
            self::Draft => [self::FormSubmitted],
            self::FormSubmitted => [self::WaitingPayment],
            self::Submitted => [self::WaitingPayment, self::WaitingDocumentVerification],
            self::WaitingPayment => [self::PaymentVerification],
            self::PaymentVerification => [self::PaymentConfirmed, self::WaitingPayment],
            self::PaymentConfirmed, self::InitialPaymentVerified => [self::WaitingFitting],
            self::Legacy => [],
            self::WaitingFitting => [self::FittingCompleted],
            self::FittingCompleted => [self::WaitingDocumentVerification],
            self::WaitingDocumentVerification => [self::DocumentVerified],
            self::DocumentVerified => [self::WaitingInterview],
            self::WaitingInterview => [self::InterviewCompleted],
            self::InterviewCompleted => [self::WaitingDecision],
            self::WaitingDecision => [self::Accepted, self::Rejected],
            self::Accepted => [self::Enrolled],
            self::Rejected, self::Enrolled => [],
        };
    }
}
