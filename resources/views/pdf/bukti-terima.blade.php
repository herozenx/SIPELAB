@php
  $S = \App\Models\Setting::class;
  $pemohon = $p->pemohon;
  $tanpaKurung = fn (?string $s) => trim((string) preg_replace('/\s*\([^)]*\)/', '', (string) $s)); // Balai 16 Des: tanpa keterangan dalam kurung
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
  @include('pdf._kop')

  <h1>Bukti Terima Sampel</h1>
  <div class="tengah"><b>Kode sampel: {{ $p->kode_sampel }}</b></div>

  <table class="data" style="margin-top:12px">
    @foreach ([
      ['Pelanggan', $p->namaPelanggan()],
      ['Alamat', $p->alamat ?: ($pemohon->alamat ?: '-')],
      ['Penanggung jawab', collect([$p->namaKontak(), $p->teleponKontak() ? 'telp. '.$p->teleponKontak() : null])->filter()->join(', ') ?: '-'],
      ['Jenis sampel', $p->produk->isNotEmpty()
          ? $p->produk->map(fn ($x) => ($p->produk->count() > 1 && $x->kode ? $x->kode.' ' : '').$x->nama.($x->komoditas ? ', komoditas '.$x->komoditas : '').' – '.$x->jumlah.' sampel'.($x->berat ? ', '.$x->berat : ''))->join('; ')
          : $p->nama_sampel.($p->jenis_komoditas ? ', komoditas '.$p->jenis_komoditas : '')],
      ['Jumlah sampel', $p->jumlah_sampel],
      ...($p->asal_sampel ? [['Asal sampel', $p->asal_sampel]] : []),
      ['Kondisi saat diterima', collect([$p->bentuk, $tanpaKurung($p->kemasan), $p->suhu !== null ? $p->suhu.' °C' : null, $p->berat])->filter()->join(', ') ?: '-'],
      ['Tujuan permohonan', $tanpaKurung($p->jenis_bayar->label())],
      ['Tanggal diterima', $tgl($p->diterima_at)],
      ...($p->pemohon_setuju_at ? [['Pemohon menyetujui', 'Metode, biaya, dan waktu pengujian']] : []),
      ...($p->kaji_ulang ? [['Kaji ulang permintaan', 'Personel, bahan uji, dan alat uji siap. '.collect($p->kesimpulanKaji())->map(fn ($k) => $tanpaKurung(\App\Services\Workflow::KESIMPULAN[$k] ?? null))->filter()->join('; ').(! empty($p->kaji_ulang['catatan']) ? '. Catatan: '.$p->kaji_ulang['catatan'] : '')]] : []),
    ] as [$label, $isi])
      <tr><td style="width:48mm">{{ $label }}</td><td style="width:4mm">:</td><td><b>{{ $isi }}</b></td></tr>
    @endforeach
  </table>

  <p style="margin:12px 0 2px">Parameter uji yang diminta:</p>
  <table class="tabel">
    <thead><tr><th style="width:8mm">No.</th>@if ($p->produk->count() > 1)<th>Produk</th>@endif<th>Bidang</th><th>Parameter</th><th>Metode acuan</th><th style="width:18mm">Jumlah uji</th></tr></thead>
    <tbody>
      @foreach ($p->parameter as $i => $x)
        <tr><td class="tengah">{{ $i + 1 }}</td>@if ($p->produk->count() > 1)<td>{{ $x->produk?->kode }}<br>{{ $x->produk?->nama }}</td>@endif<td>{{ $x->bidang }}</td><td>{{ ilmiah($x->nama) }}</td><td>{{ $x->metode }}</td><td class="tengah">{{ $x->jumlah }}</td></tr>
      @endforeach
    </tbody>
  </table>

  <table style="width:100%;margin-top:22px">
    <tr>
      <td class="tengah" style="width:50%">Pemohon,{!! \App\Support\GambarTtd::html($p->ttd(\App\Models\TandaTangan::PEMOHON), 18) !!}( {{ $p->namaKontak() ?: str_repeat('.', 30) }} )</td>
      <td class="tengah">Petugas Penerima Contoh Uji,{!! \App\Support\GambarTtd::html($p->ttd(\App\Models\TandaTangan::PENERIMA), 18) !!}( {{ $p->namaPenerima() ?: '……………………' }} )</td>
    </tr>
  </table>

  <p class="kecil" style="margin-top:18px">Simpan bukti ini. Sebutkan kode sampel saat menanyakan perkembangan pengujian. Status permohonan dapat dipantau di SILANTRO.<br>
  Dicetak {{ $tgl(now()) }}.</p>
</body>
</html>
