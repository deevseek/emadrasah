<!doctype html><html lang="id"><head><meta charset="utf-8"></head><body>
@include('pmbm.pdf.header')
<div class="title">TANDA TERIMA PENDAFTARAN PMBM</div>
<p style="text-align:center">Tahun Pelajaran {{ $applicant->period?->academicYear?->name ?? 'Tahun ajaran tidak tersedia' }}</p>
<table class="data"><tr><td>Nomor pendaftaran</td><td>: {{ $applicant->registration_number }}</td></tr><tr><td>Tanggal pendaftaran</td><td>: {{ $applicant->submitted_at->format('d-m-Y H:i') }}</td></tr><tr><td>Metode</td><td>: {{ strtoupper($applicant->registration_source) }}</td></tr><tr><td>Nama calon murid</td><td>: {{ $applicant->full_name }}</td></tr><tr><td>NIK</td><td>: {{ $applicant->nik ?? '—' }}</td></tr><tr><td>Tempat/tanggal lahir</td><td>: {{ $applicant->birth_place }}, {{ $applicant->birth_date->format('d-m-Y') }}</td></tr><tr><td>Orang tua/wali</td><td>: {{ $applicant->guardian_name }}</td></tr><tr><td>Nomor HP</td><td>: {{ $applicant->guardian_phone }}</td></tr><tr><td>Status</td><td>: {{ str_replace('_', ' ', strtoupper($applicant->status->value)) }}</td></tr><tr><td>Total biaya PMBM</td><td>: Rp{{ number_format($applicant->total_fee, 0, ',', '.') }}</td></tr><tr><td>Pembayaran awal {{ $applicant->initial_payment_percent }}%</td><td>: Rp{{ number_format($applicant->initial_payment_amount, 0, ',', '.') }}</td></tr></table>
<p>Dokumen diterima: {{ $applicant->documents->pluck('requirement.label')->filter()->join(', ') ?: 'Belum ada' }}.</p>
<p>Dokumen ini adalah bukti pendaftaran dan bukan surat keputusan diterima.</p>
<p class="small">Kode verifikasi: {{ $code }} · {{ route('pmbm.verify', ['code' => $code, 'number' => $applicant->registration_number, 'type' => 'receipt']) }}</p>
<div class="sign">{{ $school?->city ?? 'Demak' }}, {{ now()->translatedFormat('d F Y') }}<br>Panitia PMBM<br><br><br>________________________</div>
</body></html>
