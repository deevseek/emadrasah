<style>
@page{margin:20mm 20mm 18mm}
body{font-family:DejaVu Sans,sans-serif;font-size:10.5px;color:#111;line-height:1.45}
.kop{width:100%;border-collapse:collapse;border-bottom:3px double #111;margin:0 0 22px;padding:0 0 9px;text-align:center}
.kop td{vertical-align:middle}
.kop-logo{width:82px;text-align:center}
.kop-logo img{width:66px;height:66px;object-fit:contain}
.kop-identitas{padding:0 8px}
.kop-instansi{font-size:10px;font-weight:bold;letter-spacing:.3px;margin:0;text-transform:uppercase}
.kop h1{font-size:17px;line-height:1.2;margin:2px 0 3px;text-transform:uppercase}
.kop-alamat,.kop-kontak,.kop-nomor{font-size:9px;margin:1px 0}
.title{text-align:center;text-decoration:underline;font-size:14px;font-weight:bold;margin:18px 0 4px}
.data{width:100%;border-collapse:collapse}.data td{padding:4px;vertical-align:top}.data td:first-child{width:35%}
.sign{margin-top:45px;text-align:right}.small{font-size:8px;overflow-wrap:anywhere}
</style>
<table class="kop"><tr>
<td class="kop-logo">@if($school?->logo_path && is_file(storage_path('app/public/'.$school->logo_path)))<img src="{{ storage_path('app/public/'.$school->logo_path) }}" alt="Logo {{ $school->name }}">@endif</td>
<td class="kop-identitas">
@if($school?->status || $school?->education_level)<p class="kop-instansi">{{ collect([$school?->status, $school?->education_level])->filter()->join(' · ') }}</p>@endif
<p class="kop-instansi">{{ $school?->name ?: 'Nama Madrasah/ Sekolah' }}</p>
<h1>{{ $school?->display_name ?: 'Identitas Sekolah Belum Diatur' }}</h1>
@if($school?->nsm || $school?->npsn)<p class="kop-nomor">@if($school?->nsm)NSM: {{ $school->nsm }}@endif @if($school?->nsm && $school?->npsn) &nbsp;|&nbsp; @endif @if($school?->npsn)NPSN: {{ $school->npsn }}@endif</p>@endif
@if($school?->display_address)<p class="kop-alamat">{{ $school->display_address }}</p>@endif
@if($school?->phone || $school?->whatsapp || $school?->email || $school?->website)<p class="kop-kontak">{{ collect([$school?->phone ?: ($school?->whatsapp ? 'WhatsApp '.$school->whatsapp : null), $school?->email, $school?->website])->filter()->join(' · ') }}</p>@endif
</td></tr></table>
