<!doctype html><html lang="id"><head><meta charset="utf-8"></head><body>
@include('pmbm.pdf.header')
<div class="title">SURAT KETERANGAN DITERIMA</div>
<p>Nomor: {{ str_replace('PMBM-', 'SK-PMBM-', $applicant->registration_number) }}</p>
<p>Panitia Penerimaan Murid Baru Madrasah menyatakan bahwa:</p>
<table class="data"><tr><td>Nama calon murid</td><td>: {{ $applicant->full_name }}</td></tr><tr><td>Nomor pendaftaran</td><td>: {{ $applicant->registration_number }}</td></tr><tr><td>Tahun pelajaran</td><td>: {{ $applicant->period->academicYear->name }}</td></tr></table>
<p><strong>DINYATAKAN DITERIMA</strong> sebagai calon murid {{ $school?->name ?? 'madrasah' }}. Orang tua/wali dimohon menyelesaikan proses daftar ulang sesuai ketentuan madrasah.</p>
<p class="small">Kode verifikasi: {{ $code }} · {{ route('pmbm.verify', ['code' => $code, 'number' => $applicant->registration_number, 'type' => 'acceptance']) }}</p>
<div class="sign">{{ $school?->city ?? 'Demak' }}, {{ $applicant->decision_at?->translatedFormat('d F Y') ?? now()->translatedFormat('d F Y') }}<br>Kepala Madrasah<br><br><br><strong>{{ $school?->head_name ?? '________________________' }}</strong></div>
</body></html>
