<p>Assalamu'alaikum Wr. Wb.</p>
<p>Yth. Bapak/Ibu {{ $applicant->guardian_name }},</p>
<p>Pendaftaran calon murid atas nama {{ $applicant->full_name }} telah kami terima.</p>
<p>Nomor pendaftaran: <strong>{{ $applicant->registration_number }}</strong></p>
<p>Kode akses status pribadi: <strong>{{ $token }}</strong></p>
<p>Jumlah biaya PMBM: Rp{{ number_format($applicant->total_fee, 0, ',', '.') }}. Pembayaran awal {{ $applicant->initial_payment_percent }}%: Rp{{ number_format($applicant->initial_payment_amount, 0, ',', '.') }}.</p>
<p><a href="{{ route('pmbm.receipt.pdf', ['applicant' => $applicant, 'token' => $token]) }}">Unduh tanda terima pendaftaran</a></p>
<p>Silakan mengikuti petunjuk pembayaran dari panitia. Tanda terima bukan surat keputusan diterima.</p>
<p>Wassalamu'alaikum Wr. Wb.<br>Panitia PMBM</p>
