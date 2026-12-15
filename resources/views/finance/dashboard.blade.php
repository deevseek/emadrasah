<x-layouts.app title="Dashboard Keuangan">
    <x-ui.page-header title="Dashboard Keuangan" subtitle="Ringkasan tagihan dan pembayaran siswa serta pemasukan pendaftaran siswa baru (PMBM) berdasarkan transaksi aktual." />
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach($stats as $label => $value)
            <x-ui.card>
                <p class="text-sm text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-2xl font-bold text-emerald-950">{{ str_contains(strtolower($label), 'siswa') || str_contains(strtolower($label), 'tagihan lunas') || str_contains(strtolower($label), 'belum lunas') || str_contains(strtolower($label), 'jatuh tempo') ? number_format((int) $value, 0, ',', '.') : 'Rp '.number_format((float) $value, 0, ',', '.') }}</p>
            </x-ui.card>
        @endforeach
    </div>
    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <x-ui.card>
            <h2 class="font-bold">Pembayaran 12 Bulan Terakhir</h2>
            <div class="mt-4 flex h-48 items-end gap-2">
                @php($max = max(1, (float) $series->max('total')))
                @foreach($series as $point)
                    <div class="flex flex-1 flex-col items-center gap-1">
                        <span class="text-xs">{{ number_format((float) $point['total'] / 1000000, 1, ',', '.') }}jt</span>
                        <div class="w-full rounded-t bg-emerald-800" style="height:{{ max(2, (float) $point['total'] / $max * 130) }}px"></div>
                        <span class="text-[10px]">{{ str($point['label'])->substr(0, 3) }}</span>
                    </div>
                @endforeach
            </div>
        </x-ui.card>
        <x-ui.card>
            <h2 class="font-bold">Ringkasan</h2>
            <h3 class="mt-4 text-sm font-semibold">Sumber Pemasukan</h3>
            @foreach(['manual' => 'SPP / Tagihan Manual', 'pmbm' => 'Pendaftaran Siswa Baru (PMBM)', 'bri_callback' => 'BRI Otomatis'] as $key => $label)
                <div class="flex justify-between border-b py-2">
                    <span>{{ $label }}</span>
                    <b>Rp {{ number_format((float) ($sources[$key] ?? 0), 0, ',', '.') }}</b>
                </div>
            @endforeach
            <h3 class="mt-4 text-sm font-semibold">Metode Pembayaran</h3>
            @foreach(['cash' => 'Tunai', 'bank_transfer' => 'Transfer manual', 'bri_briva' => 'BRI / BRIVA', 'bri_qris' => 'BRI QRIS', 'other' => 'Lainnya'] as $key => $label)
                <div class="flex justify-between border-b py-2">
                    <span>{{ $label }}</span>
                    <b>Rp {{ number_format((float) ($methods[$key] ?? 0), 0, ',', '.') }}</b>
                </div>
            @endforeach
            <h3 class="mt-4 text-sm font-semibold">Status Tagihan</h3>
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach(['open', 'partial', 'paid', 'overdue'] as $s)
                    <x-ui.badge>{{ ucfirst($s) }}: {{ $statuses[$s] ?? 0 }}</x-ui.badge>
                @endforeach
            </div>
        </x-ui.card>
        <x-ui.card>
            <h2 class="mb-3 font-bold">Pembayaran Terbaru</h2>
            @forelse($recent as $p)
                <div class="flex justify-between border-b py-2 text-sm">
                    <span>
                        {{ $p->payer_name }}
                        @if($p->is_pmbm)
                            <x-ui.badge>PMBM</x-ui.badge>
                        @endif
                        <br><small>{{ $p->paid_at->translatedFormat('d M Y H:i') }} · {{ $p->reference_label }}</small>
                    </span>
                    <b>Rp {{ number_format((float) $p->amount, 0, ',', '.') }}</b>
                </div>
            @empty
                <x-ui.empty-state title="Belum ada pembayaran" />
            @endforelse
        </x-ui.card>
        <x-ui.card>
            <h2 class="mb-3 font-bold">Jatuh Tempo Terdekat</h2>
            @forelse($due as $i)
                <div class="flex justify-between border-b py-2 text-sm">
                    <span>{{ $i->student?->full_name }}<br><small>{{ $i->due_date->translatedFormat('d F Y') }}</small></span>
                    <b>Rp {{ number_format((float) $i->outstanding_amount, 0, ',', '.') }}</b>
                </div>
            @empty
                <x-ui.empty-state title="Tidak ada tagihan tertunggak" />
            @endforelse
        </x-ui.card>
    </div>
</x-layouts.app>