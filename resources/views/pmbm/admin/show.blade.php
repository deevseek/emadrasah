<x-layouts.app title="Detail Pendaftar PMBM">
<div class="space-y-6">
<a href="{{ route('pmbm.admin.index') }}" class="text-emerald-900">← Pendaftar PMBM</a>
<div><h1 class="text-2xl font-bold">{{ $applicant->full_name }}</h1><p>{{ $applicant->registration_number }} · {{ ucfirst($applicant->registration_source) }} · {{ $applicant->period?->academicYear?->name ?? 'Tahun ajaran tidak tersedia' }} · {{ str_replace('_',' ',strtoupper($applicant->status->value)) }}</p></div>

@if($errors->any())<div class="rounded-lg bg-red-50 p-4 text-red-800">{{ $errors->first() }}</div>
@endif
<x-ui.card><h2 class="mb-3 font-bold">Identitas dan Orang Tua/Wali</h2><dl class="grid gap-3 md:grid-cols-2"><div><dt>Tempat dan tanggal lahir</dt><dd>{{ $applicant->birth_place }}, {{ $applicant->birth_date?->format('d-m-Y') }}</dd></div><div><dt>Jenis kelamin</dt><dd>{{ $applicant->gender === 'male' ? 'Laki-laki' : 'Perempuan' }}</dd></div><div><dt>Wali</dt><dd>{{ $applicant->guardian_name }}</dd></div><div><dt>Telepon</dt><dd>{{ $sensitive ? $applicant->guardian_phone : str_repeat('*', max(0, strlen((string)$applicant->guardian_phone)-4)).substr((string)$applicant->guardian_phone,-4) }}</dd></div>
@if($sensitive)<div><dt>Ayah</dt><dd>{{ $applicant->father_data['name'] ?? '—' }}</dd></div><div><dt>Ibu</dt><dd>{{ $applicant->mother_data['name'] ?? '—' }}</dd></div><div><dt>NIK</dt><dd>{{ $applicant->nik ?: '—' }}</dd></div><div><dt>Alamat</dt><dd>{{ $applicant->address_data['address'] ?? '—' }}</dd></div><div><dt>Kebutuhan khusus</dt><dd>{{ $applicant->additional_data['special_needs'] ?? '—' }}</dd></div><div><dt>Catatan kesehatan</dt><dd>{{ $applicant->additional_data['health_note'] ?? '—' }}</dd></div>
@endif
</dl></x-ui.card>

@can('pmbm.payment.view')<x-ui.card><h2 class="mb-3 font-bold">Pembayaran</h2><p>Total Rp{{ number_format($applicant->total_fee,0,',','.') }} · Minimum awal {{ $applicant->initial_payment_percent }}%: Rp{{ number_format($applicant->initial_payment_amount,0,',','.') }} · Diterima Rp{{ number_format($applicant->paid_amount,0,',','.') }} · Sisa Rp{{ number_format($applicant->remaining_amount,0,',','.') }}</p><div class="mt-4 space-y-3">
@foreach($applicant->payments as $payment)<div class="flex flex-wrap items-center gap-3 border-t pt-3"><span>Rp{{ number_format($payment->amount,0,',','.') }} · {{ $payment->status }}</span>
@if($payment->proof_path)<a class="text-emerald-900" href="{{ route('pmbm.admin.payment.proof',[$applicant,$payment]) }}">Bukti</a>
@endif
 
@if($payment->status==='pending')
@can('pmbm.payment.verify')<form method="post" action="{{ route('pmbm.admin.payment.verify',[$applicant,$payment]) }}">@csrf<input type="hidden" name="approved" value="1"><button class="btn btn-primary" onclick="return confirm('Verifikasi pembayaran ini?')">Verifikasi</button></form><form method="post" action="{{ route('pmbm.admin.payment.verify',[$applicant,$payment]) }}">@csrf<input type="hidden" name="approved" value="0"><button class="btn btn-secondary" onclick="return confirm('Tolak pembayaran ini?')">Tolak</button></form>
@endcan

@endif
</div>

@endforeach
</div>
@can('pmbm.payment.record')<form method="post" enctype="multipart/form-data" action="{{ route('pmbm.admin.payment.record',$applicant) }}" class="mt-5 flex flex-wrap gap-3">@csrf<input class="input" type="number" name="amount" min="1" placeholder="Nominal rupiah" required><select class="input" name="method"><option value="cash">Tunai</option><option value="transfer">Transfer</option><option value="other">Lainnya</option></select><input class="input" type="file" name="proof" accept=".pdf,.jpg,.jpeg,.png"><button class="btn btn-primary">Catat Pembayaran</button></form>
@endcan
</x-ui.card>
@endcan

@can('pmbm.fitting.view')<x-ui.card><h2 class="mb-3 font-bold">Fitting Seragam</h2>
@if($applicant->fitting)<p>Jadwal: {{ $applicant->fitting->scheduled_at->format('d-m-Y H:i') }} · {{ $applicant->fitting->location }}</p>
@endif
 
@if($applicant->status===\App\Enums\PmbmStatus::PaymentConfirmed)
@can('pmbm.fitting.manage')<form method="post" action="{{ route('pmbm.admin.fitting.schedule',$applicant) }}" class="mt-3 flex flex-wrap gap-3">@csrf<input class="input" type="datetime-local" name="scheduled_at" required><input class="input" name="location" placeholder="Lokasi"><button class="btn btn-primary">Jadwalkan</button></form>
@endcan
 
@elseif($applicant->status===\App\Enums\PmbmStatus::WaitingFitting)
@can('pmbm.fitting.manage')<form method="post" action="{{ route('pmbm.admin.fitting.complete',$applicant) }}" class="mt-3 grid gap-3 md:grid-cols-2">@csrf
@foreach(['shirt_size'=>'Ukuran baju','bottom_size'=>'Ukuran celana/rok','hijab_size'=>'Ukuran jilbab','shoe_size'=>'Ukuran sepatu','note'=>'Catatan'] as $field=>$label)<label>{{ $label }}<input class="input" name="{{ $field }}" 
@if(in_array($field,['shirt_size','bottom_size'])) required 
@endif
></label>
@endforeach
<button class="btn btn-primary">Selesaikan Fitting</button></form>
@endcan
 
@endif
</x-ui.card>
@endcan

@can('pmbm.document.view')
<x-ui.card>
    <h2 class="mb-3 font-bold">Verifikasi Dokumen</h2>
    @forelse($documentReviews as $review)
        @php($requirement = $review['requirement'])
        @php($document = $review['document'])
        <div class="border-t py-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="font-semibold">{{ $requirement->label }} @if($requirement->is_required)<span class="text-red-700">(Wajib)</span>@endif</p>
                    @if($document)
                        <p class="text-sm text-slate-600">Status: {{ str_replace('_', ' ', ucfirst($document->status)) }} · {{ basename($document->path) }}</p>
                    @else
                        <p class="text-sm text-amber-700">Belum ada berkas yang diunggah.</p>
                    @endif
                </div>
                @if($document)
                    <div class="flex flex-wrap gap-3">
                        <a class="text-emerald-900 underline" href="{{ route('pmbm.admin.document.preview', [$applicant, $document]) }}" target="_blank" rel="noopener">Lihat berkas</a>
                        <a class="text-emerald-900 underline" href="{{ route('pmbm.admin.document.download', [$applicant, $document]) }}">Unduh berkas</a>
                    </div>
                @endif
            </div>
            @if($document?->verification_note)
                <p class="mt-2 text-sm">Catatan verifikasi: {{ $document->verification_note }}</p>
            @endif
            @if($document?->verified_at)
                <p class="mt-1 text-sm text-slate-600">Diperiksa pada {{ $document->verified_at->format('d-m-Y H:i') }}</p>
            @endif
            @if($document && in_array($applicant->status->value, ['submitted', 'waiting_document_verification'], true))
                @can('pmbm.document.verify')
                    <form method="post" action="{{ route('pmbm.admin.document.verify', [$applicant, $document]) }}" class="mt-3 flex flex-wrap gap-2">
                        @csrf
                        <select class="input" name="status" required>
                            <option value="valid">Valid</option>
                            <option value="needs_revision">Perlu Perbaikan</option>
                            <option value="rejected">Ditolak</option>
                        </select>
                        <input class="input" name="verification_note" value="{{ $document->verification_note }}" placeholder="Catatan verifikasi">
                        <button class="btn btn-primary">Simpan Verifikasi</button>
                    </form>
                @endcan
            @endif
        </div>
    @empty
        <p class="text-sm text-slate-600">Belum ada persyaratan atau dokumen pendaftar yang tercatat.</p>
    @endforelse
</x-ui.card>
@endcan

@can('pmbm.interview.view')<x-ui.card><h2 class="mb-3 font-bold">Wawancara Orang Tua dan Anak</h2>
@if($applicant->interview)<p>Jadwal: {{ $applicant->interview->scheduled_at->format('d-m-Y H:i') }}</p>
@endif
 
@if($applicant->status===\App\Enums\PmbmStatus::DocumentVerified)
@can('pmbm.interview.manage')<form method="post" action="{{ route('pmbm.admin.interview.schedule',$applicant) }}" class="mt-3 flex gap-3">@csrf<input class="input" type="datetime-local" name="scheduled_at" required><button class="btn btn-primary">Jadwalkan</button></form>
@endcan
 
@elseif($applicant->status===\App\Enums\PmbmStatus::WaitingInterview)
@can('pmbm.interview.manage')<form method="post" action="{{ route('pmbm.admin.interview.complete',$applicant) }}" class="mt-3 space-y-3">@csrf
@foreach(($applicant->period?->interviewQuestions ?? collect())->where('is_active',true) as $question)<label class="block">{{ $question->question }}<textarea class="input" name="answers[{{ $question->id }}]"></textarea></label>
@endforeach
<label class="block">Catatan<textarea class="input" name="note"></textarea></label><label class="block">Rekomendasi<textarea class="input" name="recommendation"></textarea></label><button class="btn btn-primary" onclick="return confirm('Selesaikan wawancara?')">Selesaikan Wawancara</button></form>
@endcan

@endif
</x-ui.card>
@endcan

@can('pmbm.observation.view')<x-ui.card><h2 class="mb-3 font-bold">Observasi / Asesmen Diagnostik Kesiapan Belajar</h2>
@if($applicant->observation)<p>Hasil: {{ str_replace('_',' ',$applicant->observation->recommendation) }} · {{ $applicant->observation->note }}</p>
@endif
 
@if($applicant->status===\App\Enums\PmbmStatus::WaitingInterview)
@can('pmbm.observation.manage')<form method="post" action="{{ route('pmbm.admin.observation.store',$applicant) }}" class="mt-3 grid gap-3 md:grid-cols-2">@csrf<input class="input" type="date" name="observed_at" required>
@foreach(['komunikasi','interaksi','kemandirian','instruksi','adaptasi','pendampingan'] as $aspect)<label>{{ ucfirst($aspect) }}<input class="input" name="aspects[{{ $aspect }}]"></label>
@endforeach
<textarea class="input md:col-span-2" name="note" placeholder="Catatan"></textarea><select class="input" name="recommendation" required><option value="ready">Siap</option><option value="needs_support">Perlu Pendampingan</option><option value="follow_up_required">Perlu Observasi Lanjutan</option></select><button class="btn btn-primary">Simpan Observasi</button></form>
@endcan

@endif
</x-ui.card>
@endcan

@can('pmbm.decision.view')<x-ui.card><h2 class="mb-3 font-bold">Keputusan</h2>
@if($applicant->decision_at)<p>{{ $applicant->decision_note }}</p>
@endif
 
@if($applicant->status===\App\Enums\PmbmStatus::WaitingDecision)
@can('pmbm.decision.approve')<form method="post" action="{{ route('pmbm.admin.decision.store',$applicant) }}" class="space-y-3">@csrf<select class="input" name="decision"><option value="accepted">Diterima</option><option value="rejected">Tidak Diterima</option></select><textarea class="input" name="decision_note" placeholder="Keterangan untuk orang tua" required></textarea><textarea class="input" name="internal_note" placeholder="Catatan internal"></textarea><label class="flex gap-2"><input type="checkbox" name="confirm" value="1" required> Saya telah meninjau keputusan ini.</label><button class="btn btn-primary" onclick="return confirm('Tetapkan keputusan final?')">Tetapkan Keputusan</button></form>
@endcan

@endif
</x-ui.card>
@endcan

@can('pmbm.document-output.download')<x-ui.card><h2 class="mb-3 font-bold">Dokumen Surat</h2><a class="text-emerald-900" href="{{ route('pmbm.admin.application.pdf',$applicant) }}">Cetak Formulir Pendaftaran</a><a class="ml-4 text-emerald-900" href="{{ route('pmbm.admin.receipt.pdf',$applicant) }}">Unduh Tanda Terima PDF</a>
@if(in_array($applicant->status,[\App\Enums\PmbmStatus::Accepted,\App\Enums\PmbmStatus::Enrolled],true))<a class="ml-4 text-emerald-900" href="{{ route('pmbm.admin.acceptance.pdf',$applicant) }}">Unduh Surat Diterima</a>
@endif
</x-ui.card>
@endcan

@if($applicant->status===\App\Enums\PmbmStatus::Accepted && $applicant->payment_status==='paid')
@can('pmbm.enrollment.convert')<x-ui.card><form method="post" action="{{ route('pmbm.admin.enroll',$applicant) }}">@csrf<button class="btn btn-primary" onclick="return confirm('Daftarkan calon murid ini sebagai siswa aktif?')">Daftarkan sebagai Siswa</button></form></x-ui.card>
@endcan

@endif
<x-ui.card><h2 class="mb-3 font-bold">Riwayat Status</h2><ul class="space-y-2">
@foreach($applicant->histories as $history)<li>{{ $history->created_at }} · {{ str_replace('_',' ',strtoupper($history->to_status)) }}</li>
@endforeach
</ul></x-ui.card>
</div></x-layouts.app>
