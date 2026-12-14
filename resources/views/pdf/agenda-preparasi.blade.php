@php
  // Susunan judul, kolom, dan catatan kaki mengikuti sheet "AGND NKRPS NOV" dari Balai.
  $kolom = \App\Support\AgendaPreparasi::KOLOM;
  $grup = collect($kolom)->groupBy(0);
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Agenda Preparasi {{ $bulan->format('m-Y') }}</title>
<style>
  @page { margin: 9mm 8mm 13mm; }
  body { font-family: 'DejaVu Sans', sans-serif; color: #111; font-size: 6pt; }
  .judul { text-align: center; font-weight: bold; font-size: 9pt; line-height: 1.3; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 0.6pt solid #111; padding: 1.5px 1px; vertical-align: middle; text-align: center; }
  th { font-size: 5.2pt; }
  td.kiri { text-align: left; padding-left: 2px; }
  .nw { white-space: nowrap; }
  tr { page-break-inside: avoid; }
  .kaki { position: fixed; bottom: -8mm; left: 0; font-size: 6.5pt; }
</style>
</head>
<body>
  <div class="kaki">{{ \App\Support\AgendaPreparasi::KODE_FORMULIR }}</div>
  {{-- Logo KKP di kiri judul, seperti gambar di sheet asli. --}}
  <table style="width:auto;margin:0 auto 7px"><tr>
    <td style="border:0;padding:0 5mm 0 0"><img src="{{ \App\Support\Pdf::logo('kkp') }}" style="width:19mm;height:17mm" alt="Logo KKP"></td>
    <td class="judul" style="border:0;padding:0">FORMULIR SISTEM MANAJEMEN INTEGRASI<br>UPT BALAI PENGENDALIAN DAN PENGAWASAN<br>MUTU HASIL KELAUTAN DAN PERIKANAN SURABAYA II<br>AGENDA PREPARASI CONTOH UJI</td>
  </tr></table>
  <table>
    <thead>
      <tr>
        <th rowspan="3">No</th>
        <th rowspan="3" colspan="2">Tanggal</th>
        <th rowspan="3">Nomor Contoh Uji</th>
        <th rowspan="3">Jenis Contoh Uji</th>
        <th rowspan="3">Target Organ</th>
        <th colspan="{{ count($kolom) + 1 }}">&nbsp;</th>
      </tr>
      <tr>
        @foreach ($grup as $nama => $isi)
          @if ($isi[0][1] === null)<th rowspan="2">{{ $nama }}</th>
          @else<th colspan="{{ $isi->count() }}">{{ $nama }}</th>@endif
        @endforeach
        <th rowspan="2" style="width:15mm">KET</th>
      </tr>
      <tr>@foreach ($kolom as $k)@if ($k[1] !== null)<th>{{ $k[1] }}</th>@endif @endforeach</tr>
    </thead>
    <tbody>
      @forelse ($baris as $b)
        <tr>
          <td>{{ $b['no'] }}</td>
          <td>{{ $b['tanggal']?->format('j') }}</td>
          <td class="nw">{{ $b['tanggal']?->locale('id')->translatedFormat('F Y') }}</td>
          <td class="nw">{{ $b['kode'] }}</td>
          <td class="kiri" style="width:29mm">{{ $b['jenis'] }}</td>
          <td class="kiri nw">{!! collect($b['organ'])->map(fn ($o) => ($o[1] ? '☑' : '□').' '.e($o[0]))->join('<br>') !!}</td>
          @foreach ($b['berat'] as $g)<td style="width:5.4mm">{{ $g }}</td>@endforeach
          <td></td>
        </tr>
      @empty
        <tr><td colspan="{{ count($kolom) + 7 }}" style="padding:10px">Belum ada sampel yang surat tugasnya terbit di bulan ini.</td></tr>
      @endforelse
    </tbody>
  </table>
</body>
</html>
