<p>Assalamu'alaikum Wr. Wb.</p>
<p>Yth. Bapak/Ibu {{ $applicant->guardian_name }},</p>
<p>Hasil pendaftaran PMBM atas nama {{ $applicant->full_name }} dengan nomor {{ $applicant->registration_number }} telah ditetapkan.</p>
@if($letterUrl)<p>Calon murid dinyatakan diterima. Silakan <a href="{{ $letterUrl }}">mengunduh surat keterangan diterima</a> dan menyelesaikan daftar ulang sesuai arahan panitia.</p>@else<p>Setelah mempertimbangkan proses penerimaan, madrasah belum dapat menerima pendaftaran ini. {{ $applicant->decision_note }}</p>@endif
<p>Wassalamu'alaikum Wr. Wb.<br>Panitia PMBM</p>
