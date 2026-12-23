@php
  // PDF panduan pengguna jasa: isi dari App\Support\Panduan, gambar layar dari public/img/panduan/{id}.jpg.
  $P = \App\Support\Panduan::class;
  $bab = $P::bab();
  $n = count($bab);
  $gambar = function (string $id): ?string {
      $isi = @file_get_contents(public_path("img/panduan/{$id}.jpg"));

      return $isi ? 'data:image/jpeg;base64,'.base64_encode($isi) : null;
  };
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Panduan SILANTRO</title>
<style>
  @page { margin: 16mm 17mm 18mm; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #13232B; line-height: 1.45; }
  table { width: 100%; border-collapse: collapse; }
  td { vertical-align: top; padding: 0; }
  .kaki { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7pt; color: #6B7D87; text-align: center; }
  .kepala { background: #0E4D64; color: #fff; padding: 9pt 13pt; border-radius: 6pt; }
  .kepala .no { font-size: 7.5pt; color: #A9D0DC; }
  .kepala .judul { font-size: 14pt; font-weight: bold; line-height: 1.25; }
  .kepala .ket { font-size: 8.5pt; color: #D5E8EE; }
  .gambar { margin: 9pt 0 11pt; text-align: center; }
  .gambar img { width: 174mm; border: 0.7pt solid #CBD5DA; }
  .langkah td { padding-bottom: 6pt; }
  .langkah .angka { width: 9mm; }
  .bulat { width: 15pt; height: 15pt; line-height: 11.5pt; border-radius: 8pt; background: #D5E8EE; color: #0B3D50; text-align: center; font-weight: bold; font-size: 8pt; }
  .info { background: #EEF6F8; color: #0B3D50; padding: 7pt 10pt; border-radius: 5pt; margin-top: 5pt; }
  .sub { font-size: 10.5pt; font-weight: bold; margin: 12pt 0 5pt; color: #0E4D64; }
  .norma th { background: #0E4D64; color: #fff; text-align: left; padding: 4pt 7pt; font-size: 8pt; }
  .norma td { border-bottom: 0.5pt solid #E3E9EC; padding: 3.2pt 7pt; font-size: 8pt; }
  .redup { color: #6B7D87; }
  .tanya { margin-bottom: 7pt; page-break-inside: avoid; }
  .baru { page-break-before: always; }
</style>
</head>
<body>
  <div class="kaki">SILANTRO · {{ \App\Models\Setting::get('nama_instansi') }} · Panduan Edisi {{ $P::EDISI }}</div>

  <table style="margin-bottom:11pt">
    <tr>
      <td style="width:21mm"><img src="{{ \App\Support\Pdf::logo('kkp') }}" style="width:18mm" alt="Logo KKP"></td>
      <td style="vertical-align:middle">
        <div style="font-size:8pt;font-weight:bold;color:#1C6F8C">Panduan Pengguna Jasa</div>
        <div style="font-size:17pt;font-weight:bold;line-height:1.25">Cara menggunakan SILANTRO</div>
        <div class="redup" style="font-size:8pt">{{ \App\Models\Setting::get('nama_instansi') }}</div>
      </td>
    </tr>
  </table>

  @foreach ($bab as $i => [$id, $judul, $ikon, $pengantar, $langkah, $catatan, $khusus])
    <div class="kepala {{ $i > 0 ? 'baru' : '' }}">
      <div class="no">Bagian {{ $i + 1 }} dari {{ $n }}</div>
      <div class="judul">{{ $judul }}</div>
      <div class="ket">{{ $pengantar }}</div>
    </div>

    @if ($src = $gambar($id))<div class="gambar"><img src="{{ $src }}" alt="Tampilan {{ $judul }}"></div>@else<div style="height:9pt"></div>@endif

    @if ($langkah)
      <table class="langkah">
        @foreach ($langkah as $j => $l)
          <tr><td class="angka"><div class="bulat">{{ $j + 1 }}</div></td><td>{!! $l !!}</td></tr>
        @endforeach
      </table>
    @endif

    @foreach ($catatan as [$jenis, $teks])<div class="info"><b>{{ $jenis === 'penting' ? 'Penting' : 'Info' }}:</b> {!! $teks !!}</div>@endforeach

    @if ($khusus === 'norma')
      <div class="sub baru">Lama pengujian maksimal per parameter</div>
      <p style="margin:0 0 6pt" class="redup">Dihitung sejak tanggal pengujian, bukan tanggal penerimaan sampel.</p>
      <table class="norma">
        <thead><tr><th>Parameter</th><th>Metode</th><th style="text-align:right">Lama uji</th></tr></thead>
        <tbody>
          @foreach ($lamaUji as $x)
            <tr><td>{{ ilmiah($x->nama) }}</td><td class="redup">{{ $x->metode }}</td><td style="text-align:right;white-space:nowrap">{{ $x->lama_uji_hari ?? $x->lab?->norma_hari }} hari kerja</td></tr>
          @endforeach
          <tr><td colspan="2" class="redup">Biaya administrasi per permohonan</td><td style="text-align:right" class="redup">{{ rupiah($biayaAdmin) }}</td></tr>
        </tbody>
      </table>
    @elseif ($khusus === 'faq')
      @foreach ($P::faq() as [$tanya, $jawab])<div class="tanya"><b>{{ $tanya }}</b><br>{{ $jawab }}</div>@endforeach
      <div class="sub">Istilah</div>
      @foreach ($P::istilah() as [$t, $arti])<div class="tanya"><b>{{ $t }}</b><br>{{ $arti }}</div>@endforeach
    @endif
  @endforeach
</body>
</html>
