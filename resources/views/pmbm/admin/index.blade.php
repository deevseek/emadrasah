@php
    $bulkDestroyUrl = route('pmbm.admin.bulk-destroy', [], false);
    $canDelete = auth()->user()?->can('pmbm.applicant.delete') ?? false;
@endphp

<x-layouts.app title="Pendaftar PMBM">
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">Pendaftar PMBM</h1>
        @can('pmbm.applicant.create')
            <a class="btn btn-primary" href="{{ route('pmbm.admin.create') }}">+ Pendaftaran Offline</a>
        @endcan
    </div>

    @if(session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
            {{ session('status') }}
        </div>
    @endif

    @if(session('error'))
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <x-ui.card>
        <form method="get" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <input class="input" name="search" placeholder="Nomor atau nama" value="{{ request('search') }}">
            <select class="input" name="period">
                <option value="">Semua tahun</option>
                @foreach($periods as $period)
                    <option value="{{ $period->id }}" @selected(request('period')==$period->id)>{{ $period->academicYear?->name ?? 'Tahun ajaran tidak tersedia' }}</option>
                @endforeach
            </select>
            <select class="input" name="source">
                <option value="">Semua sumber</option>
                <option value="online" @selected(request('source')==='online')>Online</option>
                <option value="offline" @selected(request('source')==='offline')>Offline</option>
            </select>
            <select class="input" name="status">
                <option value="">Semua status</option>
                @foreach(array_filter(\App\Enums\PmbmStatus::cases(), fn ($status) => $status !== \App\Enums\PmbmStatus::Legacy) as $status)
                    <option value="{{ $status->value }}" @selected(request('status')===$status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
            <select class="input" name="gender">
                <option value="">Semua jenis kelamin</option>
                <option value="male" @selected(request('gender')==='male')>Laki-laki</option>
                <option value="female" @selected(request('gender')==='female')>Perempuan</option>
            </select>
            <select class="input" name="payment">
                <option value="">Semua pembayaran</option>
                <option value="unpaid" @selected(request('payment')==='unpaid')>Belum Bayar</option>
                <option value="partial" @selected(request('payment')==='partial')>Sebagian</option>
                <option value="partial_requirement_met" @selected(request('payment')==='partial_requirement_met')>DP Terpenuhi</option>
                <option value="paid" @selected(request('payment')==='paid')>Lunas</option>
            </select>
            <input class="input" type="date" name="date_from" value="{{ request('date_from') }}">
            <input class="input" type="date" name="date_to" value="{{ request('date_to') }}">
            <button class="btn btn-primary">Terapkan Filter</button>
        </form>
    </x-ui.card>

    @if($applicants->isEmpty())
        <x-ui.empty-state title="Belum ada pendaftar." description="Pendaftar yang cocok dengan filter belum tersedia." />
    @else
        <x-ui.card>
            @if($canDelete)
                <form id="bulk-delete-form" method="post" action="{{ $bulkDestroyUrl }}">
                    @csrf
                    @method('DELETE')

                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b pb-3">
                        <p class="text-sm text-slate-600">
                            <span id="selected-count" class="font-semibold text-slate-900">0</span> pendaftar dipilih
                        </p>
                        <button id="bulk-delete-btn"
                                type="submit"
                                disabled
                                class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-40">
                            Hapus Terpilih
                        </button>
                    </div>
            @endif

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr>
                            @if($canDelete)
                                <th class="w-10 p-3">
                                    <input id="select-all-applicants"
                                           type="checkbox"
                                           class="h-4 w-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600"
                                           title="Pilih semua">
                                </th>
                            @endif
                            <th class="p-3">Nomor</th>
                            <th class="p-3">Nama</th>
                            <th class="p-3">Tahun</th>
                            <th class="p-3">Sumber</th>
                            <th class="p-3">Status</th>
                            <th class="p-3">Pembayaran</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($applicants as $applicant)
                            <tr class="border-t">
                                @if($canDelete)
                                    <td class="p-3">
                                        <input type="checkbox"
                                               name="ids[]"
                                               value="{{ $applicant->id }}"
                                               class="applicant-checkbox h-4 w-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600 disabled:opacity-40"
                                               @if($applicant->student_id) disabled title="Sudah menjadi siswa aktif" @endif>
                                    </td>
                                @endif
                                <td class="p-3">
                                    <a class="font-bold text-emerald-900" href="{{ route('pmbm.admin.show', $applicant) }}">{{ $applicant->registration_number }}</a>
                                </td>
                                <td class="p-3">{{ $applicant->full_name }}</td>
                                <td class="p-3">{{ $applicant->period?->academicYear?->name ?? '—' }}</td>
                                <td class="p-3">{{ ucfirst($applicant->registration_source) }}</td>
                                <td class="p-3">{{ $applicant->status === \App\Enums\PmbmStatus::Legacy ? str($applicant->getRawOriginal('status'))->replace('_', ' ')->title() : $applicant->status->label() }}</td>
                                <td class="p-3">{{ $applicant->payment_status }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($canDelete)
                </form>
            @endif

            <div class="mt-4">
                {{ $applicants->links() }}
            </div>
        </x-ui.card>
    @endif
</div>

@if($canDelete)
<script>
(() => {
    const form = document.getElementById('bulk-delete-form');
    if (!form) return;

    const selectAll = document.getElementById('select-all-applicants');
    const checkboxes = [...form.querySelectorAll('.applicant-checkbox:not(:disabled)')];
    const countEl = document.getElementById('selected-count');
    const deleteBtn = document.getElementById('bulk-delete-btn');

    function syncState() {
        const checkedCount = checkboxes.filter(cb => cb.checked).length;
        countEl.textContent = String(checkedCount);
        deleteBtn.disabled = checkedCount === 0;
        if (selectAll) {
            selectAll.checked = checkboxes.length > 0 && checkedCount === checkboxes.length;
            selectAll.indeterminate = checkedCount > 0 && checkedCount < checkboxes.length;
        }
    }

    selectAll?.addEventListener('change', () => {
        checkboxes.forEach(cb => { cb.checked = selectAll.checked; });
        syncState();
    });

    checkboxes.forEach(cb => cb.addEventListener('change', syncState));

    form.addEventListener('submit', (event) => {
        const checkedCount = checkboxes.filter(cb => cb.checked).length;
        if (checkedCount === 0) {
            event.preventDefault();
            return;
        }
        const ok = confirm(`Yakin ingin menghapus ${checkedCount} pendaftar terpilih beserta dokumennya? Tindakan ini tidak dapat dibatalkan.`);
        if (!ok) {
            event.preventDefault();
        }
    });

    syncState();
})();
</script>
@endif
</x-layouts.app>