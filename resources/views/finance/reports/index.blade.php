<x-layouts.app title="Laporan Keuangan Siswa">
    <x-ui.page-header title="Laporan Keuangan Siswa" subtitle="Rekap tagihan, pembayaran SPP, pemasukan PMBM, tunggakan, kelas, bulan, dan metode.">
        <x-slot:actions>
            <x-ui.button type="button" onclick="window.print()">Cetak</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>
    <x-ui.card>
        <form class="grid gap-3 md:grid-cols-4">
            <x-ui.select name="academic_year_id" label="Tahun ajaran">
                <option value="">Semua</option>
                @foreach($years as $o)
                    <option value="{{ $o->id }}" @selected((string) request('academic_year_id') === (string) $o->id)>{{ $o->name }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select name="semester_id" label="Semester">
                <option value="">Semua</option>
                @foreach($semesters as $o)
                    <option value="{{ $o->id }}" @selected((string) request('semester_id') === (string) $o->id)>{{ $o->name }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.input name="month" type="number" min="1" max="12" label="Bulan" :value="request('month')" />
            <x-ui.select name="source" label="Sumber Pemasukan">
                <option value="">Semua</option>
                <option value="manual" @selected(request('source') === 'manual')>Tagihan / Manual</option>
                <option value="pmbm" @selected(request('source') === 'pmbm')>PMBM (Siswa Baru)</option>
                <option value="bri_callback" @selected(request('source') === 'bri_callback')>BRI Callback</option>
            </x-ui.select>
            <x-ui.select name="classroom_id" label="Kelas">
                <option value="">Semua</option>
                @foreach($classrooms as $o)
                    <option value="{{ $o->id }}" @selected((string) request('classroom_id') === (string) $o->id)>{{ $o->display_name }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select name="student_id" label="Siswa">
                <option value="">Semua</option>
                @foreach($students as $o)
                    <option value="{{ $o->id }}" @selected((string) request('student_id') === (string) $o->id)>{{ $o->full_name }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select name="status" label="Status">
                <option value="">Semua</option>
                @foreach(['open', 'partial', 'paid', 'overdue', 'cancelled'] as $s)
                    <option value="{{ $s }}" @selected(request('status') === $s)>{{ $s }}</option>
                @endforeach
            </x-ui.select>
            <div class="self-end">
                <x-ui.button type="submit">Terapkan</x-ui.button>
            </div>
        </form>
    </x-ui.card>
    <div class="mt-4 grid gap-4 md:grid-cols-4">
        <x-ui.card><b>Rekap Tagihan</b><p>Rp {{ number_format((float) $invoices->sum('total'), 0, ',', '.') }}</p></x-ui.card>
        <x-ui.card><b>Rekap Pembayaran</b><p>Rp {{ number_format((float) $payments->sum('amount'), 0, ',', '.') }}</p></x-ui.card>
        <x-ui.card><b>Pemasukan PMBM</b><p>Rp {{ number_format((float) ($pmbmTotal ?? 0), 0, ',', '.') }}</p></x-ui.card>
        <x-ui.card><b>Tunggakan Siswa</b><p>Rp {{ number_format((float) $invoices->whereIn('status', ['open', 'partial', 'overdue'])->sum('outstanding_amount'), 0, ',', '.') }}</p></x-ui.card>
    </div>
    <div class="mt-4 grid gap-4 lg:grid-cols-3">
        <x-ui.card>
            <h2 class="font-bold">Pembayaran per Sumber</h2>
            @foreach($bySource ?? [] as $source => $total)
                <div class="flex justify-between border-b py-2">
                    <span>{{ $source === 'pmbm' ? 'PMBM (Siswa Baru)' : str($source)->replace('_', ' ')->title() }}</span>
                    <b>Rp {{ number_format((float) $total, 0, ',', '.') }}</b>
                </div>
            @endforeach
        </x-ui.card>
        <x-ui.card>
            <h2 class="font-bold">Pembayaran per Metode</h2>
            @foreach($byMethod as $method => $total)
                <div class="flex justify-between border-b py-2">
                    <span>{{ str($method)->replace('_', ' ')->title() }}</span>
                    <b>Rp {{ number_format((float) $total, 0, ',', '.') }}</b>
                </div>
            @endforeach
        </x-ui.card>
        <x-ui.card>
            <h2 class="font-bold">Pembayaran per Bulan</h2>
            @foreach($byMonth as $month => $total)
                <div class="flex justify-between border-b py-2">
                    <span>{{ $month }}</span>
                    <b>Rp {{ number_format((float) $total, 0, ',', '.') }}</b>
                </div>
            @endforeach
        </x-ui.card>
    </div>
    <x-ui.card class="mt-4">
        <h2 class="mb-3 font-bold">Rekap Pembayaran &amp; Pemasukan</h2>
        <x-ui.table :headers="['Tanggal', 'Pembayar', 'Kelas / Status', 'Tagihan / Referensi', 'Metode', 'Nominal']">
            @foreach($payments as $p)
                <tr>
                    <td>{{ $p->paid_at->format('d/m/Y') }}</td>
                    <td>{{ $p->payer_name }}</td>
                    <td>{{ $p->student?->current_classroom_name ?: ($p->is_pmbm ? 'Calon Siswa (PMBM)' : '—') }}</td>
                    <td>{{ $p->reference_label }}</td>
                    <td>{{ str($p->payment_method)->replace('_', ' ')->title() }}</td>
                    <td>Rp {{ number_format((float) $p->amount, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </x-ui.table>
    </x-ui.card>
</x-layouts.app>