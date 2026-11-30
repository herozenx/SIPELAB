@php
  $S = \App\Models\Setting::class;
  $pemohon = $p->pemohon;
  $tgl = fn ($d) => $d ? $d->copy()->setTimezone(config('app.timezone'))->locale('id')->translatedFormat('j F Y, H.i') : '-';
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Bukti Terima Sampel {{ $p->kode_sampel }}</title>
<style>
  @page { margin: 16mm 18mm; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #111; line-height: 1.35; }
  .kop { border-bottom: 2px solid #111; padding-bottom: 6px; width: 100%; }
  .tengah { text-align: center; }
  h1 { font-size: 13pt; margin: 12px 0 2px; text-align: center; text-decoration: underline; text-transform: uppercase; }
  .data td { padding: 2px 0; vertical-align: top; }
  table.tabel { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 8.8pt; }
  table.tabel th, table.tabel td { border: 0.8px solid #111; padding: 3px 5px; }
  .kecil { font-size: 7.8pt; color: #444; }
</style>
</head>
<body>
  <table class="kop">
    <tr>
      <td style="width:22mm"><img src="{{ \App\Support\Pdf::logo('kkp') }}" style="width:18mm;height:16.4mm"></td>
      <td class="tengah">
        <div style="font-weight:bold">KEMENTERIAN KELAUTAN DAN PERIKANAN</div>
        <div style="font-size:10.5pt;font-weight:bold;text-transform:uppercase">{{ $S::get('nama_instansi') }}</div>
        <div style="font-size:7.5pt">{{ $S::get('alamat_instansi') }}</div>
      </td>
      <td style="width:22mm;text-align:center;font-size:5pt;line-height:1.1"><img src="{{ \App\Support\Pdf::logo('kan') }}" style="width:21mm;height:8.6mm"><br>Laboratorium Penguji<br>LP-573-IDN</td>
    </tr>
  </table>

  <h1>Bukti Terima Sampel</h1>
  <div class="tengah"><b>Kode sampel: {{ $p->kode_sampel }}</b>@if ($p->no_agenda) &nbsp;·&nbsp; No. agenda: <b>{{ $p->no_agenda }}</b>@endif</div>

  <table class="data" style="margin-top:12px">
    @foreach ([
      ['Pelanggan', $p->namaPelanggan()],
      ['Alamat', $p->alamat ?: ($pemohon->alamat ?: '-')],
      ['Penanggung jawab', $p->diinputPetugas() ? ($p->pelanggan_telepon ? 'Telp. '.$p->pelanggan_telepon : '-') : $pemohon->nama.($pemohon->telepon ? ' ('.$pemohon->telepon.')' : '')],
      ['Jenis sampel', $p->produk->isNotEmpty()
          ? $p->produk->map(fn ($x) => ($p->produk->count() > 1 && $x->kode ? $x->kode.' ' : '').$x->nama.($x->komoditas ? ' ('.$x->komoditas.')' : '').' – '.$x->jumlah.' sampel'.($x->berat ? ', '.$x->berat : ''))->join('; ')
          : $p->nama_sampel.' ('.$p->jenis_komoditas.')'],
      ['Jumlah sampel', $p->jumlah_sampel],
      ...($p->asal_sampel ? [['Asal sampel', $p->asal_sampel]] : []),
      ['Kondisi saat diterima', collect([$p->bentuk, $p->kemasan, $p->suhu !== null ? $p->suhu.' °C' : null, $p->berat])->filter()->join(', ') ?: '-'],
      ['Tujuan permohonan', $p->jenis_bayar->label().' ('.$p->jenis_bayar->keterangan().')'],
      ['Tanggal diterima', $tgl($p->diterima_at)],
      ...($p->pemohon_setuju_at ? [['Pemohon menyetujui', 'Metode, biaya, dan waktu pengujian']] : []),
      ...($p->kaji_ulang ? [['Kaji ulang permintaan', 'Personel, bahan uji, dan alat uji siap. '.(\App\Services\Workflow::KESIMPULAN[$p->kaji_ulang['kesimpulan'] ?? ''] ?? '').(! empty($p->kaji_ulang['catatan']) ? ' ('.$p->kaji_ulang['catatan'].')' : '')]] : []),
    ] as [$label, $isi])
      <tr><td style="width:48mm">{{ $label }}</td><td style="width:4mm">:</td><td><b>{{ $isi }}</b></td></tr>
    @endforeach
  </table>

  <p style="margin:12px 0 2px">Parameter uji yang diminta:</p>
  <table class="tabel">
    <thead><tr><th style="width:8mm">No.</th>@if ($p->produk->count() > 1)<th>Produk</th>@endif<th>Bidang</th><th>Parameter</th><th>Metode acuan</th><th style="width:18mm">Jumlah uji</th></tr></thead>
    <tbody>
      @foreach ($p->parameter as $i => $x)
        <tr><td class="tengah">{{ $i + 1 }}</td>@if ($p->produk->count() > 1)<td>{{ $x->produk?->kode }}<br>{{ $x->produk?->nama }}</td>@endif<td>{{ $x->bidang }}</td><td>{{ $x->nama }}</td><td>{{ $x->metode }}</td><td class="tengah">{{ $x->jumlah }}</td></tr>
      @endforeach
    </tbody>
  </table>

  <table style="width:100%;margin-top:22px">
    <tr>
      <td class="tengah" style="width:50%">Pemohon,<div style="height:18mm"></div>( {{ $p->diinputPetugas() ? str_repeat('.', 30) : $pemohon->nama }} )</td>
      <td class="tengah">Petugas Penerima Contoh Uji,<div style="height:18mm"></div>( {{ $p->penerima?->nama ?? '……………………' }} )</td>
    </tr>
  </table>

  <p class="kecil" style="margin-top:18px">Simpan bukti ini. Sebutkan kode sampel saat menanyakan perkembangan pengujian. Status permohonan dapat dipantau di SILANTRO.<br>
  Dicetak {{ $tgl(now()) }}.</p>
</body>
</html>
