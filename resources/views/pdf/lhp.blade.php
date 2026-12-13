@php
  $S = \App\Models\Setting::class;
  $pemohon = $p->pemohon;
  $catatanSatu = \App\Models\Lhu::catatanHtml($lhu->coret());
  $urlCek = route('verifikasi', $lhu->kode_verifikasi);
  $tgl = fn ($d) => $d ? $d->copy()->setTimezone(config('app.timezone'))->locale('id')->translatedFormat('j F Y') : '-';
  $mulai = $p->tahap->min('masuk_at');
  $akhir = $p->tahap->max('selesai_at');
  $rentang = $mulai ? $tgl($mulai).($akhir && $tgl($akhir) !== $tgl($mulai) ? ' – '.$tgl($akhir) : '') : '-';
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>LHP {{ $lhu->nomor }}</title>
<style>
  @page { margin: 9mm 14mm 8mm; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.4pt; color: #111; line-height: 1.22; }
  i { color: #333; }
  .kop { border-bottom: 2px solid #111; padding-bottom: 6px; width: 100%; }
  .kop td { vertical-align: middle; }
  .tengah { text-align: center; }
  h1 { font-size: 12pt; margin: 6px 0 0; text-align: center; text-decoration: underline; text-transform: uppercase; }
  .data td { padding: 0.5px 0; vertical-align: top; }
  table.hasil { width: 100%; border-collapse: collapse; margin-top: 6px; font-size: 7.6pt; }
  table.hasil th, table.hasil td { border: 0.8px solid #111; padding: 2px 3px; vertical-align: top; }
  table.hasil th { text-align: center; vertical-align: middle; }
  .catatan td { vertical-align: top; font-size: 7.1pt; }
  .kecil { font-size: 6.8pt; }
  .tebal { font-weight: bold; }
</style>
</head>
<body>
@foreach ($halaman as $hal)
  @php $perBidang = $hal['parameter']->groupBy('bidang'); @endphp
  <div @if (! $loop->last) style="page-break-after:always" @endif>
  @include('pdf._kop')

  <h1>Hasil Uji</h1>
  <div class="tengah"><i>Test Result</i></div>
  <div class="tengah tebal" style="margin-top:3px">Nomor/<i>Number</i> : {{ $lhu->nomor }}</div>

  <p style="margin:6px 0 2px">Menyatakan bahwa :<br><i>This is certify that</i></p>
  <table class="data">
    @foreach ([
      ['Pelanggan', 'Customer', $p->namaPelanggan()],
      ['Alamat', 'Address', $p->alamat ?: ($pemohon->alamat ?: '-')],
      ['Tanggal Penerimaan', 'Receipt date', $tgl($p->diterima_at ?? $p->created_at)],
      ['Jenis sampel', 'Type of sample', $hal['nama']],
      ['Kode sampel', 'Sample code', $hal['kode'] ?: '-'],
      ['Tanggal Pengujian', 'Testing date', $rentang],
    ] as $i => [$id, $en, $isi])
      <tr><td style="width:5mm">{{ $i + 1 }}.</td><td style="width:60mm">{{ $id }}/ <i>{{ $en }}</i></td><td style="width:4mm">:</td><td class="tebal">{{ $isi }}</td></tr>
    @endforeach
  </table>

  @if ($hal['parameter']->isNotEmpty())
    <table class="hasil">
      <thead>
        <tr>
          <th style="width:6mm">No.</th><th style="width:20mm">Bidang Pengujian/<br><i>Test Field</i></th><th style="width:28mm">Parameter/<br><i>Parameters</i></th>
          <th style="width:22mm">Hasil (satuan)/<br><i>Result (unit)</i></th><th style="width:25mm">Persyaratan Mutu/<br><i>Quality Requirement</i></th>
          <th style="width:30mm">Metode Acuan/<br><i>Reference Method</i></th><th>Keterangan/<br><i>Information</i></th>
        </tr>
      </thead>
      <tbody>
        @foreach ($perBidang as $bidang => $list)
          @foreach ($list->values() as $j => $x)
            <tr>
              @if ($j === 0)
                <td class="tengah" rowspan="{{ $list->count() }}">{{ $loop->parent->iteration }}.</td>
                <td rowspan="{{ $list->count() }}">{{ $bidang }}</td>
              @endif
              <td>{{ $x->nama }}@unless($x->akreditasi)*@endunless</td>
              <td @if($x->memenuhi === false) class="tebal" @endif>{!! \App\Support\Pangkat::html($x->hasil) !!}</td>
              <td>{!! $x->persyaratan ? \App\Support\Pangkat::html($x->persyaratan) : '-' !!}</td>
              <td>{{ $x->metode }}</td>
              <td>{{ $x->keterangan }}</td>
            </tr>
          @endforeach
        @endforeach
      </tbody>
    </table>
  @else
    <table class="hasil">
      <thead><tr><th style="width:7mm">No.</th><th>Pengujian</th><th>Hasil</th></tr></thead>
      <tbody>@foreach ($hasilLama as $i => $h)<tr><td class="tengah">{{ $i + 1 }}.</td><td>{{ $h->lab->nama }}</td><td>{{ $h->positif() ? 'Positif' : 'Negatif' }}</td></tr>@endforeach</tbody>
    </table>
  @endif

  <table class="catatan" style="margin-top:6px;width:100%">
    <tr>
      <td style="width:16mm">Catatan/<br><i>Note</i></td><td style="width:3mm">:</td>
      <td>
        1. {!! $catatanSatu[0] !!}<br>
        <i>{!! $catatanSatu[1] !!}</i><br>
        2. Laporan hasil uji ini terdiri dari 1 (satu) lembar asli (Stempel Asli)/ <i>This report of test consists of 1 (one) page original (Original Sign).</i><br>
        3. Laporan hasil uji ini tidak boleh digandakan, kecuali secara lengkap dan seijin tertulis Kepala Balai PPMHKP Surabaya II (Stempel Copy)/
        <i>This report of test shall not be reproduced (copied) except for the completed one and with the written permission of the Head of the Technical Implementation Unit (Copy Sign).</i>
      </td>
    </tr>
  </table>

  <table style="width:100%;margin-top:6px;page-break-inside:avoid">
    <tr>
      <td style="width:55%;vertical-align:bottom">
        <table><tr>
          <td style="width:24mm"><img src="{{ \App\Support\Pdf::svg(\App\Support\Qr::svg($urlCek, 160)) }}" style="width:22mm;height:22mm"></td>
          <td class="kecil" style="vertical-align:middle">
            <b>Pindai untuk cek keaslian</b><br>{{ $urlCek }}<br>
            Kode verifikasi <b>{{ $lhu->kode_verifikasi }}</b>
          </td>
        </tr></table>
      </td>
      <td class="tengah" style="vertical-align:bottom">
        {{ $S::get('kota_lhp') }}, {{ $tgl($lhu->validated_at) }}<br>
        {!! $lhu->jabatanHtml()[0] !!}<br>
        <i>{!! $lhu->jabatanHtml()[1] !!}</i><br>
        {{-- Tanda tangan penanda tangan, misalnya Bu Tya, dari PDF yang diunggah saat pengesahan. Dicetak di kiri namanya. --}}
        @php $ttdPenanda = $p->persetujuan->where('jenis', \App\Models\Persetujuan::SAH)->sortByDesc('id')->first()?->paraf_gambar; @endphp
        {{-- TTE sesuai contoh Pak Eka 3 Des: logo KKP + tulisan. --}}
        <table style="margin:1.5mm auto;border-collapse:collapse"><tr>
          <td style="padding:0 2mm 0 0;vertical-align:middle"><img src="{{ \App\Support\Pdf::logo('kkp') }}" style="width:16.5mm;height:15mm"></td>
          <td style="padding:0;vertical-align:middle;text-align:left;font-family:Helvetica, Arial, sans-serif;font-size:8.6pt;font-weight:bold;line-height:1.2">Ditandatangani<br>Secara Elektronik</td>
        </tr></table>
        {{-- Zoom 10 Des: nama dan NIP sejajar dan tetap di tengah, NIP dicetak tebal seperti nama.
             Zoom 13 Des: paraf Admin Lab menempel di kiri nama, sebaris dengan nama dan tidak turun ke NIP. Kolom kanan kosong selebar kolom paraf supaya nama tetap di tengah;
             gambar tanda tangan unggahan menjorok ke kiri tanpa menambah lebar. --}}
        @php $parafAdmin = $p->persetujuan->where('jenis', \App\Models\Persetujuan::PARAF_ADMIN)->sortByDesc('id')->first()?->paraf_gambar; @endphp
        @php $lebarSisi = ($parafAdmin || $ttdPenanda) ? 16 : 0; @endphp
        <table style="margin:0 auto;border-collapse:collapse"><tr>
          @if ($lebarSisi)<td style="width:{{ $lebarSisi }}mm;padding:0;vertical-align:bottom;text-align:right;white-space:nowrap">@if ($ttdPenanda)<img src="{{ $ttdPenanda }}" style="height:15mm;max-width:29mm;vertical-align:bottom;margin-left:-30mm">@endif @if ($parafAdmin)<img src="{{ $parafAdmin }}" style="height:9mm;max-width:15mm;vertical-align:bottom">@endif</td>@endif
          <td style="padding:0 0 0 0.5mm;vertical-align:bottom;text-align:center;white-space:nowrap"><b style="text-decoration:underline">{{ $lhu->namaPenanda() }}</b></td>
          @if ($lebarSisi)<td style="width:{{ $lebarSisi }}mm;padding:0 0 0 0.5mm"></td>@endif
        </tr>
        @if ($lhu->nipPenanda())<tr>
          @if ($lebarSisi)<td style="padding:0"></td>@endif
          <td style="padding:0 0 0 0.5mm;text-align:center;white-space:nowrap"><b>NIP. {{ $lhu->nipPenanda() }}</b></td>
          @if ($lebarSisi)<td style="padding:0"></td>@endif
        </tr>@endif
        </table>
      </td>
    </tr>
  </table>

  <div class="kecil" style="margin-top:6px;border-top:0.6px solid #999;padding-top:3px">
    *) parameter belum akreditasi/<i>parameter not yet accredited</i><br>
    **) Coret yang tidak sesuai/<i>Cross out whichever does not apply</i><br>
    {{ $S::get('kode_formulir_lhp') }}
  </div>
  </div>
@endforeach
</body>
</html>
