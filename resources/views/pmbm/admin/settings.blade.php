<x-layouts.app title="Pengaturan PMBM"><div class="max-w-3xl space-y-6"><h1 class="text-2xl font-bold">Pengaturan PMBM {{ $period->academicYear->name }}</h1><x-ui.card><form method="post" action="{{ route('pmbm.admin.settings.update') }}" class="grid gap-4 md:grid-cols-2">@csrf @method('put')
@foreach(['number_prefix'=>'Awalan nomor pendaftaran','quota'=>'Kuota','opens_at'=>'Mulai pendaftaran','closes_at'=>'Akhir pendaftaran','minimum_initial_payment_percent'=>'Minimum pembayaran awal (%)'] as $name=>$label)<label class="block"><span class="label">{{ $label }}</span><input class="input" name="{{ $name }}" type="{{ $name === 'minimum_initial_payment_percent' ? 'text' : (str_ends_with($name, '_at') ? 'date' : ($name === 'quota' ? 'number' : 'text')) }}" @if($name === 'minimum_initial_payment_percent') inputmode="decimal" maxlength="6" pattern="[0-9]+([,.][0-9]{1,2})?" placeholder="Contoh: 3,75" @endif value="{{ old($name, str_ends_with($name, '_at') ? $settings->$name?->format('Y-m-d') : $settings->$name) }}" @if(in_array($name,['number_prefix','minimum_initial_payment_percent'])) required @endif></label>@endforeach
<label class="md:col-span-2"><span class="label">Persyaratan</span><textarea class="input" name="requirements">{{ old('requirements',$settings->requirements) }}</textarea></label><label class="md:col-span-2"><span class="label">Kontak panitia</span><textarea class="input" name="contact">{{ old('contact',$settings->contact) }}</textarea></label><label class="md:col-span-2"><span class="label">Petunjuk pembayaran</span><textarea class="input" name="payment_instructions">{{ old('payment_instructions',$settings->payment_instructions) }}</textarea></label><label class="flex items-center gap-2 md:col-span-2"><input type="checkbox" name="is_open" value="1" @checked(old('is_open',$settings->is_open))> Pendaftaran dibuka</label>
@if($errors->any())<div class="md:col-span-2 text-red-700">{{ $errors->first() }}</div>@endif<button class="btn btn-primary md:col-span-2">Simpan Pengaturan</button></form></x-ui.card>
<x-ui.card>
    <div class="mb-4">
        <h2 class="font-bold">Komponen Biaya</h2>
        <p class="text-sm text-slate-600">Nominal biaya disimpan terpisah untuk calon murid putra dan putri, mengikuti format pengaturan PMBM lama.</p>
    </div>
    <form method="post" action="{{ route('pmbm.admin.settings.fees') }}" class="space-y-4">
        @csrf
        @method('put')
        <div id="pmbm-fee-items" class="space-y-3">
            @foreach($feeComponents as $index => $component)
                <div data-fee-row data-index="{{ $index }}" class="grid gap-3 rounded-lg border border-slate-200 p-4 md:grid-cols-4">
                    <label class="block">
                        <span class="label">Nama komponen</span>
                        <input class="input" name="fee_items[{{ $index }}][name]" value="{{ old('fee_items.'.$index.'.name', $component['name'] ?? '') }}" maxlength="100" required>
                    </label>
                    <label class="block">
                        <span class="label">Putra (Rp)</span>
                        <input class="input" type="number" min="0" step="1" name="fee_items[{{ $index }}][male]" value="{{ old('fee_items.'.$index.'.male', $component['male'] ?? '') }}" required>
                    </label>
                    <label class="block">
                        <span class="label">Putri (Rp)</span>
                        <input class="input" type="number" min="0" step="1" name="fee_items[{{ $index }}][female]" value="{{ old('fee_items.'.$index.'.female', $component['female'] ?? '') }}" required>
                    </label>
                    <div class="flex items-end">
                        <button type="button" data-remove-fee class="btn btn-secondary">Hapus</button>
                    </div>
                </div>
            @endforeach
        </div>
        @if($errors->has('fee_items') || $errors->has('fee_items.*'))
            <p class="text-sm text-red-700">{{ $errors->first('fee_items') ?: 'Periksa nama dan nominal setiap komponen biaya.' }}</p>
        @endif
        <div class="flex flex-wrap gap-2">
            <button type="button" id="add-pmbm-fee" class="btn btn-secondary">Tambah Komponen</button>
            <button type="submit" class="btn btn-primary">Simpan Komponen Biaya</button>
        </div>
    </form>
    <template id="pmbm-fee-template">
        <div data-fee-row class="grid gap-3 rounded-lg border border-slate-200 p-4 md:grid-cols-4">
            <label class="block">
                <span class="label">Nama komponen</span>
                <input class="input" data-fee-field="name" maxlength="100" required>
            </label>
            <label class="block">
                <span class="label">Putra (Rp)</span>
                <input class="input" type="number" min="0" step="1" data-fee-field="male" required>
            </label>
            <label class="block">
                <span class="label">Putri (Rp)</span>
                <input class="input" type="number" min="0" step="1" data-fee-field="female" required>
            </label>
            <div class="flex items-end">
                <button type="button" data-remove-fee class="btn btn-secondary">Hapus</button>
            </div>
        </div>
    </template>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const list = document.getElementById('pmbm-fee-items');
            const template = document.getElementById('pmbm-fee-template');
            const addButton = document.getElementById('add-pmbm-fee');
            if (!list || !template || !addButton) return;

            const indexes = Array.from(list.querySelectorAll('[data-fee-row]'))
                .map((row) => Number(row.dataset.index))
                .filter(Number.isFinite);
            let nextIndex = indexes.length ? Math.max(...indexes) + 1 : 0;

            addButton.addEventListener('click', function () {
                const fragment = template.content.cloneNode(true);
                const row = fragment.querySelector('[data-fee-row]');
                row.dataset.index = String(nextIndex);
                row.querySelectorAll('[data-fee-field]').forEach((input) => {
                    input.name = 'fee_items[' + nextIndex + '][' + input.dataset.feeField + ']';
                });
                nextIndex += 1;
                list.appendChild(fragment);
            });

            list.addEventListener('click', function (event) {
                const button = event.target.closest('[data-remove-fee]');
                if (button && list.querySelectorAll('[data-fee-row]').length > 1) {
                    button.closest('[data-fee-row]').remove();
                }
            });
        });
    </script>
</x-ui.card>
<x-ui.card>
    <h2 class="mb-2 font-bold">Persyaratan Dokumen</h2>
    <p class="mb-4 text-sm text-slate-600">Setiap jenis dokumen ditampilkan satu kali. Jika data lama memiliki nama berulang, perubahan berlaku untuk semua entri dengan nama yang sama.</p>
    <form method="post" action="{{ route('pmbm.admin.settings.documents') }}" class="space-y-3">
        @csrf
        @method('put')
        @foreach($period->documentRequirements->unique(fn ($item) => mb_strtolower(trim($item->label)))->values() as $item)
            <div class="grid gap-3 border-b border-slate-100 pb-3 sm:grid-cols-[minmax(12rem,1fr)_7rem_7rem] sm:items-center">
                <span class="font-medium">{{ $item->label }}</span>
                <label class="flex items-center gap-2"><input type="hidden" name="items[{{ $item->id }}][is_active]" value="0"><input type="checkbox" name="items[{{ $item->id }}][is_active]" value="1" @checked($item->is_active)> Aktif</label>
                <label class="flex items-center gap-2"><input type="hidden" name="items[{{ $item->id }}][is_required]" value="0"><input type="checkbox" name="items[{{ $item->id }}][is_required]" value="1" @checked($item->is_required)> Wajib</label>
            </div>
        @endforeach
        <button class="btn btn-primary">Simpan Persyaratan</button>
    </form>
    <form method="post" action="{{ route('pmbm.admin.settings.documents.add') }}" class="mt-5 flex flex-wrap gap-2">
        @csrf
        <input class="input" name="code" placeholder="Kode unik" required>
        <input class="input" name="label" placeholder="Nama dokumen" required>
        <label class="flex items-center gap-2"><input type="checkbox" name="is_required" value="1"> Wajib</label>
        <button class="btn btn-secondary">Tambah Dokumen</button>
    </form>
</x-ui.card>
<x-ui.card><h2 class="mb-4 font-bold">Pertanyaan Wawancara</h2><ul>@foreach($period->interviewQuestions as $question)<li>{{ $question->audience === 'parent' ? 'Orang tua' : 'Anak' }} · {{ $question->question }}</li>@endforeach</ul><form method="post" action="{{ route('pmbm.admin.settings.questions.add') }}" class="mt-5 flex flex-wrap gap-2">@csrf<select class="input" name="audience"><option value="parent">Orang tua</option><option value="child">Anak</option></select><input class="input" name="question" placeholder="Pertanyaan" required><button class="btn btn-secondary">Tambah Pertanyaan</button></form></x-ui.card>
</div></x-layouts.app>
