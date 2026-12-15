<x-layouts.app title="Laporan PMBM">
    <div class="space-y-6">
        <h1 class="text-2xl font-bold">Laporan PMBM</h1>

        <form method="get" class="flex flex-wrap gap-3">
            <select class="input" name="period">
                <option value="">Semua tahun</option>
                @foreach($periods as $period)
                    <option value="{{ $period->id }}" @selected(request('period') == $period->id)>
                        {{ $period->academicYear?->name ?? 'Tahun ajaran tidak tersedia' }}
                    </option>
                @endforeach
            </select>

            <select class="input" name="source">
                <option value="">Semua sumber</option>
                <option value="online" @selected(request('source') === 'online')>Online</option>
                <option value="offline" @selected(request('source') === 'offline')>Offline</option>
            </select>

            <select class="input" name="status">
                <option value="">Semua status</option>
                @foreach(array_filter(\App\Enums\PmbmStatus::cases(), fn ($status) => $status !== \App\Enums\PmbmStatus::Legacy) as $status)
                    <option value="{{ $status->value }}" @selected(request('status') === $status->value)>
                        {{ $status->label() }}
                    </option>
                @endforeach
            </select>

            <button class="btn btn-primary">Terapkan</button>

            @can('pmbm.report.export')
                <a class="btn btn-secondary" href="{{ route('pmbm.admin.report.export', request()->query()) }}">Ekspor CSV</a>
            @endcan
        </form>

        @if($rows->isEmpty())
            <x-ui.empty-state title="Laporan belum berisi data." description="Belum ada pendaftar yang cocok dengan filter." />
        @else
            <x-ui.card>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr>
                                <th class="p-2">Nomor</th>
                                <th class="p-2">Nama</th>
                                <th class="p-2">Tahun</th>
                                <th class="p-2">Sumber</th>
                                <th class="p-2">Status</th>
                                <th class="p-2">Terbayar</th>
                                <th class="p-2">Fitting</th>
                                <th class="p-2">Wawancara</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $row)
                                <tr class="border-t">
                                    <td class="p-2">{{ $row->registration_number }}</td>
                                    <td class="p-2">{{ $row->full_name }}</td>
                                    <td class="p-2">{{ $row->period?->academicYear?->name ?? 'Tahun ajaran tidak tersedia' }}</td>
                                    <td class="p-2">{{ ucfirst($row->registration_source) }}</td>
                                    <td class="p-2">
                                        {{ $row->status === \App\Enums\PmbmStatus::Legacy ? str($row->getRawOriginal('status'))->replace('_', ' ')->title() : $row->status->label() }}
                                    </td>
                                    <td class="p-2">Rp{{ number_format((float) ($row->paid_amount ?? 0), 0, ',', '.') }}</td>
                                    <td class="p-2">{{ $row->fitting?->completed_at?->format('d-m-Y') ?? 'Belum' }}</td>
                                    <td class="p-2">{{ $row->interview?->completed_at?->format('d-m-Y') ?? 'Belum' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $rows->links() }}
            </x-ui.card>
        @endif
    </div>
</x-layouts.app>