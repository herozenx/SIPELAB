@php
  // Mengikuti formulir FPPCU Balai (FL/OK/SUB II/8.5.2.a): file "FPPCU 2026 Cetak A4 or F4.pdf".
  // Catatan Balai 16 Des: parameter ditulis lengkap ke bawah, kondisi & kemasan ditulis langsung tanpa kode, titik uji hanya angkanya, legenda dihapus.
  $pemohon = $p->pemohon;
  $kontak = $p->namaKontak();
  $telepon = $p->teleponKontak();
  $tgl = fn ($d) => $d ? $d->copy()->setTimezone(config('app.timezone'))->locale('id')->translatedFormat('j F Y') : '';
  $produk = $p->produk->isNotEmpty() ? $p->produk : collect([(object) ['id' => null, 'urut' => 1, 'nama' => $p->nama_sampel, 'berat' => $p->berat, 'titik_uji' => null]]);
  $baris = $produk->values()->map(fn ($x, $i) => [
      'kode' => chr(97 + $i),
      'nama' => $x->nama,
      'param' => ($x->id ? $p->parameter->where('produk_id', $x->id) : $p->parameter)->pluck('nama')->filter()->unique()->map(fn ($n) => (string) ilmiah(\App\Support\ParameterBawaan::NAMA_LENGKAP[$n] ?? $n))->values(),
      'titik' => $x instanceof \App\Models\PermohonanProduk ? $x->titikUji() : [],
      'berat' => $x->berat ?: $p->berat,
  ]);
  $kosong = max(0, 10 - (int) $baris->sum(fn ($b) => max(1, ceil($b['param']->count() * 0.7))));
  $kotak = fn ($ya) => $ya ? '&#9745;' : '&#9744;';
  $kaji = $p->kaji_ulang ?? [];
  $kesimpulan = $p->kesimpulanKaji();
  $setuju = (bool) $p->pemohon_setuju_at;
  $personel = collect([$kontak, $telepon])->filter()->join(' / ');
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>FPPCU {{ $p->kodeTampil() }}</title>
<style>
  @page { margin: 9mm 11mm 8mm 13mm; }
  body { font-family: 'Times New Roman', 'DejaVu Serif', serif; font-size: 8.2pt; color: #111; line-height: 1.12; }
  .c { text-align: center; }
  .en { font-style: italic; font-size: 7pt; }
  .isi { border-bottom: 0.6pt solid #111; padding: 0 2px 1px; font-family: 'DejaVu Sans', sans-serif; font-size: 8.4pt; }
  table.data td { padding: 1px 0; vertical-align: bottom; }
  table.data .lbl { border-bottom: 0.6pt solid #111; }
  table.uji { width: 100%; border-collapse: collapse; margin-top: 2px; }
  table.uji th, table.uji td { border: 0.6pt solid #111; padding: 1px 3px; font-size: 7.8pt; }
  table.uji th { font-weight: bold; vertical-align: top; }
  table.uji th u { text-decoration: underline; }
  table.uji th .en { font-weight: normal; }
  table.uji td { height: 5.2mm; font-family: 'DejaVu Sans', sans-serif; }
  .kotak { border: 0.6pt solid #111; padding: 3px 5px; vertical-align: top; font-size: 7.8pt; }
  .cek { font-family: 'DejaVu Sans', sans-serif; font-size: 8.6pt; }
  .bul { font-family: 'DejaVu Sans', sans-serif; }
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

  <div class="c" style="margin-top:8px;font-weight:bold;font-size:8.4pt;white-space:nowrap">FORMULIR PERMOHONAN PENGUJIAN CONTOH UJI (FPPCU) DAN KAJI ULANG PERMINTAAN PENGUJIAN</div>
  <div class="c" style="margin-top:3px;font-weight:bold;font-size:9pt">NO: {{ $nomor }}</div>

  <table class="data" style="width:100%;margin-top:8px;border-collapse:collapse">
    @foreach ([
      ['Nama Customer', 'Customer Name', $p->namaPelanggan(), false],
      ['Alamat', 'Address', $p->alamat ?: (string) $pemohon?->alamat, true],
      ['Personel yang dihubungi/ Telp', 'Address Contact person/ Phone', $personel, false],
      ['Tgl. Penerimaan Contoh Uji', 'Date of Sample Received', $tgl($p->diterima_at), false],
      ['Kode Contoh Uji', 'Code of Sample (di isi admin Lab)', (string) $p->kode_sampel, false],
    ] as [$id, $en, $nilai, $duaBaris])
      <tr>
        <td style="width:54mm;padding-left:8mm;white-space:nowrap"><b style="display:block;border-bottom:0.6pt solid #111">{{ $id }}</b><span class="en">{{ $en }}</span></td>
        <td style="width:5mm;padding-left:2mm;vertical-align:top;padding-top:3px">:</td>
        <td class="isi" style="vertical-align:top">{{ $nilai }}</td>
      </tr>
      @if ($duaBaris)
        <tr><td></td><td></td><td class="isi" style="height:4mm"></td></tr>
      @endif
    @endforeach
  </table>

  <p style="margin:6px 0 1px 8mm"><b>Untuk diuji sebagai berikut</b> / <i>For the following testing</i> :</p>
  <table class="uji">
    <thead>
      <tr>
        <th rowspan="2" style="width:9mm"><u>Kode</u><br><span class="en">Code</span></th>
        <th rowspan="2"><u>Contoh Uji</u><br><span class="en">Sample</span></th>
        <th rowspan="2" style="width:50mm"><u>Parameter Uji</u><br><span class="en">Test Parameters</span></th>
        <th rowspan="2" style="width:20mm"><u>Titik Uji</u><br><span class="en">Sampling Point</span></th>
        <th colspan="3"><u>Kondisi Contoh Uji</u><br><span class="en">Samples Condition</span></th>
        <th rowspan="2" style="width:20mm"><u>Berat/Volume</u><br><span class="en">Weight/Volume</span><br>(gram/ml)</th>
      </tr>
      <tr><th style="width:14mm">Bentuk</th><th style="width:19mm">Kemasan</th><th style="width:12mm">Suhu</th></tr>
    </thead>
    <tbody>
      @foreach ($baris as $b)
        <tr>
          <td class="c">{{ $b['kode'] }}</td>
          <td>{{ $b['nama'] }}</td>
          <td>{!! $b['param']->join('<br>') !!}</td>
          <td class="c">{{ implode(', ', $b['titik']) }}</td>
          <td class="c">{{ $p->bentuk }}</td>
          <td class="c">{{ $p->kemasan }}</td>
          <td style="text-align:right">{{ $p->suhu !== null && $p->suhu !== '' ? $p->suhu : '' }}&deg;C</td>
          <td class="c">{{ $b['berat'] }}</td>
        </tr>
      @endforeach
      @for ($i = 0; $i < $kosong; $i++)
        <tr>
          <td></td><td></td><td></td><td></td><td></td><td></td><td style="text-align:right">&deg;C</td><td></td>
        </tr>
      @endfor
    </tbody>
  </table>

  <table style="width:100%;margin-top:10px;border-collapse:separate;border-spacing:6px 0">
    <tr>
      <td class="kotak" style="width:33%">
        <b>Kaji Ulang Permintaan</b> :<br>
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
        <b>Kesimpulan</b> &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<b>:</b><br>
        <span class="cek">{!! $kotak(in_array('dapat', $kesimpulan, true)) !!}</span> Permintaan dapat dilayani<br><span class="en">&nbsp;&nbsp;&nbsp;&nbsp;Order can be serviced</span><br>
        <span class="cek">{!! $kotak(in_array('tidak', $kesimpulan, true)) !!}</span> Permintaan tidak dapat dilayani<br><span class="en">&nbsp;&nbsp;&nbsp;&nbsp;Order can't be serviced</span><br>
        <span class="cek">{!! $kotak(in_array('eksternal', $kesimpulan, true)) !!}</span> Laboratorium eksternal (terlampir)<br><span class="en">&nbsp;&nbsp;&nbsp;&nbsp;External laboratory</span>
      </td>
    </tr>
  </table>

  <table style="width:100%;margin-top:6px;border-collapse:collapse">
    <tr>
      <td class="c" style="width:33%;vertical-align:top">Mengetahui,{!! \App\Support\GambarTtd::html($ttdMengetahui ?? null, 13) !!}( {{ $mengetahui ?: str_repeat('.', 30) }} )</td>
      <td class="c" style="width:34%;vertical-align:top">Petugas Penerima Contoh Uji <span class="bul">&bull;</span>){!! \App\Support\GambarTtd::html($p->ttd(\App\Models\TandaTangan::PENERIMA), 13) !!}( {{ $p->namaPenerima() ?: str_repeat('.', 30) }} )</td>
      <td class="c" style="vertical-align:top">Pemohon <span class="bul">&bull;</span>){!! \App\Support\GambarTtd::html($p->ttd(\App\Models\TandaTangan::PEMOHON), 13) !!}( {{ $kontak ?: str_repeat('.', 30) }} )</td>
    </tr>
  </table>

  <p style="margin-top:4px;font-size:6.6pt"><b><span class="bul">&bull;</span>) Tidak boleh personel Laboratorium</b><br><i>FL/OK/SUB II/8.5.2.a</i></p>
</body>
</html>
