@php
  // Mengikuti formulir FPPCU Balai (FL/OK/SUB II/8.5.2.a), contoh foto yang dikirim 10 Des.
  $pemohon = $p->pemohon;
  $kontak = $p->diinputPetugas() ? '' : (string) $pemohon?->nama;
  $telepon = $p->pelanggan_telepon ?: ($p->diinputPetugas() ? '' : (string) $pemohon?->telepon);
  $tgl = fn ($d) => $d ? $d->copy()->setTimezone(config('app.timezone'))->locale('id')->translatedFormat('j F Y') : '';
  $bentuk = array_search($p->bentuk, ['Beku', 'Segar', 'Kering', 'Cair', 'Lainnya'], true);
  $kemasan = array_search($p->kemasan, ['Plastik', 'Karton (MC)', 'Kaleng', 'Botol', 'Lainnya'], true);
  $produk = $p->produk->isNotEmpty() ? $p->produk : collect([(object) ['id' => null, 'urut' => 1, 'nama' => $p->nama_sampel, 'berat' => $p->berat, 'titik_uji' => null]]);
  $baris = $produk->values()->map(fn ($x, $i) => [
      'kode' => chr(97 + $i),
      'nama' => $x->nama,
      'param' => ($x->id ? $p->parameter->where('produk_id', $x->id) : $p->parameter)->pluck('kode')->filter()->unique()->join(', '),
      'titik' => $x instanceof \App\Models\PermohonanProduk ? $x->titikUji() : [],
      'berat' => $x->berat ?: $p->berat,
  ]);
  $kosong = max(0, 10 - $baris->count());
  $kotak = fn ($ya) => $ya ? '&#9745;' : '&#9744;';
  $kaji = $p->kaji_ulang ?? [];
  $setuju = (bool) $p->pemohon_setuju_at;
  $leg = fn ($lab) => ($legenda[$lab] ?? collect())->map(fn ($x) => e($x->kode).' = '.e($x->nama).' metode '.e($x->metode).($x->akreditasi ? '*' : ''))->join('<br>');
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>FPPCU {{ $p->kode_sampel }}</title>
<style>
  @page { margin: 9mm 11mm 8mm 13mm; }
  body { font-family: 'Times New Roman', 'DejaVu Serif', serif; font-size: 8.2pt; color: #111; line-height: 1.12; }
  .c { text-align: center; }
  .en { font-style: italic; font-size: 6.4pt; color: #333; }
  .isi { border-bottom: 0.6pt solid #111; padding: 0 2px 1px; font-family: 'DejaVu Sans', sans-serif; font-size: 8.4pt; }
  table.data td { padding: 1px 0; vertical-align: bottom; }
  table.uji { width: 100%; border-collapse: collapse; margin-top: 2px; }
  table.uji th, table.uji td { border: 0.6pt solid #111; padding: 1px 3px; font-size: 7.8pt; }
  table.uji th { font-weight: bold; text-decoration: underline; vertical-align: top; }
  table.uji td { height: 5.2mm; font-family: 'DejaVu Sans', sans-serif; }
  .titik { font-size: 6.6pt; white-space: nowrap; text-align: center; padding: 1px 1px !important; }
  .leg { font-size: 6.2pt; line-height: 1.25; vertical-align: top; }
  .kotak { border: 0.6pt solid #111; padding: 3px 5px; vertical-align: top; font-size: 7.8pt; }
  .cek { font-family: 'DejaVu Sans', sans-serif; font-size: 8.6pt; }
</style>
</head>
<body>
  <table style="width:100%;border-collapse:collapse">
    <tr>
      <td style="width:22mm;vertical-align:middle"><img src="{{ \App\Support\Pdf::logo('kkp') }}" style="width:19mm;height:17mm"></td>
      <td class="c" style="font-weight:bold;font-size:10pt;line-height:1.2">
        KEMENTERIAN KELAUTAN DAN PERIKANAN<br>
        BADAN PENGENDALIAN DAN PENGAWASAN MUTU<br>
        HASIL KELAUTAN DAN PERIKANAN<br>
        LABORATORIUM PENGUJI BALAI PPMHKP SURABAYA II<br>
        <span style="font-size:8.6pt">Email : <u>lab.bkiperak@gmail.com</u></span>
      </td>
      <td style="width:24mm;vertical-align:middle;text-align:right"><img src="{{ \App\Support\Pdf::logo('kan-lab') }}" style="width:21.8mm;height:20.9mm"></td>
    </tr>
  </table>

  <div class="c" style="margin-top:6px;font-weight:bold;font-size:8.4pt;text-decoration:underline;white-space:nowrap">FORMULIR PERMOHONAN PENGUJIAN CONTOH UJI (FPPCU) DAN KAJI ULANG PERMINTAAN PENGUJIAN</div>
  <div class="c" style="font-weight:bold;font-size:9pt">NO: {{ $nomor }}</div>

  <table class="data" style="width:100%;margin-top:8px;border-collapse:collapse">
    @foreach ([
      ['Nama Customer', 'Customer Name', $p->namaPelanggan()],
      ['Alamat', 'Address', $p->alamat ?: (string) $pemohon?->alamat],
      ['Personel yang dihubungi', 'Address Contact person', $kontak],
      ['Nomor Telepon', 'Phone Number', $telepon],
      ['Tgl. Penerimaan Contoh Uji', 'Date of Sample Received', $tgl($p->diterima_at)],
      ['Kode Contoh Uji', 'Code of Sample (di isi admin Lab)', (string) $p->kode_sampel],
    ] as [$id, $en, $nilai])
      <tr>
        <td style="width:50mm"><b>{{ $id }}</b><br><span class="en">{{ $en }}</span></td>
        <td style="width:5mm">:</td>
        <td class="isi">{{ $nilai }}</td>
      </tr>
    @endforeach
  </table>

  <p style="margin:6px 0 1px">Untuk diuji sebagai berikut / <i>For the following testing</i></p>
  <table class="uji">
    <thead>
      <tr>
        <th rowspan="2" style="width:9mm">Kode<br><span class="en" style="text-decoration:none">Code</span></th>
        <th rowspan="2">Contoh Uji<br><span class="en" style="text-decoration:none">Sample</span></th>
        <th rowspan="2" style="width:40mm">Parameter Uji <sup>1)</sup><br><span class="en" style="text-decoration:none">Test Parameters</span></th>
        <th rowspan="2" style="width:31mm">Titik Uji<br><span class="en" style="text-decoration:none">Sampling Point</span></th>
        <th colspan="3">Kondisi Contoh Uji <sup>2)</sup><br><span class="en" style="text-decoration:none">Samples Condition</span></th>
        <th rowspan="2" style="width:20mm">Berat/Volume<br><span class="en" style="text-decoration:none">Weight Volume</span><br><span style="text-decoration:none">(gram/ml)</span></th>
      </tr>
      <tr><th style="width:11mm;text-decoration:none">Bentuk</th><th style="width:13mm;text-decoration:none">Kemasan</th><th style="width:12mm;text-decoration:none">Suhu</th></tr>
    </thead>
    <tbody>
      @foreach ($baris as $b)
        <tr>
          <td class="c">{{ $b['kode'] }}</td>
          <td>{{ $b['nama'] }}</td>
          <td>{{ $b['param'] }}</td>
          <td class="titik">@foreach (\App\Models\PermohonanProduk::TITIK_UJI as $t)<span class="cek">{!! $kotak(in_array($t, $b['titik'], true)) !!}</span>{{ $t }}&nbsp;@endforeach</td>
          <td class="c">{{ $bentuk !== false ? $bentuk + 1 : '' }}</td>
          <td class="c">{{ $kemasan !== false ? $kemasan + 1 : '' }}</td>
          <td style="text-align:right">{{ $p->suhu !== null && $p->suhu !== '' ? $p->suhu : '' }}&deg;C</td>
          <td class="c">{{ $b['berat'] }}</td>
        </tr>
      @endforeach
      @for ($i = 0; $i < $kosong; $i++)
        <tr>
          <td></td><td></td><td></td>
          <td class="titik">@foreach (\App\Models\PermohonanProduk::TITIK_UJI as $t)<span class="cek">&#9744;</span>{{ $t }}&nbsp;@endforeach</td>
          <td></td><td></td><td style="text-align:right">&deg;C</td><td></td>
        </tr>
      @endfor
    </tbody>
  </table>

  <table style="width:100%;margin-top:5px;border-collapse:collapse">
    <tr>
      <td class="leg" style="width:4mm">1)</td>
      <td class="leg" style="width:58mm"><b>Parameter Uji</b> <i>Test Parameters</i><br><b>KIMIA</b>/<i>CHEMICAL TEST</i><br>{!! $leg('Kimia') !!}</td>
      <td class="leg" style="width:62mm"><br><b>BAKTERI</b>/<i>BACTERIOLOGICAL TEST</i><br>{!! $leg('Mikrobiologi') !!}</td>
      <td class="leg">
        <br><b>ORGANOLEPTIK</b>/<i>ORGANOLEPTIC TEST</i><br>{!! $leg('Organoleptik') !!}<br>
        <b>RADIONUKLIDA</b>/<i>RADIONUCLIDE</i><br>{!! $leg('Radionuklida') !!}<br><br>
        2) <b>Kondisi Contoh Uji</b>/<i>Samples Condition</i><br>
        <b>Bentuk</b> &nbsp;: (1) Beku, (2) Segar, (3) Kering, (4) Cair, (5) dll<br>
        <b>Kemasan</b> : (1) Plastik, (2) Karton (MC), (3) Kaleng, (4) Botol, (5) dll
      </td>
    </tr>
  </table>
  <p class="leg" style="margin:4px 0 4px 10mm">* Ruang lingkup akreditasi/<i>Accredited Scope</i></p>

  <table style="width:100%;border-collapse:separate;border-spacing:6px 0">
    <tr>
      <td class="kotak" style="width:33%">
        Kaji Ulang Permintaan<br>
        <span class="cek">{!! $kotak(! empty($kaji['personel'])) !!}</span> Kesiapan personel laboratorium<br><span class="en">&nbsp;&nbsp;&nbsp;&nbsp;Ability of laboratory personel</span><br>
        <span class="cek">{!! $kotak(! empty($kaji['bahan'])) !!}</span> Kesiapan bahan uji<br><span class="en">&nbsp;&nbsp;&nbsp;&nbsp;Ability of analysis material</span><br>
        <span class="cek">{!! $kotak(! empty($kaji['alat'])) !!}</span> Kesiapan alat uji<br><span class="en">&nbsp;&nbsp;&nbsp;&nbsp;Ability of analysis instrument</span>
      </td>
      <td class="kotak" style="width:33%">
        <b>Pemohon Menyetujui :</b><br>
        <span class="cek">{!! $kotak($setuju) !!}</span> Metode Pengujian<br><span class="en">&nbsp;&nbsp;&nbsp;&nbsp;Testing Methode</span><br>
        <span class="cek">{!! $kotak($setuju) !!}</span> Biaya Pengujian<br><span class="en">&nbsp;&nbsp;&nbsp;&nbsp;Testing Fee</span><br>
        <span class="cek">{!! $kotak($setuju) !!}</span> Waktu Pengujian<br><span class="en">&nbsp;&nbsp;&nbsp;&nbsp;Testing Duration</span>
      </td>
      <td class="kotak">
        <b>Kesimpulan</b> &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;:<br>
        <span class="cek">{!! $kotak(($kaji['kesimpulan'] ?? '') === 'dapat') !!}</span> Permintaan dapat dilayani<br><span class="en">&nbsp;&nbsp;&nbsp;&nbsp;Order can be serviced</span><br>
        <span class="cek">{!! $kotak(($kaji['kesimpulan'] ?? '') === 'tidak') !!}</span> Permintaan tidak dapat dilayani<br><span class="en">&nbsp;&nbsp;&nbsp;&nbsp;Order can't be serviced</span><br>
        <span class="cek">{!! $kotak(($kaji['kesimpulan'] ?? '') === 'eksternal') !!}</span> Laboratorium eksternal (terlampir)<br><span class="en">&nbsp;&nbsp;&nbsp;&nbsp;External laboratory</span>
      </td>
    </tr>
  </table>

  <table style="width:100%;margin-top:6px;border-collapse:collapse">
    <tr>
      <td class="c" style="width:33%;vertical-align:top">Mengetahui,<div style="height:13mm"></div>{{ $mengetahui }}</td>
      <td class="c" style="width:34%;vertical-align:top">Petugas Penerima Contoh Uji *)<div style="height:13mm"></div>( {{ $p->penerima?->nama ?: str_repeat('.', 30) }} )</td>
      <td class="c" style="vertical-align:top">Pemohon *)<div style="height:13mm"></div>( {{ $kontak ?: str_repeat('.', 30) }} )</td>
    </tr>
  </table>

  <p style="margin-top:4px;font-size:6.6pt">*) Tidak boleh personel Laboratorium<br><i>FL/OK/SUB II/8.5.2.a</i></p>
</body>
</html>
