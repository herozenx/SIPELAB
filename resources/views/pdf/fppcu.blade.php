@php
  // Mengikuti formulir FPPCU Balai (FL/OK/SUB II/8.5.2.a): file "FPPCU 2026 Cetak A4 or F4.pdf".
  $pemohon = $p->pemohon;
  $kontak = $p->namaKontak();
  $telepon = $p->teleponKontak();
  $tgl = fn ($d) => $d ? $d->copy()->setTimezone(config('app.timezone'))->locale('id')->translatedFormat('j F Y') : '';
  $bentuk = array_search($p->bentuk, ['Beku', 'Segar', 'Kering', 'Cair', 'Lainnya'], true);
  $kemasan = array_search($p->kemasan, ['Plastik', 'Karton (MC)', 'Kaleng', 'Botol', 'Lainnya'], true);
  $produk = $p->produk->isNotEmpty() ? $p->produk : collect([(object) ['id' => null, 'urut' => 1, 'nama' => $p->nama_sampel, 'berat' => $p->berat, 'titik_uji' => null]]);
  $baris = $produk->values()->map(fn ($x, $i) => [
      'kode' => chr(97 + $i),
      'nama' => $x->nama,
      'param' => ($x->id ? $p->parameter->where('produk_id', $x->id) : $p->parameter)->pluck('nama')->filter()->unique()->map(fn ($n) => (string) ilmiah($n))->join(', '),
      'titik' => $x instanceof \App\Models\PermohonanProduk ? $x->titikUji() : [],
      'berat' => $x->berat ?: $p->berat,
  ]);
  $kosong = max(0, 10 - $baris->count());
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
<title>FPPCU {{ $p->kode_sampel }}</title>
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
  .titik { font-size: 6.8pt; white-space: nowrap; text-align: center; padding: 1px 1px !important; }
  .leg { font-size: 5.9pt; line-height: 1.25; vertical-align: top; }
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
        <th rowspan="2" style="width:44mm"><u>Parameter Uji</u> <sup>1)</sup><br><span class="en">Test Parameters</span></th>
        <th rowspan="2" style="width:24mm"><u>Titik Uji</u><br><span class="en">Sampling Point</span></th>
        <th colspan="3"><u>Kondisi Contoh Uji</u> <sup>2)</sup><br><span class="en">Samples Condition</span></th>
        <th rowspan="2" style="width:20mm"><u>Berat/Volume</u><br><span class="en">Weight/Volume</span><br>(gram/ml)</th>
      </tr>
      <tr><th style="width:11mm">Bentuk</th><th style="width:13mm">Kemasan</th><th style="width:10mm">Suhu</th></tr>
    </thead>
    <tbody>
      @foreach ($baris as $b)
        <tr>
          <td class="c">{{ $b['kode'] }}</td>
          <td>{{ $b['nama'] }}</td>
          <td>{!! $b['param'] !!}</td>
          <td class="titik">@foreach (\App\Models\PermohonanProduk::TITIK_UJI as $t)<span class="cek">{!! $kotak(in_array($t, $b['titik'], true)) !!}</span>{{ $t }}{{ $loop->last ? '' : ' ' }}@endforeach</td>
          <td class="c">{{ $bentuk !== false ? $bentuk + 1 : '' }}</td>
          <td class="c">{{ $kemasan !== false ? $kemasan + 1 : '' }}</td>
          <td style="text-align:right">{{ $p->suhu !== null && $p->suhu !== '' ? $p->suhu : '' }}&deg;C</td>
          <td class="c">{{ $b['berat'] }}</td>
        </tr>
      @endforeach
      @for ($i = 0; $i < $kosong; $i++)
        <tr>
          <td></td><td></td><td></td>
          <td class="titik">@foreach (\App\Models\PermohonanProduk::TITIK_UJI as $t)<span class="cek">&#9744;</span>{{ $t }}{{ $loop->last ? '' : ' ' }}@endforeach</td>
          <td></td><td></td><td style="text-align:right">&deg;C</td><td></td>
        </tr>
      @endfor
    </tbody>
  </table>

  <table style="width:100%;margin-top:5px;border-collapse:collapse">
    <tr>
      <td class="leg" style="width:5mm"><b>1)</b></td>
      <td class="leg" style="width:70mm">
        <b>Parameter Uji</b>/ <i>Test Parameters</i><br>
        <b>KIMIA</b>/<i>CHEMICAL TEST</i><br>
        F = Identifikasi Formalin metode <i>Colour Card</i>*<br>
        H = Histamin metode UPLC*<br>
        CAP = Kloramfenikol metode ELISA*<br>
        AOZ metode ELISA*<br>
        AMOZ metode ELISA*<br>
        AHD metode ELISA*<br>
        SEM metode ELISA*<br>
        KA = Kadar Air<br>
        KG = Kadar Garam<br>
        Pb = Timbal metode Atomic Absorption Spectrophotometry*<br>
        Cd = Kadmium metode Atomic Absorption Spectrophotometry*<br>
        Hg = Merkuri metode Atomic Absorption Spectrophotometry*
      </td>
      <td class="leg" style="width:70mm">
        <br>
        <b>BAKTERI</b>/<i>BACTERIOLOGICAL TEST</i><br>
        A = ALT metode SNI 2332.3-2015*<br>
        E1 = <i>Escherichia coli</i> metode ISO 16649-3-2015*<br>
        E2 = <i>Escherichia coli</i> metode SNI 2332.1-2015*<br>
        C = Coliform metode SNI 2332.1-2015*<br>
        S = <i>Salmonella</i> spp. metode SNI ISO 6579-1:2017*<br>
        VP = <i>Vibrio parahaemolyticus</i> metode SNI 01-2332.5-2006*<br>
        VC = <i>Vibrio cholerae</i> metode SNI 01-2332.4-2006*<br>
        SA = <i>Staphylococcus aureus</i> metode SNI 2332.9-2015*<br>
        ENTM = Enterococci metode Membran Filter SNI ISO 7899-2-2010*<br>
        CM = Coliform metode Membran Filter SNI ISO 9308-1:2014*<br>
        ECM = <i>Escherichia coli</i> metode Membran Filter SNI ISO 9308-1:2014*<br>
        LM = <i>Listeria monocytogenes</i>
      </td>
      <td class="leg">
        <br>
        <b>ORGANOLEPTIK</b>/<i>ORGANOLEPTIC TEST</i><br>
        O = Sensory test metode SNI 2346:2015*<br>
        <b>RADIONUKLIDA</b>/<i>RADIONUCLIDE</i><br>
        Cs-137 = Cesium-137 metode IKM/OK/LP/SUB II/1<br>
        <span style="font-size:5.4pt">(Spektro Gamma HPGe)*</span><br><br>
        <b>2) Kondisi Contoh Uji</b>/<i>Samples Condition</i><br>
        <b>Bentuk</b> &nbsp;&nbsp;: <b>(1)</b> Beku, <b>(2)</b> Segar,<br>
        <b>(3)</b> Kering, <b>(4)</b> Cair, <b>(5)</b> dll<br>
        <b>Kemasan</b> : <b>(1)</b> Plastik, <b>(2)</b> Karton (MC),<br>
        <b>(3)</b> Kaleng, <b>(4)</b> Botol, <b>(5)</b> dll
      </td>
    </tr>
  </table>
  <p class="leg" style="margin:4px 0 4px 10mm"><b>* Ruang lingkup akreditasi</b>/<i>Accredited Scope</i></p>

  <table style="width:100%;border-collapse:separate;border-spacing:6px 0">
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
