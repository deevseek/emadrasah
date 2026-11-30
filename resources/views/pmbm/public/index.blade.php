<x-layouts.public title="PMBM — Penerimaan Murid Baru">
<main class="wrap py-12 text-slate-800">
    <a href="/" class="text-emerald-900">← Beranda Madrasah</a>
    <div class="mt-8 rounded-3xl bg-emerald-950 p-8 text-white">
        <p class="text-sm font-bold uppercase tracking-widest text-amber-300">MI Muslimat NU Demak</p>
        <h1 class="mt-3 text-3xl font-bold">Penerimaan Murid Baru Madrasah</h1>
        <p class="mt-3">Tahun Pelajaran {{ $period?->academicYear?->name ?? 'Belum ditetapkan' }}</p>
        @if($period)<p class="mt-2">Pendaftaran: {{ $period->opens_at?->translatedFormat('d F Y') ?? 'Sesuai pengumuman' }} – {{ $period->closes_at?->translatedFormat('d F Y') ?? 'Sesuai pengumuman' }}</p>@endif
        <div class="mt-6 flex flex-wrap gap-3">
            @if($period)<a class="rounded-xl bg-white px-5 py-3 font-bold text-emerald-950" href="{{ route('pmbm.public.create') }}">Daftar Online</a>@endif
            <a class="rounded-xl border border-white px-5 py-3 font-bold" href="{{ route('pmbm.status') }}">Cek Status Pendaftaran</a>
        </div>
    </div>
    <div class="mt-8 grid gap-5 md:grid-cols-3">
        <section class="rounded-2xl border p-6"><h2 class="font-bold text-emerald-950">Persyaratan</h2><p class="mt-2 whitespace-pre-line">{{ $period?->requirements ?: 'Silakan hubungi panitia untuk informasi persyaratan.' }}</p></section>
        <section class="rounded-2xl border p-6"><h2 class="font-bold text-emerald-950">Kuota</h2><p class="mt-2">{{ $period?->quota ? $period->quota.' calon murid' : 'Informasi kuota melalui panitia.' }}</p></section>
        <section class="rounded-2xl border p-6"><h2 class="font-bold text-emerald-950">Kontak panitia</h2><p class="mt-2">{{ $period?->contact ?: 'Silakan menghubungi madrasah.' }}</p></section>
    </div>
    @if($period)<section class="mt-8 rounded-2xl border p-6"><h2 class="font-bold text-emerald-950">Rincian Biaya PMBM</h2><ul class="mt-3 space-y-2">@foreach($period->feeItems->where('is_active',true) as $item)<li class="flex justify-between gap-4"><span>{{ $item->label }}{{ $item->applies_to==='all' ? '' : ' ('.($item->applies_to==='male'?'Putra':'Putri').')' }}</span><span>Rp{{ number_format($item->amount,0,',','.') }}</span></li>@endforeach</ul><p class="mt-3 text-sm">Pembayaran awal minimum {{ $period->minimum_initial_payment_percent }}% dari biaya yang berlaku.</p></section>@endif
    <section class="mt-8 rounded-2xl bg-slate-50 p-6"><h2 class="font-bold text-emerald-950">Alur pendaftaran</h2><p class="mt-2">Isi formulir → verifikasi berkas → fitting seragam → wawancara dan observasi kesiapan belajar → penetapan hasil → daftar ulang.</p></section>
</main>
</x-layouts.public>
