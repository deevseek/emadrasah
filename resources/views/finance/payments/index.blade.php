<x-layouts.app title="Pembayaran Siswa">
    <x-ui.page-header title="Pembayaran Siswa" subtitle="Riwayat pembayaran siswa dan pemasukan pendaftaran siswa baru (PMBM).">
        <x-slot:actions>
            @can('finance.payment.create-manual')
                <x-ui.button :href="route('finance.payments.create')">Catat Pembayaran</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>
    <x-ui.card>
        <form class="flex flex-wrap gap-3">
            <x-ui.input name="search" label="Nama / NIS / NISN / No. PMBM" :value="request('search')" />
            <x-ui.select name="source" label="Sumber">
                <option value="">Semua</option>
                <option value="manual" @selected(request('source') === 'manual')>Tagihan / Manual</option>
                <option value="pmbm" @selected(request('source') === 'pmbm')>PMBM (Siswa Baru)</option>
                <option value="bri_callback" @selected(request('source') === 'bri_callback')>BRI Callback</option>
            </x-ui.select>
            <x-ui.select name="method" label="Metode">
                <option value="">Semua</option>
                <option value="cash" @selected(request('method') === 'cash')>Tunai</option>
                <option value="bank_transfer" @selected(request('method') === 'bank_transfer')>Transfer manual</option>
                <option value="bri_briva" @selected(request('method') === 'bri_briva')>BRI / BRIVA</option>
                <option value="bri_qris" @selected(request('method') === 'bri_qris')>BRI QRIS</option>
                <option value="other" @selected(request('method') === 'other')>Lainnya</option>
            </x-ui.select>
            <div class="self-end">
                <x-ui.button type="submit">Filter</x-ui.button>
            </div>
        </form>
    </x-ui.card>
    <x-ui.card class="mt-4">
        <x-ui.table :headers="['Nomor', 'Tanggal', 'Pembayar', 'Sumber / Referensi', 'Metode', 'Nominal', 'Aksi']">
            @forelse($payments as $p)
                <tr>
                    <td>{{ $p->payment_number }}</td>
                    <td>{{ $p->paid_at->translatedFormat('d F Y H:i') }}</td>
                    <td>{{ $p->payer_name }}</td>
                    <td>
                        @if($p->is_pmbm)
                            <x-ui.badge>PMBM</x-ui.badge>
                        @endif
                        {{ $p->reference_label }}
                    </td>
                    <td>{{ str($p->payment_method)->replace('_', ' ')->title() }}</td>
                    <td>Rp {{ number_format((float) $p->amount, 0, ',', '.') }}</td>
                    <td><a href="{{ route('finance.payments.show', $p) }}">Detail</a></td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state title="Belum ada pembayaran" /></td></tr>
            @endforelse
        </x-ui.table>
        {{ $payments->links() }}
    </x-ui.card>
</x-layouts.app>
