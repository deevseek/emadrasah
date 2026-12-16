@php
  $formAction = request()->routeIs('pmbm.admin.*')
      ? route('pmbm.admin.store', [], false)
      : route('pmbm.store', [], false);
  $draftUrl = request()->routeIs('pmbm.admin.*')
      ? route('pmbm.admin.draft.save', [], false)
      : route('pmbm.draft.save', [], false);
@endphp

<x-layouts.public title="Formulir PMBM">
<main class="wrap max-w-4xl py-10 text-slate-800">
<a href="{{ route('pmbm.index') }}" class="text-emerald-900">← Informasi PMBM</a>
<h1 class="mt-5 text-3xl font-bold text-emerald-950">Formulir Pendaftaran PMBM</h1>
<p class="mt-2">Tahun Pelajaran {{ $period->academicYear->name }}</p>

@if($errors->any())
<div class="mt-5 rounded-xl bg-red-50 p-4 text-red-800">
  <strong>Periksa isian berikut:</strong>
  <ul class="list-disc pl-5">
    @foreach($errors->all() as $error)
      <li>{{ $error }}</li>
    @endforeach
  </ul>
</div>
@endif

<form id="pmbm-form" method="post" enctype="multipart/form-data" action="{{ $formAction }}" class="mt-7 rounded-2xl border bg-white p-5 sm:p-8">
  @csrf
  <p id="step-label" class="mb-5 font-semibold text-emerald-900">Langkah 1 dari 10</p>

  <fieldset data-step class="grid gap-4 sm:grid-cols-2">
    <legend class="mb-4 text-xl font-bold">1. Identitas Calon Murid</legend>
    @foreach(['full_name'=>'Nama lengkap *','nickname'=>'Nama panggilan','nik'=>'NIK','nisn'=>'NISN','birth_place'=>'Tempat lahir','religion'=>'Agama','family_card_number'=>'Nomor KK','head_of_family'=>'Nama kepala keluarga'] as $name=>$label)
      <label class="block text-sm font-semibold">
        {{ $label }}
        <input class="mt-1 w-full rounded-lg border p-3"
               name="{{ $name }}"
               value="{{ old($name) }}"
               @if($name==='full_name') required @endif
               @if($name==='nik' || $name==='family_card_number') inputmode="numeric" minlength="16" maxlength="16" pattern="\d{16}" title="Harus 16 digit angka" @endif>
      </label>
    @endforeach
    <label class="text-sm font-semibold">
      Tanggal lahir *
      <input class="mt-1 w-full rounded-lg border p-3" type="date" name="birth_date" value="{{ old('birth_date') }}" required>
    </label>
    <label class="text-sm font-semibold">
      Jenis kelamin *
      <select class="mt-1 w-full rounded-lg border p-3" name="gender" required>
        <option value="">Pilih</option>
        <option value="male" @selected(old('gender')==='male')>Laki-laki</option>
        <option value="female" @selected(old('gender')==='female')>Perempuan</option>
      </select>
    </label>
    <label class="text-sm font-semibold">
      Kewarganegaraan
      <select class="mt-1 w-full rounded-lg border p-3" name="nationality">
        <option value="WNI" @selected((old('nationality') ?: 'WNI')==='WNI')>WNI</option>
        <option value="WNA" @selected(old('nationality')==='WNA')>WNA</option>
      </select>
    </label>
    <label class="text-sm font-semibold">
      Anak ke
      <input class="mt-1 w-full rounded-lg border p-3" type="number" name="child_order" min="1" max="30" value="{{ old('child_order') }}">
    </label>
    <label class="text-sm font-semibold">
      Jumlah saudara
      <input class="mt-1 w-full rounded-lg border p-3" type="number" name="sibling_count" min="0" max="30" value="{{ old('sibling_count') }}">
    </label>
  </fieldset>

  @foreach(['father'=>'2. Data Ayah','mother'=>'3. Data Ibu'] as $key=>$title)
  <fieldset data-step class="grid gap-4 sm:grid-cols-2">
    <legend class="mb-4 text-xl font-bold">{{ $title }}</legend>
    <label class="text-sm font-semibold">
      Nama lengkap
      <input class="mt-1 w-full rounded-lg border p-3" name="{{ $key }}_name" value="{{ old($key.'_name') }}">
    </label>
    <label class="text-sm font-semibold">
      Status
      <select class="mt-1 w-full rounded-lg border p-3" name="{{ $key }}[status]">
        <option value="">Pilih</option>
        <option value="alive" @selected(old($key.'.status')==='alive')>Masih hidup</option>
        <option value="deceased" @selected(old($key.'.status')==='deceased')>Meninggal</option>
        <option value="unknown" @selected(old($key.'.status')==='unknown')>Tidak diketahui</option>
      </select>
    </label>
    @foreach(['nik'=>'NIK','education'=>'Pendidikan terakhir','occupation'=>'Pekerjaan','income'=>'Penghasilan bulanan','phone'=>'Nomor HP'] as $field=>$label)
      <label class="text-sm font-semibold">
        {{ $label }}
        <input class="mt-1 w-full rounded-lg border p-3"
               name="{{ $key }}[{{ $field }}]"
               value="{{ old($key.'.'.$field) }}"
               @if($field==='nik') inputmode="numeric" minlength="16" maxlength="16" pattern="\d{16}" title="Harus 16 digit angka" @endif>
      </label>
    @endforeach
  </fieldset>
  @endforeach

  <fieldset data-step class="grid gap-4 sm:grid-cols-2">
    <legend class="mb-4 text-xl font-bold">4. Data Wali</legend>
    <label class="text-sm font-semibold">
      Wali
      <select class="mt-1 w-full rounded-lg border p-3" name="guardian[same_as]">
        <option value="father" @selected((old('guardian.same_as') ?: 'father')==='father')>Sama dengan Ayah</option>
        <option value="mother" @selected(old('guardian.same_as')==='mother')>Sama dengan Ibu</option>
        <option value="other" @selected(old('guardian.same_as')==='other')>Wali Lain</option>
      </select>
    </label>
    <label class="text-sm font-semibold">
      Nama wali *
      <input class="mt-1 w-full rounded-lg border p-3" name="guardian_name" value="{{ old('guardian_name') }}" required>
    </label>
    <label class="text-sm font-semibold">
      Nomor HP wali *
      <input class="mt-1 w-full rounded-lg border p-3" name="guardian_phone" value="{{ old('guardian_phone') }}" required>
    </label>
    <label class="text-sm font-semibold">
      Email wali
      <input class="mt-1 w-full rounded-lg border p-3" type="email" name="guardian_email" value="{{ old('guardian_email') }}">
    </label>
    @foreach(['relationship'=>'Hubungan dengan anak','nik'=>'NIK wali','education'=>'Pendidikan','occupation'=>'Pekerjaan','income'=>'Penghasilan','phone'=>'Nomor HP tambahan'] as $field=>$label)
      <label class="text-sm font-semibold">
        {{ $label }}
        <input class="mt-1 w-full rounded-lg border p-3"
               name="guardian[{{ $field }}]"
               value="{{ old('guardian.'.$field) }}"
               @if($field==='nik') inputmode="numeric" minlength="16" maxlength="16" pattern="\d{16}" title="Harus 16 digit angka" @endif>
      </label>
    @endforeach
  </fieldset>

  <fieldset data-step class="grid gap-4 sm:grid-cols-2">
    <legend class="mb-4 text-xl font-bold">5. Alamat dan Domisili</legend>
    <label class="text-sm font-semibold sm:col-span-2">
      Alamat lengkap *
      <textarea class="mt-1 w-full rounded-lg border p-3" name="address" required>{{ old('address') }}</textarea>
    </label>
    @foreach(['rt'=>'RT','rw'=>'RW','village'=>'Desa/Kelurahan','district'=>'Kecamatan','city'=>'Kabupaten/Kota','province'=>'Provinsi','postal_code'=>'Kode Pos'] as $field=>$label)
      <label class="text-sm font-semibold">
        {{ $label }}
        <input class="mt-1 w-full rounded-lg border p-3" name="address_detail[{{ $field }}]" value="{{ old('address_detail.'.$field) }}">
      </label>
    @endforeach
  </fieldset>

  <fieldset data-step class="grid gap-4">
    <legend class="mb-4 text-xl font-bold">6. Asal Sekolah/RA/TK</legend>
    <label class="text-sm font-semibold">
      Nama sekolah asal
      <input class="mt-1 w-full rounded-lg border p-3" name="previous_school" value="{{ old('previous_school') }}">
    </label>
    <label class="text-sm font-semibold">
      Alamat sekolah asal
      <input class="mt-1 w-full rounded-lg border p-3" name="previous_school_address" value="{{ old('previous_school_address') }}">
    </label>
  </fieldset>

  <fieldset data-step class="grid gap-4">
    <legend class="mb-4 text-xl font-bold">7. Kesehatan Dasar</legend>
    <label class="text-sm font-semibold">
      Kebutuhan khusus
      <input class="mt-1 w-full rounded-lg border p-3" name="special_needs" value="{{ old('special_needs') }}">
    </label>
    <label class="text-sm font-semibold">
      Alergi
      <input class="mt-1 w-full rounded-lg border p-3" name="allergies" value="{{ old('allergies') }}">
    </label>
    <label class="text-sm font-semibold">
      Catatan kesehatan penting
      <textarea class="mt-1 w-full rounded-lg border p-3" name="health_note">{{ old('health_note') }}</textarea>
    </label>
  </fieldset>

  <fieldset data-step class="grid gap-4">
    <legend class="mb-4 text-xl font-bold">8. Dokumen</legend>
    @foreach($period->documentRequirements->where('is_active', true) as $requirement)
      <label class="text-sm font-semibold">
        {{ $requirement->label }}{{ $requirement->is_required ? ' *' : '' }}
        <input class="mt-1 w-full rounded-lg border p-3" type="file" accept=".pdf,.jpg,.jpeg,.png" name="documents[{{ $requirement->id }}]" @if($requirement->is_required) required @endif>
      </label>
    @endforeach
  </fieldset>

  <fieldset data-step>
    <legend class="mb-4 text-xl font-bold">9. Pernyataan Orang Tua</legend>
    <label class="flex gap-3">
      <input type="checkbox" name="consent" value="1" required>
      <span>Saya menyatakan bahwa data yang saya isi adalah benar dan dapat dipertanggungjawabkan.</span>
    </label>
  </fieldset>

  <fieldset data-step>
    <legend class="mb-4 text-xl font-bold">10. Tinjau dan Kirim</legend>
    <p>Periksa kembali seluruh langkah sebelum mengirim. Setelah dikirim, nomor pendaftaran akan dibuat dan instruksi pembayaran awal ditampilkan.</p>
    <p class="mt-3">Persentase pembayaran awal: {{ $period->minimum_initial_payment_percent }}%.</p>
  </fieldset>

  <div class="mt-8 flex justify-between gap-3">
    <button id="prev-step" type="button" class="rounded-xl border border-emerald-900 px-5 py-3 text-emerald-900">Sebelumnya</button>
    <button id="next-step" type="button" class="rounded-xl bg-emerald-900 px-5 py-3 font-bold text-white">Berikutnya</button>
    <button id="submit-step" type="submit" class="rounded-xl bg-emerald-900 px-5 py-3 font-bold text-white">Kirim Pendaftaran</button>
  </div>
</form>
</main>

<script>
const form = document.getElementById('pmbm-form');
const steps = [...form.querySelectorAll('[data-step]')];
const label = document.getElementById('step-label');
const prev = document.getElementById('prev-step');
const next = document.getElementById('next-step');
const submit = document.getElementById('submit-step');
const draftUrl = @json($draftUrl);

let current = 0;

function show() {
  steps.forEach((step, index) => step.style.display = index === current ? 'grid' : 'none');
  label.textContent = `Langkah ${current + 1} dari ${steps.length}`;
  prev.style.display = current === 0 ? 'none' : 'block';
  next.style.display = current === steps.length - 1 ? 'none' : 'block';
  submit.style.display = current === steps.length - 1 ? 'block' : 'none';
}

async function saveDraft() {
  const data = new FormData(form);
  for (const key of [...data.keys()]) {
    if (key.startsWith('documents[') || key === 'consent') data.delete(key);
  }

  const response = await fetch(draftUrl, {
    method: 'POST',
    body: data,
    headers: {
      'X-Requested-With': 'XMLHttpRequest',
      'Accept': 'application/json',
    },
  });

  if (!response.ok) {
    let message = 'Penyimpanan sementara gagal. Periksa koneksi, lalu coba lagi.';
    if (response.status === 419) {
      message = 'Sesi formulir telah berakhir. Muat ulang halaman, lalu coba lagi.';
    } else if (response.status === 429) {
      message = 'Terlalu banyak percobaan. Tunggu sebentar, lalu coba lagi.';
    } else if (response.status === 422) {
      const payload = await response.json().catch(() => null);
      const errors = payload?.errors ? Object.values(payload.errors).flat() : [];
      message = errors.length
        ? `Periksa isian berikut:\n- ${errors.join('\n- ')}`
        : (payload?.message || 'Data belum valid. Periksa kembali isian Anda.');
    }
    throw new Error(message);
  }
}

prev.addEventListener('click', () => {
  current--;
  show();
  window.scrollTo(0, 0);
});

next.addEventListener('click', async () => {
  const invalid = [...steps[current].querySelectorAll('input,select,textarea')].find(input => !input.checkValidity());
  if (invalid) {
    invalid.reportValidity();
    return;
  }
  next.disabled = true;
  try {
    await saveDraft();
    current++;
    show();
    window.scrollTo(0, 0);
  } catch (error) {
    alert(error?.message || 'Penyimpanan sementara gagal. Periksa koneksi, lalu coba lagi.');
  } finally {
    next.disabled = false;
  }
});

form.addEventListener('invalid', (event) => {
  const stepIndex = steps.findIndex(step => step.contains(event.target));
  if (stepIndex !== -1 && stepIndex !== current) {
    current = stepIndex;
    show();
  }
}, true);

show();
</script>
</x-layouts.public>