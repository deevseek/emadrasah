<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 22mm 18mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; line-height: 1.45; }
        .kop { text-align: center; border-bottom: 3px double #111; padding: 0 0 10px; margin-bottom: 18px; min-height: 68px; }
        .kop img { position: absolute; left: 0; top: 0; max-width: 62px; max-height: 62px; object-fit: contain; }
        .kop h1 { font-size: 16px; margin: 0; font-weight: bold; }
        .kop p { margin: 2px; }
        .title { text-align: center; font-size: 14px; font-weight: bold; text-decoration: underline; margin: 14px 0 2px; }
        .subtitle { text-align: center; margin: 0 0 14px; }
        .section { font-size: 11px; font-weight: bold; background: #eee; border: 1px solid #999; padding: 5px; margin: 12px 0 5px; }
        .data { width: 100%; border-collapse: collapse; }
        .data td { padding: 3px 5px; vertical-align: top; }
        .data td:first-child { width: 31%; }
        .signatures { width: 100%; margin-top: 34px; text-align: center; }
        .signatures td { width: 50%; vertical-align: top; }
        .small { font-size: 8px; }
    </style>
</head>
<body>
@include('pmbm.pdf.header')
<div class="title">FORMULIR PENDAFTARAN MURID BARU</div>
<p class="subtitle">Tahun Pelajaran {{ $applicant->period?->academicYear?->name ?? 'Tahun ajaran tidak tersedia' }}</p>
<table class="data">
    <tr><td>Nomor pendaftaran</td><td>: {{ $applicant->registration_number }}</td><td>Tanggal</td><td>: {{ $applicant->submitted_at?->translatedFormat('d F Y') ?? '—' }}</td></tr>
</table>

<div class="section">A. IDENTITAS CALON MURID</div>
<table class="data">
    <tr><td>Nama lengkap</td><td>: {{ $formData['full_name'] }}</td></tr>
    <tr><td>Nama panggilan</td><td>: {{ $formData['nickname'] }}</td></tr>
    <tr><td>NIK / NISN</td><td>: {{ $formData['nik'] }} / {{ $formData['nisn'] }}</td></tr>
    <tr><td>Jenis kelamin</td><td>: {{ $formData['gender'] }}</td></tr>
    <tr><td>Tempat, tanggal lahir</td><td>: {{ $formData['birth_place'] }}, {{ $formData['birth_date']?->translatedFormat('d F Y') ?? '—' }}</td></tr>
    <tr><td>Agama / kewarganegaraan</td><td>: {{ $formData['religion'] }} / {{ $formData['nationality'] }}</td></tr>
    <tr><td>Cita-cita</td><td>: {{ $formData['aspiration'] }}</td></tr>
    <tr><td>Anak ke / jumlah saudara</td><td>: {{ $formData['child_order'] }} / {{ $formData['sibling_count'] }}</td></tr>
    <tr><td>Asal sekolah / TK/RA</td><td>: {{ $formData['previous_school'] }} / {{ $formData['origin_tk_ra'] }}</td></tr>
    <tr><td>Alamat sekolah asal</td><td>: {{ $formData['previous_school_address'] }}</td></tr>
    <tr><td>Nomor KK / kepala keluarga</td><td>: {{ $formData['family_card_number'] }} / {{ $formData['head_of_family'] }}</td></tr>
</table>

<div class="section">B. ALAMAT DAN TEMPAT TINGGAL</div>
<table class="data">
    <tr><td>Alamat</td><td>: {{ $formData['address'] }}</td></tr>
    <tr><td>RT / RW / dusun</td><td>: {{ $formData['rt'] }} / {{ $formData['rw'] }} / {{ $formData['hamlet'] }}</td></tr>
    <tr><td>Desa / kecamatan</td><td>: {{ $formData['village'] }} / {{ $formData['district'] }}</td></tr>
    <tr><td>Kabupaten / provinsi / kode pos</td><td>: {{ $formData['city'] }} / {{ $formData['province'] }} / {{ $formData['postal_code'] }}</td></tr>
    <tr><td>Status tempat tinggal</td><td>: {{ $formData['residence_status'] }}</td></tr>
    <tr><td>Transportasi / jarak / waktu tempuh</td><td>: {{ $formData['transportation'] }} / {{ $formData['distance_category'] }} / {{ $formData['travel_time'] }}</td></tr>
    <tr><td>Sumber biaya sekolah</td><td>: {{ $formData['school_funder'] }}</td></tr>
</table>

<div class="section">C. DATA ORANG TUA</div>
<table class="data">
    <tr><td>Nama ayah / status</td><td>: {{ $formData['father_name'] }} / {{ $formData['father_status'] }}</td></tr>
    <tr><td>NIK / kewarganegaraan ayah</td><td>: {{ $formData['father_nik'] }} / {{ $formData['father_citizenship'] }}</td></tr>
    <tr><td>Tempat, tanggal lahir ayah</td><td>: {{ $formData['father_birth_place'] }}, {{ $formData['father_birth_date']?->translatedFormat('d F Y') ?? '—' }}</td></tr>
    <tr><td>Pendidikan / pekerjaan ayah</td><td>: {{ $formData['father_education'] }} / {{ $formData['father_occupation'] }}</td></tr>
    <tr><td>Penghasilan / telepon ayah</td><td>: {{ $formData['father_income'] }} / {{ $formData['father_phone'] }}</td></tr>
    <tr><td>Alamat / domisili ayah</td><td>: {{ $formData['father_address'] }} / {{ $formData['father_domicile'] }}</td></tr>
    <tr><td>Status tempat tinggal ayah</td><td>: {{ $formData['father_housing_status'] }}</td></tr>
    <tr><td>Nama ibu / status</td><td>: {{ $formData['mother_name'] }} / {{ $formData['mother_status'] }}</td></tr>
    <tr><td>NIK / kewarganegaraan ibu</td><td>: {{ $formData['mother_nik'] }} / {{ $formData['mother_citizenship'] }}</td></tr>
    <tr><td>Tempat, tanggal lahir ibu</td><td>: {{ $formData['mother_birth_place'] }}, {{ $formData['mother_birth_date']?->translatedFormat('d F Y') ?? '—' }}</td></tr>
    <tr><td>Pendidikan / pekerjaan ibu</td><td>: {{ $formData['mother_education'] }} / {{ $formData['mother_occupation'] }}</td></tr>
    <tr><td>Penghasilan / telepon ibu</td><td>: {{ $formData['mother_income'] }} / {{ $formData['mother_phone'] }}</td></tr>
    <tr><td>Alamat / domisili ibu</td><td>: {{ $formData['mother_address'] }} / {{ $formData['mother_domicile'] }}</td></tr>
    <tr><td>Status tempat tinggal ibu</td><td>: {{ $formData['mother_housing_status'] }}</td></tr>
</table>

<div class="section">D. DATA WALI DAN KORESPONDENSI</div>
<table class="data">
    <tr><td>Nama wali / hubungan</td><td>: {{ $formData['guardian_name'] }} / {{ $formData['guardian_relationship'] }}</td></tr>
    <tr><td>NIK / kewarganegaraan wali</td><td>: {{ $formData['guardian_nik'] ?? '—' }} / {{ $formData['guardian_citizenship'] }}</td></tr>
    <tr><td>Tempat, tanggal lahir wali</td><td>: {{ $formData['guardian_birth_place'] }}, {{ $formData['guardian_birth_date']?->translatedFormat('d F Y') ?? '—' }}</td></tr>
    <tr><td>Pendidikan / pekerjaan wali</td><td>: {{ $formData['guardian_education'] }} / {{ $formData['guardian_occupation'] }}</td></tr>
    <tr><td>Penghasilan wali</td><td>: {{ $formData['guardian_income'] }}</td></tr>
    <tr><td>Telepon / surel wali</td><td>: {{ $formData['guardian_phone'] }} / {{ $formData['guardian_email'] }}</td></tr>
    <tr><td>Alamat / domisili wali</td><td>: {{ $formData['guardian_address'] }} / {{ $formData['guardian_domicile'] }}</td></tr>
</table>

<div class="section">E. KETERANGAN TAMBAHAN</div>
<table class="data">
    <tr><td>Kebutuhan khusus</td><td>: {{ $formData['special_needs'] }}</td></tr>
    <tr><td>Catatan kesehatan / alergi</td><td>: {{ $formData['health_note'] }} / {{ $formData['allergies'] }}</td></tr>
    <tr><td>Kebutuhan pendampingan</td><td>: {{ $formData['support_needs'] }}</td></tr>
    <tr><td>Status pendaftaran</td><td>: {{ str_replace('_', ' ', strtoupper($applicant->status->value)) }}</td></tr>
</table>
<p class="small">Saya menyatakan data yang diisi telah diperiksa dan benar. Formulir ini dicetak dari data pendaftaran yang telah tersimpan di sistem.</p>
<table class="signatures">
    <tr>
        <td>Mengetahui,<br>Panitia PMBM<br><br><br><br>(........................................)</td>
        <td>{{ $school?->city ?? '........................' }}, {{ $applicant->submitted_at?->translatedFormat('d F Y') ?? '—' }}<br>Orang Tua / Wali,<br><br><br><br>( {{ $formData['guardian_name'] }} )</td>
    </tr>
</table>
</body>
</html>
