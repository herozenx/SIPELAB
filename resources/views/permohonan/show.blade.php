@extends('layouts.app')
@section('title', $p->kodeTampil())
@section('poll-id', $p->id)
@section('content')
@php
  $S = \App\Enums\Status::class;
  $R = \App\Enums\Role::class;
  $J = \App\Enums\JenisBayar::class;
  $staff = $u->isStaff();
  $pengguna = $u->role === $R::PenggunaJasa;
  // Penyelia preparasi diperlakukan seperti petugas lab: tanpa identitas klien dan tagihan.
  $lab = $u->isLab() || $u->role === $R::Preparasi;
  $mandiri = $p->mandiri();
  $gratis = $p->gratis();
  $lhpTerbit = $p->lhpTerbit();
  $tolakBayar = $pengguna && $p->status === $S::MenungguPembayaran ? $p->riwayat->last(fn ($r) => str_starts_with((string) $r->keterangan, 'Bukti pembayaran ditolak')) : null;
  $bukti = $dokumen->where('jenis', \App\Models\Dokumen::BUKTI_BAYAR)->last();
  $billingDok = $dokumen->where('jenis', \App\Models\Dokumen::BILLING)->last();
  $dataBilling = \App\Support\BillingSimponi::dariDokumen($billingDok);
  $perBidang = $parameter->groupBy('bidang');
  $adaHasil = $parameter->contains(fn ($x) => $x->hasil !== null);
  $labTerlibat = \App\Models\Lab::query()->whereIn('id', $p->labTerlibat())->orderBy('urutan')->get();
  $bolehKembali = $p->status->tahapLhp() && Gate::allows('kembalikan', $p);
  $paraf = $p->persetujuan->where('jenis', \App\Models\Persetujuan::PARAF);
  $kembaliTerbuka = $pengembalian->whereNull('selesai_at');
  $catatanLhp = $p->persetujuan->where('jenis', \App\Models\Persetujuan::PERIKSA)->last()?->catatan;
  // Beberapa produk dalam satu permohonan: tiap parameter diberi label produknya (kode A/B/C + nama).
  $multiProduk = $p->produk->count() > 1;
  $labelProduk = fn ($x) => $multiProduk && $x->produk ? trim(($x->produk->kode ?: 'Produk '.$x->produk->urut).' · '.$x->produk->nama) : null;
@endphp

<a href="{{ $lab ? route('dashboard') : route('permohonan.index') }}" class="no-print inline-flex items-center gap-1 text-sm font-semibold no-underline"><x-ikon n="kembali" class="h-4 w-4" />{{ $lab ? 'Antrean lab' : 'Daftar permohonan' }}</a>

<div class="mt-3 flex flex-wrap items-start justify-between gap-3">
  <div>
    <h1 class="num">{{ $p->kodeTampil() }}</h1>
    <p class="mt-1 text-kabut-600">{{ $p->nama_sampel }}, {{ $p->jumlah_sampel }} sampel @if($p->kode_sampel && $p->kode_sampel !== $p->kode && ! $lab)<span class="text-kabut-400">·</span> <span class="num text-sm">No. permohonan {{ $p->kode }}</span>@endif</p>
  </div>
  <x-status :p="$p" class="mt-1 px-3 py-1.5 text-sm" />
</div>

@if ($pengguna)
  {{-- Tahapan ringkas untuk pengguna jasa --}}
  @php
    $langkah = $mandiri
      ? [['Verifikasi', [$S::Diajukan, $S::Diterima]], ['Pembayaran', [$S::MenungguBilling, $S::MenungguPembayaran, $S::MenungguKonfirmasiBayar]], ['Pengujian', [$S::SiapUji, $S::DiLab]], ['Penyusunan LHP', [$S::MenungguParaf, $S::MenungguPemeriksaan, $S::MenungguParafAdmin, $S::MenungguPengesahan]], ['LHP selesai', [$S::Selesai]]]
      : [['Verifikasi', [$S::Diajukan, $S::Diterima]], ['Pengujian', [$S::SiapUji, $S::DiLab]], ['Penyusunan LHP', [$S::MenungguParaf, $S::MenungguPemeriksaan, $S::MenungguParafAdmin, $S::MenungguPengesahan]], [$gratis ? 'Tanpa biaya' : 'Pembayaran', [$S::MenungguBilling, $S::MenungguPembayaran, $S::MenungguKonfirmasiBayar]], ['LHP selesai', [$S::Selesai]]];
    $posisi = collect($langkah)->search(fn ($l) => in_array($p->status, $l[1], true));
    $posisi = $p->status === $S::Ditolak ? 0 : ($posisi === false ? 0 : $posisi);
  @endphp
  <ol class="panel mt-6 grid grid-cols-5 gap-px overflow-hidden bg-kabut-200 text-center text-xs" aria-label="Tahapan permohonan">
    @foreach ($langkah as $i => [$nama])
      @php $state = $p->status === $S::Ditolak ? ($i === 0 ? 'fail' : 'todo') : ($p->status === $S::Selesai || $i < $posisi ? 'done' : ($i === $posisi ? 'now' : 'todo')); @endphp
      <li class="bg-white px-2 py-3 {{ $state === 'now' ? 'bg-laut-50' : '' }}" @if($state === 'now') aria-current="step" @endif>
        <span class="mx-auto grid h-7 w-7 place-items-center rounded-full text-xs font-bold {{ match ($state) { 'done' => 'bg-lamun-600 text-white', 'now' => 'bg-laut-600 text-white', 'fail' => 'bg-karang-600 text-white', default => 'bg-kabut-100 text-kabut-500' } }}">@if($state === 'done')<x-ikon n="cek" class="h-4 w-4" />@elseif($state === 'fail')<x-ikon n="silang" class="h-4 w-4" />@else{{ $i + 1 }}@endif</span>
        <span class="mt-1.5 block font-semibold {{ $state === 'todo' ? 'text-kabut-500' : 'text-tinta' }}">{{ $nama }}</span>
      </li>
    @endforeach
  </ol>
@else
  <section class="panel mt-6 px-4 py-6 sm:px-6" aria-label="Jalur uji">
    <div class="overflow-x-auto pb-1"><div class="min-w-[560px]"><x-jalur :p="$p" :labs="$labs" /></div></div>
    @if ($p->target_selesai_at)
      @php
        $selesaiUji = in_array($p->status, [$S::DiLab, $S::SiapUji], true) ? null : ($tahap->max('selesai_at') ?? $p->updated_at);
        [$normaTeks, $normaNada] = \App\Support\HariKerja::status($p->target_selesai_at, $selesaiUji);
      @endphp
      <p class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-kabut-200 pt-4 text-sm">
        <x-ikon n="jam" class="h-4 w-4 text-kabut-500" />
        <span>Norma waktu sampel jadi <span class="font-semibold">{{ $p->tahap->max('norma_hari') }} hari kerja</span> (lama uji parameter terpanjang, sejak tanggal pengujian): target <span class="font-semibold">{{ tanggal($p->target_selesai_at, false) }}</span></span>
        <span class="badge-{{ $normaNada }}">{{ $normaTeks }}</span>
      </p>
    @endif
  </section>
@endif

<div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
  <div class="space-y-6">

    {{-- ===================== Tindakan sesuai peran & status ===================== --}}

    @if ($p->status === $S::Ditolak)
      <section class="panel border-l-4 border-karang-600">
        <div class="panel-body">
          <h2>Permohonan ditolak</h2>
          <p class="mt-2 text-sm">{{ $p->alasan_tolak }}</p>
          @if ($pengguna)<p class="mt-3 text-sm text-kabut-600">Perbaiki kekurangannya, lalu <a href="{{ route('permohonan.create') }}">ajukan permohonan baru</a>.</p>@endif
        </div>
      </section>
    @endif

    {{-- Cek data pengguna jasa (Admin Lab), sampai LHP disahkan --}}
    @can('cekData', $p)
      @include('partials.cek-data')
    @endcan

    {{-- 1a. Verifikasi berkas & data permohonan (Administrator) --}}
    @if ($p->status === $S::Diajukan)
      @can('verifikasi', $p)
        <section class="panel ring-2 ring-laut-500">
          <div class="panel-head"><h2>Verifikasi permohonan</h2></div>
          <form method="post" action="{{ route('permohonan.verifikasi', $p) }}" class="panel-body space-y-5" data-guard>
            @csrf
            <p class="text-sm text-kabut-600">Periksa berkas dan data permohonan (data sampel, berat, parameter uji, dokumen pendukung), lalu lakukan kaji ulang permintaan sesuai FPPCU.</p>
            <fieldset>
              <legend class="label">Kaji ulang permintaan <span class="font-normal italic text-kabut-500">/ Order review</span></legend>
              <div class="grid gap-2 sm:grid-cols-3">
                @foreach (['personel' => ['Kesiapan personel laboratorium', 'Ability of laboratory personnel'], 'bahan' => ['Kesiapan bahan uji', 'Ability of analysis material'], 'alat' => ['Kesiapan alat uji', 'Ability of analysis instrument']] as $k => [$l, $en])
                  <label class="choice"><input type="checkbox" name="kaji[{{ $k }}]" value="1" @checked(old("kaji.$k")) class="h-4 w-4 accent-laut-600"><span><span class="block text-sm font-semibold">{{ $l }}</span><span class="text-xs italic text-kabut-500">{{ $en }}</span></span></label>
                @endforeach
              </div>
              @error('kaji')<p class="error">{{ $message }}</p>@enderror
              @error('kaji.*')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            <fieldset>
              <legend class="label">Kesimpulan</legend>
              <div class="grid gap-2 sm:grid-cols-2">
                @foreach (['dapat' => ['Permintaan dapat dilayani', 'Order can be serviced', 'Lanjut ke registrasi sampel'], 'tidak' => ['Permintaan tidak dapat dilayani', "Order can't be serviced", 'Ditolak; pemohon menerima alasannya']] as $k => [$l, $en, $ket])
                  <label class="choice"><input type="radio" name="kesimpulan" value="{{ $k }}" @checked((old('kesimpulan', 'dapat') === 'tidak' ? 'tidak' : 'dapat') === $k) data-reveal="{{ $k }}"><span><span class="block font-semibold">{{ $l }}</span><span class="block text-xs italic text-kabut-500">{{ $en }}</span><span class="text-xs text-kabut-500">{{ $ket }}</span></span></label>
                @endforeach
              </div>
              @error('kesimpulan')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            <fieldset data-reveal-target="dapat">
              <legend class="label">Diuji di <span class="font-normal text-kabut-500">· boleh dicentang keduanya</span></legend>
              <input type="hidden" name="pilih_lab" value="1">
              <div class="grid gap-2 sm:grid-cols-2">
                @foreach (['internal' => ['Lab internal', 'Internal laboratory', 'Parameter diuji di lab Balai'], 'eksternal' => ['Lab eksternal', 'External laboratory', 'Ada parameter yang diuji di lab luar; isi alasannya']] as $k => [$l, $en, $ket])
                  <label class="choice"><input type="checkbox" name="lab_uji[]" value="{{ $k }}" @checked(in_array($k, (array) old('lab_uji', old('pilih_lab') ? [] : ['internal']), true)) data-reveal="{{ $k }}" class="h-4 w-4 accent-laut-600"><span><span class="block font-semibold">{{ $l }}</span><span class="block text-xs italic text-kabut-500">{{ $en }}</span><span class="text-xs text-kabut-500">{{ $ket }}</span></span></label>
                @endforeach
              </div>
              @error('lab_uji')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            <div data-reveal-target="eksternal" hidden>
              <label for="catatan_eksternal" class="label">Alasan diuji di lab eksternal</label>
              <textarea id="catatan_eksternal" name="catatan_eksternal" rows="2" maxlength="500" class="input" placeholder="Contoh: tidak ada pengujian kadar air, jadi harus diuji di lab eksternal">{{ old('catatan_eksternal') }}</textarea>
              @error('catatan_eksternal')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div data-reveal-target="tidak" hidden>
              <label for="alasan" class="label">Alasan penolakan</label>
              <textarea id="alasan" name="alasan" rows="3" maxlength="500" class="input" placeholder="Jelaskan agar pengguna jasa tahu apa yang harus diperbaiki">{{ old('alasan') }}</textarea>
              @error('alasan')<p class="error">{{ $message }}</p>@enderror
            </div>
            <button class="btn-primary" data-confirm-title="Simpan hasil verifikasi?" data-confirm="Keputusan verifikasi untuk {{ $p->kodeTampil() }} akan disimpan dan memperbarui status permohonan." data-confirm-ok="Simpan verifikasi">Simpan verifikasi</button>
          </form>
        </section>
      @endcan
      @if ($pengguna)
        <section class="panel"><div class="panel-body">
          <h2>Permohonan sedang diverifikasi</h2>
          <p class="mt-2 text-sm text-kabut-600">Administrator Balai sedang memeriksa berkas dan data permohonan Anda. Bila diterima, Anda diminta menyerahkan sampel ke loket.</p>
        </div></section>
      @endif
    @endif

    {{-- 1b. Penentuan jenis layanan & registrasi sampel (Operator / Admin Laboratorium) --}}
    @if ($p->status === $S::Diterima)
      @can('registrasi', $p)
        @php $wf = app(\App\Services\Workflow::class); $tgl = now()->format('dmy'); @endphp
        <section class="panel ring-2 ring-laut-500">
          <div class="panel-head"><h2>Registrasi sampel</h2></div>
          <form method="post" action="{{ route('permohonan.registrasi', $p) }}" class="panel-body space-y-5" data-guard>
            @csrf
            <p class="text-sm text-kabut-600">Cocokkan sampel yang diserahkan di loket dengan permohonan dan parameter yang diminta, pastikan tujuan permohonan benar, lalu catat ke buku sampel.</p>
            @php
              // Kode yang akan dipakai: kode saat diajukan bila jenis & tanggal sama; ganti jenis di hari yang sama hanya mengganti awalan.
              $kodeNanti = function ($jb) use ($p, $wf, $tgl) {
                  $awalan = $jb->kodeSurat()."/{$tgl}.";
                  if (str_starts_with((string) $p->kode_sampel, $awalan)) return $p->kode_sampel;
                  if (preg_match('#^SP\.[A-Z]+/'.$tgl.'\.(\d+)$#', (string) $p->kode_sampel, $m)) return $awalan.$m[1];
                  return $wf->kodeSampelBaru($jb, $tgl);
              };
            @endphp
            @foreach (['Layanan pengguna jasa' => $J::pilihanPengguna(), 'Layanan petugas' => array_filter($J::pilihanPetugas(), fn ($x) => ! in_array($x, $J::pilihanPengguna(), true))] as $grup => $daftarJenis)
              <fieldset>
                <legend class="label">Tujuan permohonan <span class="font-normal text-kabut-500">· {{ $grup }}</span></legend>
                <div class="grid gap-2 sm:grid-cols-[repeat(auto-fill,minmax(12rem,1fr))]">
                  @foreach ($daftarJenis as $jb)
                    <label class="choice"><input type="radio" name="jenis_bayar" value="{{ $jb->value }}" @checked(old('jenis_bayar', $p->jenis_bayar?->value ?? 'MANDIRI') === $jb->value)><span><span class="block font-semibold">{{ $jb->label() }}</span><span class="num block text-xs text-laut-700">{{ $kodeNanti($jb) }}</span><span class="text-xs text-kabut-500">{{ $jb->keterangan() }}</span></span></label>
                  @endforeach
                </div>
              </fieldset>
            @endforeach
            @error('jenis_bayar')<p class="error">{{ $message }}</p>@enderror
            <p class="hint">Pilihan pengguna jasa sudah terpilih. Ganti bila tidak sesuai. Kode di bawah tiap pilihan adalah kode sampel yang akan dicatat.</p>
            <div class="grid gap-4 sm:grid-cols-4">
              <div><label for="bentuk" class="label">Bentuk</label><input id="bentuk" name="bentuk" value="{{ old('bentuk') }}" class="input" maxlength="20" list="pilihan-bentuk" autocomplete="off" placeholder="Pilih"><datalist id="pilihan-bentuk">@foreach (['Beku', 'Segar', 'Kering', 'Cair'] as $o)<option value="{{ $o }}"></option>@endforeach</datalist>@error('bentuk')<p class="error">{{ $message }}</p>@enderror</div>
              <div><label for="kemasan" class="label">Kemasan</label><input id="kemasan" name="kemasan" value="{{ old('kemasan') }}" class="input" maxlength="20" list="pilihan-kemasan" autocomplete="off" placeholder="Pilih"><datalist id="pilihan-kemasan">@foreach (['Plastik', 'Karton (MC)', 'Kaleng', 'Botol'] as $o)<option value="{{ $o }}"></option>@endforeach</datalist>@error('kemasan')<p class="error">{{ $message }}</p>@enderror</div>
              <div><label for="suhu" class="label">Suhu (°C)</label><input id="suhu" name="suhu" value="{{ old('suhu') }}" class="input num" maxlength="10" placeholder="-18"></div>
              <div><label for="berat" class="label">Berat/volume</label><input id="berat" name="berat" value="{{ old('berat') }}" class="input num" maxlength="20" placeholder="500 g"></div>
            </div>
            @include('partials.kotak-ttd', ['id' => 'ttd-penerima', 'label' => 'Tanda tangan Petugas Penerima Contoh Uji', 'hint' => 'Dicetak di FPPCU dan Bukti Terima Sampel.'])
            <div class="max-w-md">
              <label for="penerima_nama" class="label">Petugas Penerima Contoh Uji <span class="text-karang-600" aria-hidden="true">*</span></label>
              <input id="penerima_nama" name="penerima_nama" value="{{ old('penerima_nama') }}" class="input" maxlength="150" list="pilihan-penerima" autocomplete="off" required placeholder="Pilih atau ketik nama petugas">
              <datalist id="pilihan-penerima">@foreach (\App\Models\Permohonan::PETUGAS_PENERIMA as $nm)<option value="{{ $nm }}"></option>@endforeach</datalist>
              <p class="hint">Dicetak di FPPCU dan Bukti Terima Sampel.</p>
              @error('penerima_nama')<p class="error">{{ $message }}</p>@enderror
            </div>
            <button class="btn-primary" data-confirm-title="Registrasi sampel?" data-confirm="Sampel {{ $p->kodeTampil() }} akan dicatat ke buku sampel dan mendapatkan kode sampel resmi." data-confirm-ok="Registrasi sampel">Registrasi sampel</button>
          </form>
        </section>
      @endcan
      @if ($pengguna)
        <section class="panel ring-2 ring-laut-500"><div class="panel-body">
          <h2>Permohonan diterima: serahkan sampel ke loket</h2>
          <p class="mt-2 text-sm text-kabut-600">Bawa {{ $p->jumlah_sampel }} sampel {{ $p->nama_sampel }} ke loket penerimaan Balai dan sebutkan kode <span class="kode">{{ $p->kodeTampil() }}</span>. Petugas meregistrasi sampel ke buku sampel; bukti terima sampel bisa diunduh di halaman ini.</p>
        </div></section>
      @endif
    @endif

    {{-- 2. Billing SIMPONI (Operator Bendahara): cukup unggah PDF dari SIMPONI, datanya dibaca otomatis (Zoom 3 Des) --}}
    @if ($p->status === $S::MenungguBilling)
      @can('billing', $p)
        <section class="panel ring-2 ring-laut-500">
          <div class="panel-head"><h2>{{ $lhpTerbit ? 'Unggah Billing Pelunasan' : 'Unggah Billing SIMPONI' }}</h2></div>
          <form method="post" action="{{ route('permohonan.billing', $p) }}" enctype="multipart/form-data" class="panel-body space-y-5" data-guard>
            @csrf
            <p class="text-sm text-kabut-600">{{ $lhpTerbit ? 'LHP sudah disahkan. Layanan '.$p->jenis_bayar->label().' dibayar di belakang.' : 'Layanan ini dibayar sebelum sampel diuji.' }} Terbitkan billing di SIMPONI, lalu unggah PDF-nya di sini. Kode billing, nama perusahaan, dan total setoran dibaca otomatis dari PDF.</p>
            <div>
              <x-file-upload
                id="berkas_billing"
                name="berkas_billing"
                label="Berkas Billing SIMPONI"
                :required="true"
                :max-files="1"
                accept=".pdf,application/pdf"
                allowed-ext="pdf"
                cta="Pilih PDF billing"
                hint="PDF resmi dari SIMPONI (maks. 1 berkas, 5 MB)" />
              @error('berkas_billing')<p class="error">{{ $message }}</p>@enderror
            </div>
            <button class="btn-primary" data-confirm-title="Unggah billing SIMPONI?" data-confirm="Berkas PDF billing untuk {{ $p->kodeTampil() }} akan disimpan dan tagihan dikirim ke pengguna jasa." data-confirm-ok="Unggah billing"><x-ikon n="unggah" class="h-4 w-4" />Unggah billing</button>
          </form>
        </section>
      @endcan
      @if ($pengguna)
        <section class="panel"><div class="panel-body flex items-start gap-4">
          <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-surya-50 text-surya-700"><x-ikon n="jam" class="h-5 w-5" /></span>
          <div><h2>{{ $lhpTerbit ? 'LHP selesai, menunggu kode billing' : 'Menunggu kode billing' }}</h2><p class="mt-1 text-sm text-kabut-600">{{ $lhpTerbit ? 'Pengujian dan LHP sudah selesai. ' : 'Sampel sudah diverifikasi dengan kode '.$p->kode_sampel.'. ' }}Operator Bendahara sedang menerbitkan billing SIMPONI resmi. Halaman ini diperbarui otomatis.</p></div>
        </div></section>
      @endif
    @endif

    {{-- 3. Pembayaran (pengguna jasa): data billing dari PDF SIMPONI, unggah bukti setor --}}
    @if ($pengguna && $p->status === $S::MenungguPembayaran)
      <section class="panel ring-2 ring-laut-500">
        <div class="panel-head"><h2>{{ $lhpTerbit ? 'LHP selesai: lakukan pembayaran' : 'Bayar lewat SIMPONI' }}</h2></div>
        <div class="panel-body space-y-5">
          @if ($tolakBayar)
            <div class="alert-error"><x-ikon n="silang" class="mt-0.5 h-4 w-4 shrink-0" /><div>{{ $tolakBayar->keterangan }}. Unggah ulang bukti yang benar.</div></div>
          @endif
          <dl class="grid gap-4 rounded-lg bg-laut-50 p-4 sm:grid-cols-2">
            <div><dt class="text-xs font-semibold text-laut-600">Kode billing</dt><dd class="num mt-0.5 text-lg font-extrabold tracking-wide" data-copy>{{ $p->kode_billing }}</dd></div>
            <div><dt class="text-xs font-semibold text-laut-600">Jumlah setor</dt><dd class="num mt-0.5 text-lg font-extrabold">{{ rupiah($p->tagihan) }}</dd></div>
            @if ($dataBilling && $dataBilling['nama'] !== '')<div class="sm:col-span-2"><dt class="text-xs font-semibold text-laut-600">Nama perusahaan</dt><dd class="mt-0.5 font-bold">{{ $dataBilling['nama'] }}</dd></div>@endif
          </dl>
          @if ($billingDok)<a href="{{ route('permohonan.dokumen', [$p, $billingDok]) }}?lihat=1" target="_blank" rel="noopener" class="btn-primary btn-sm"><x-ikon n="berkas" class="h-4 w-4" />Berkas dari SIMPONI</a>@endif
          <p class="text-sm text-kabut-600">Setor melalui teller bank, ATM, internet/mobile banking, atau kantor pos yang melayani SIMPONI. Setelah berhasil, unggah bukti setornya.</p>
          <form method="post" action="{{ route('permohonan.bayar', $p) }}" enctype="multipart/form-data" class="space-y-4" data-guard>
            @csrf
            <div>
              <x-file-upload
                id="bukti"
                name="bukti"
                label="Bukti Setor Pembayaran"
                :required="true"
                :max-files="1"
                accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                allowed-ext="pdf,jpg,jpeg,png"
                cta="Pilih bukti setor"
                hint="PDF, JPG, atau PNG struk atau bukti transfer (maks. 1 berkas, 5 MB)" />
              @error('bukti')<p class="error">{{ $message }}</p>@enderror
            </div>
            <button class="btn-primary" data-confirm-title="Kirim bukti pembayaran?" data-confirm="Bukti setor yang dipilih akan dikirim ke Operator Bendahara untuk diperiksa." data-confirm-ok="Kirim bukti"><x-ikon n="unggah" class="h-4 w-4" />Kirim bukti pembayaran</button>
          </form>
        </div>
      </section>
    @elseif (! $pengguna && $p->status === $S::MenungguPembayaran && Gate::denies('billing', $p))
      <section class="panel"><div class="panel-body">
        <h2>Menunggu pembayaran pengguna jasa</h2>
        <p class="mt-2 text-sm text-kabut-600">Billing <span class="num font-semibold">{{ $p->kode_billing }}</span> sebesar <span class="num font-semibold">{{ rupiah($p->tagihan) }}</span> sudah diterbitkan.</p>
      </div></section>
    @endif

    @if ($pengguna && $p->status === $S::MenungguKonfirmasiBayar)
      <section class="panel"><div class="panel-body">
        <h2>Pembayaran sedang dicek</h2>
        <p class="mt-2 text-sm text-kabut-600">Operator Bendahara mencocokkan bukti setor dengan dana masuk di SIMPONI. {{ $lhpTerbit ? 'Setelah terkonfirmasi, LHP dapat diambil di kantor Balai.' : 'Setelah terkonfirmasi, sampel mulai diproses di laboratorium.' }}</p>
      </div></section>
    @endif

    {{-- 4. Cek pembayaran (Operator Bendahara): Lunas atau Bukti tidak valid. Lunas juga bisa tanpa bukti setor (Zoom 3 Des). --}}
    @if (in_array($p->status, [$S::MenungguPembayaran, $S::MenungguKonfirmasiBayar], true))
      @can('billing', $p)
        @php $adaBukti = $p->status === $S::MenungguKonfirmasiBayar && $bukti; @endphp
        <section class="panel ring-2 ring-laut-500">
          <div class="panel-head"><h2>Cek pembayaran SIMPONI</h2></div>
          <div class="panel-body space-y-5">
            <dl class="grid gap-4 sm:grid-cols-3">
              <div><dt class="text-xs text-kabut-500">Kode billing</dt><dd class="num mt-0.5 font-bold">{{ $p->kode_billing }}</dd></div>
              <div><dt class="text-xs text-kabut-500">Nama perusahaan</dt><dd class="mt-0.5 font-bold">{{ ($dataBilling['nama'] ?? '') ?: '–' }}</dd></div>
              <div><dt class="text-xs text-kabut-500">Jumlah tagihan</dt><dd class="num mt-0.5 font-bold">{{ rupiah($p->tagihan) }}</dd></div>
            </dl>
            @if ($billingDok)<a href="{{ route('permohonan.dokumen', [$p, $billingDok]) }}?lihat=1" target="_blank" rel="noopener" class="btn-ghost btn-sm"><x-ikon n="berkas" class="h-4 w-4" />Berkas dari SIMPONI</a>@endif
            @if ($adaBukti)
              <div>
                <p class="label">Bukti setor dari pengguna jasa</p>
                @if (str_starts_with($bukti->mime, 'image/'))
                  <img src="{{ route('permohonan.dokumen', [$p, $bukti]) }}?lihat=1" alt="Bukti setor" class="max-h-[28rem] rounded-lg border border-kabut-200">
                @else
                  <a href="{{ route('permohonan.dokumen', [$p, $bukti]) }}?lihat=1" target="_blank" rel="noopener" class="btn-ghost btn-sm"><x-ikon n="berkas" class="h-4 w-4" />Lihat bukti setor ({{ ukuran_berkas($bukti->size) }})</a>
                @endif
              </div>
            @else
              <p class="text-sm text-kabut-600">Pengguna jasa belum mengirim bukti setor. Pilih Lunas bila dana sudah masuk di SIMPONI.</p>
            @endif
            <form method="post" action="{{ route('permohonan.konfirmasi', $p) }}" class="space-y-4" data-guard>
              @csrf
              <fieldset class="grid gap-2 sm:grid-cols-2">
                <legend class="sr-only">Keputusan</legend>
                <label class="choice"><input type="radio" name="keputusan" value="terima" @checked(old('keputusan', 'terima') === 'terima') data-reveal="terima"><span><span class="block font-semibold">Lunas</span><span class="text-xs text-kabut-500">Dana sudah masuk. {{ $lhpTerbit ? 'LHP selesai, siap diserahkan' : 'Sampel siap dibuatkan surat tugas' }}</span></span></label>
                @if ($adaBukti)
                  <label class="choice"><input type="radio" name="keputusan" value="tolak" @checked(old('keputusan') === 'tolak') data-reveal="tolak"><span><span class="block font-semibold">Bukti tidak valid</span><span class="text-xs text-kabut-500">Minta pengguna mengunggah ulang</span></span></label>
                @endif
              </fieldset>
              @if ($adaBukti)
                <div data-reveal-target="tolak" hidden>
                  <label for="catatan" class="label">Alasan bukti ditolak</label>
                  <textarea id="catatan" name="catatan" rows="2" maxlength="500" class="input" placeholder="Contoh: bukti setor untuk kode billing lain">{{ old('catatan') }}</textarea>
                  @error('catatan')<p class="error">{{ $message }}</p>@enderror
                </div>
              @endif
              <button class="btn-primary" data-confirm-title="Simpan keputusan pembayaran?" data-confirm="Keputusan pemeriksaan pembayaran SIMPONI untuk {{ $p->kodeTampil() }} akan langsung diterapkan." data-confirm-ok="Simpan keputusan">Simpan keputusan</button>
            </form>
          </div>
        </section>
      @endcan
    @endif

    {{-- 5. Surat tugas (Operator) --}}
    @if ($p->status === $S::SiapUji)
      @can('suratTugas', $p)
        <section class="panel ring-2 ring-laut-500">
          <div class="panel-head"><h2>Terbitkan surat tugas pengujian</h2></div>
          <form method="post" action="{{ route('permohonan.surat', $p) }}" class="panel-body space-y-4" data-guard>
            @csrf
            <p class="text-sm text-kabut-600">Surat tugas dibuat otomatis mengikuti template Laboratorium Penguji: No. FPPC dari kode sampel <span class="num font-semibold">{{ $p->kode_sampel }}</span>, bidang dicentang sesuai parameter yang diminta pengguna jasa, dan ditujukan kepada penyelia setiap bidang. Setelah diterbitkan, sampel masuk antrean semua lab terkait sekaligus.</p>
            <ul class="divide-y divide-kabut-100 rounded-lg border border-kabut-200">
              @foreach ($penyeliaPerLab as $l)
                <li class="grid gap-3 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,15rem)] sm:items-center">
                  <span><span class="font-semibold">Lab {{ $l->nama }}</span><span class="block text-xs text-kabut-500">{!! $p->parameter->where('lab_id', $l->id)->map(fn ($x) => ilmiah($x->nama).' ×'.$x->jumlah)->join(', ') !!}</span></span>
                  @if ($l->penyelia->isEmpty())
                    <span class="text-xs text-karang-600">Belum ada penyelia di lab ini. Tambahkan di menu Tim lab.</span>
                  @else
                    <label class="sr-only" for="penyelia-{{ $l->id }}">Penyelia Lab {{ $l->nama }}</label>
                    <select id="penyelia-{{ $l->id }}" name="penyelia[{{ $l->id }}]" class="input">
                      @foreach ($l->penyelia as $py)<option value="{{ $py->id }}">{{ $py->nama }}</option>@endforeach
                    </select>
                  @endif
                </li>
              @endforeach
            </ul>
            @if ($pilihanPenanda)
              <div>
                <label for="penanda" class="label">Penanda tangan</label>
                <select id="penanda" name="penanda" class="input max-w-md" required>
                  @foreach ($pilihanPenanda as $kode => $pt)<option value="{{ $kode }}" @selected(old('penanda') === $kode)>{{ $pt['nama'] }}</option>@endforeach
                </select>
                @error('penanda')<p class="error">{{ $message }}</p>@enderror
              </div>
            @endif
            <div><label for="catatan_st" class="label">Catatan <span class="font-normal text-kabut-500">(opsional, dicetak di surat tugas)</span></label><textarea id="catatan_st" name="catatan" rows="2" maxlength="1000" class="input">{{ old('catatan') }}</textarea></div>
            <button class="btn-primary" data-confirm-title="Terbitkan surat tugas?" data-confirm="Surat tugas pengujian untuk {{ $p->kodeTampil() }} akan diterbitkan dan sampel diteruskan ke tahap preparasi." data-confirm-ok="Terbitkan"><x-ikon n="surat" class="h-4 w-4" />Terbitkan surat tugas</button>
          </form>
        </section>
      @endcan
    @endif

    {{-- Pengguna jasa: sedang diproses --}}
    @if ($pengguna && (in_array($p->status, [$S::SiapUji, $S::Preparasi, $S::DiLab], true) || $p->status->tahapLhp()))
      <section class="panel"><div class="panel-body flex items-start gap-4">
        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-laut-50 text-laut-600"><x-ikon n="jam" class="h-5 w-5" /></span>
        <div>
          <h2>{{ $p->status->tahapLhp() ? 'Penyusunan LHP' : 'Sampel sedang diproses/pengujian' }}</h2>
          <p class="mt-1 text-sm text-kabut-600">{{ $p->status->tahapLhp() ? 'Pengujian selesai. LHP sedang diperiksa dan disahkan oleh pejabat berwenang.' : 'Sampel Anda (kode '.$p->kode_sampel.') sedang diuji di laboratorium Balai.' }} Halaman ini diperbarui otomatis.</p>
          @if ($p->target_selesai_at)
            <p class="mt-3 text-sm">Perkiraan selesai: <span class="font-semibold">{{ tanggal($p->target_selesai_at, false) }}</span> <span class="text-kabut-500">({{ $p->tahap->max('norma_hari') }} hari kerja sejak pengujian dimulai)</span></p>
          @endif
        </div>
      </div></section>
    @endif

    {{-- 5b. Preparasi (Penyelia Preparasi, Zoom 3 Des) --}}
    @if ($p->status === $S::Preparasi && ! $pengguna)
      <section class="panel {{ Gate::allows('preparasi', $p) ? 'ring-2 ring-laut-500' : '' }}">
        <div class="panel-head"><h2>Preparasi sampel</h2></div>
        <div class="panel-body space-y-3">
          <p class="text-sm text-kabut-600">Surat tugas sudah terbit. Sampel disiapkan petugas preparasi, lalu diteruskan ke penyelia bidang {{ $p->suratTugas->map(fn ($s) => $s->lab->nama)->join(', ', ' dan ') }}.</p>
          @can('preparasi', $p)
            <div class="flex flex-wrap gap-2">
              <a href="{{ route('agenda-preparasi.pdf', ['bulan' => ($p->diterima_at ?? now())->format('Y-m')]) }}" target="_blank" rel="noopener" class="btn-ghost"><x-ikon n="berkas" class="h-4 w-4" />Agenda preparasi</a>
              <form method="post" action="{{ route('permohonan.preparasi', $p) }}" class="flex w-full flex-wrap items-end gap-2">
                @csrf
                {{-- Zoom 10 Des: Target Organ dicentang Penyelia Preparasi; kotak ketiga kosong untuk diisi sendiri. --}}
                <div class="w-full space-y-3">
                  @foreach ($p->produk as $pr)
                    <fieldset>
                      <legend class="label">Target Organ{{ $p->produk->count() > 1 ? ' · '.$pr->nama : '' }}</legend>
                      <div class="flex flex-wrap items-center gap-2">
                        @foreach (['otot' => 'Jaringan Otot', 'utuh' => 'Utuh'] as $k => $lbl)
                          <label class="inline-flex min-h-[40px] cursor-pointer items-center gap-2 rounded-lg border border-kabut-300 bg-white px-3 text-sm font-semibold text-tinta has-[:checked]:border-laut-600 has-[:checked]:bg-laut-50">
                            <input type="checkbox" name="organ[{{ $pr->id }}][{{ $k }}]" value="1" @checked(old("organ.{$pr->id}.{$k}", $pr->{'organ_'.$k}))> {{ $lbl }}
                          </label>
                        @endforeach
                        <span class="inline-flex min-h-[40px] items-center gap-2 rounded-lg border border-kabut-300 bg-white pl-3 pr-1">
                          <span aria-hidden="true" class="block h-4 w-4 rounded-sm border border-kabut-500"></span>
                          <input name="organ[{{ $pr->id }}][lain]" value="{{ old("organ.{$pr->id}.lain", $pr->organ_lain) }}" maxlength="60" aria-label="Target organ lain" class="w-40 border-0 bg-transparent px-1 py-1.5 text-sm focus:outline-none focus:ring-0">
                        </span>
                      </div>
                      @error("organ.{$pr->id}.lain")<p class="error">{{ $message }}</p>@enderror
                    </fieldset>
                  @endforeach
                </div>
                <div class="min-w-[16rem] flex-1 sm:max-w-sm">
                  <label for="petugas_preparasi" class="label">Petugas Preparasi <span class="text-karang-600" aria-hidden="true">*</span></label>
                  <input id="petugas_preparasi" name="petugas_preparasi" value="{{ old('petugas_preparasi') }}" class="input" maxlength="150" list="pilihan-personel-prep" autocomplete="off" required placeholder="Pilih atau ketik nama petugas">
                  <datalist id="pilihan-personel-prep">@foreach (\App\Models\Permohonan::pilihanPersonel() as $nm)<option value="{{ $nm }}"></option>@endforeach</datalist>
                  @error('petugas_preparasi')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="w-full">@include('partials.kotak-ttd', ['id' => 'ttd-preparasi', 'label' => 'Tanda tangan Petugas Preparasi', 'hint' => 'Dicetak di Lembar Disposisi.'])</div>
                <button class="btn-primary" data-confirm-title="Selesaikan preparasi sampel?" data-confirm="Preparasi {{ $p->kodeTampil() }} akan ditandai selesai dan sampel diteruskan ke penyelia tiap laboratorium." data-confirm-ok="Teruskan ke penyelia"><x-ikon n="cek" class="h-4 w-4" />Selesai preparasi, teruskan ke penyelia</button>
              </form>
            </div>
          @else
            <p class="text-sm">Menunggu penyelia preparasi.</p>
          @endcan
        </div>
      </section>
    @endif

    {{-- 6. Input hasil per parameter (Analis/Penyelia lab) --}}
    @if ($tahapSaya)
      @php $balik = $kembaliTerbuka->last(); @endphp
      <section class="panel ring-2 ring-laut-500">
        <div class="panel-head"><h2>Input hasil Lab {{ $u->lab->nama }}</h2><span class="flex items-center gap-3"><span class="text-xs text-kabut-500">Batas {{ tanggal($tahapSaya->batas_at, false) }}</span>@if($p->suratTugas->isNotEmpty())<a href="{{ route('permohonan.surat-tugas', $p) }}" target="_blank" rel="noopener" class="btn-ghost btn-sm"><x-ikon n="berkas" class="h-4 w-4" />Surat tugas</a>@endif</span></div>
        @if ($balik)
          <div class="alert-warning m-5 mb-0"><x-ikon n="putar" class="mt-0.5 h-4 w-4 shrink-0" /><div><span class="font-semibold">{{ $balik->label() }}</span>@if($balik->jenis === \App\Models\Pengembalian::UJI_ULANG) (kode lab <span class="num font-semibold">{{ \App\Models\Pengembalian::kodeUjiUlang($p->kodeTampil(), $p->pengembalian, $balik->lab_id, $balik) }}</span>)@endif diminta {{ $balik->pengirim->nama }}: {{ $balik->catatan }}</div></div>
        @endif
        {{-- Penyelia tidak perlu "Tangani sampel"; langsung disposisi analis. --}}
        @if ($u->role !== $R::Penyelia)
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-kabut-200 bg-kabut-50 px-5 py-3 {{ $balik ? 'mt-5' : '' }}">
          @if ($sudahMenangani)
            <p class="flex items-center gap-2 text-sm font-semibold text-lamun-700"><x-ikon n="cek" class="h-4 w-4" />Anda tercatat menangani sampel ini.</p>
          @else
            <p class="text-sm text-kabut-600">Klik <span class="font-semibold">Tangani</span> agar nama Anda tercatat sebagai analis sampel ini.</p>
            <form method="post" action="{{ route('permohonan.tangani', $p) }}" data-guard>@csrf<button class="btn-ghost btn-sm"><x-ikon n="tangan" class="h-4 w-4" />Tangani sampel</button></form>
          @endif
        </div>
        @endif
        @if ($u->role === $R::Penyelia)
          {{-- Disposisi: penyelia menugaskan analis untuk tiap parameter (Lembar Disposisi FL/OK/SUB II/8.5.2.a). --}}
          <form enctype="multipart/form-data" method="post" action="{{ route('permohonan.disposisi', $p) }}" class="border-b border-kabut-200 px-5 py-4 {{ $balik ? 'mt-5' : '' }}" data-guard>
            @csrf
            <div class="flex flex-wrap items-center justify-between gap-2">
              @php $organo = $parameter->contains->organoleptik(); @endphp
              <h3 class="text-sm font-bold">{{ $organo ? 'Pilih panelis' : 'Disposisi analis' }}</h3>
              <a href="{{ route('disposisi.pdf', ['tanggal' => ($p->masuk_lab_at ?? now())->format('Y-m-d')]) }}" target="_blank" rel="noopener" class="btn-ghost btn-sm"><x-ikon n="berkas" class="h-4 w-4" />Lembar disposisi</a>
            </div>
            @if ($organo)
              <p class="hint !mt-1">Pilih {{ \App\Support\Organoleptik::JUMLAH_PANELIS }} dari {{ $panelisStandar->count() }} Panelis Standar Organoleptik. Nilai tiap panelis diisi di bawah.</p>
              @foreach ($parameter as $x)
                @php $terpilih = array_map('intval', (array) old("panelis.{$x->id}", array_column($x->panelis ?? [], 'id'))); @endphp
                <fieldset class="mt-3 rounded-lg border border-kabut-200 p-3" data-panelis="{{ \App\Support\Organoleptik::JUMLAH_PANELIS }}">
                  <legend class="px-1 text-sm">@if($labelProduk($x))<span class="block text-xs font-semibold text-laut-700">{{ $labelProduk($x) }}</span>@endif<span class="font-semibold">{{ $x->kode ? $x->kode.' · ' : '' }}{{ ilmiah($x->nama) }}</span> <span class="num text-kabut-500" data-panelis-jumlah></span></legend>
                  <div class="grid gap-1.5 sm:grid-cols-2">
                    @foreach ($panelisStandar as $a)
                      <label class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-kabut-50 has-[:checked]:bg-laut-50 has-[:checked]:font-semibold"><input type="checkbox" name="panelis[{{ $x->id }}][]" value="{{ $a->id }}" @checked(in_array($a->id, $terpilih, true)) class="h-4 w-4 accent-laut-600"> {{ $a->nama }}</label>
                    @endforeach
                  </div>
                </fieldset>
              @endforeach
              @if ($panelisStandar->count() < \App\Support\Organoleptik::JUMLAH_PANELIS)<p class="mt-2 text-sm text-karang-600">Akun Panelis Standar belum cukup. Tandai panelis di menu Tim lab.</p>@endif
              @error('analis')<p class="error">{{ $message }}</p>@enderror
              @include('partials.ttd-penyelia')
              <button class="btn-ghost btn-sm mt-3"><x-ikon n="cek" class="h-4 w-4" />Simpan panelis</button>
            @else
            <p class="hint !mt-1">Tugaskan analis untuk tiap parameter. Analis yang ditugaskan mengisi hasilnya; isiannya menjadi paraf analis di agenda pengujian.</p>
            @if ($analisLab->isEmpty())
              <p class="mt-2 text-sm text-karang-600">Belum ada akun analis aktif di Lab {{ $u->lab->nama }}. Minta Admin Laboratorium menambahkannya di menu Tim lab.</p>
            @else
              <ul class="mt-3 divide-y divide-kabut-100 rounded-lg border border-kabut-200">
                @foreach ($parameter as $x)
                  <li class="flex flex-wrap items-center gap-3 px-3 py-2">
                    <label for="analis-{{ $x->id }}" class="min-w-[9rem] flex-1 text-sm">@if($labelProduk($x))<span class="block text-xs font-semibold text-laut-700">{{ $labelProduk($x) }}</span>@endif<span class="font-semibold">{{ $x->kode ? $x->kode.' · ' : '' }}{{ ilmiah($x->nama) }}</span> <span class="text-kabut-500">×{{ $x->jumlah }}</span></label>
                    <select id="analis-{{ $x->id }}" name="analis[{{ $x->id }}]" class="input w-56 max-w-full py-1.5">
                      <option value="">– Belum ditugaskan –</option>
                      @foreach ($analisLab as $a)<option value="{{ $a->id }}" @selected((int) old("analis.{$x->id}", $x->analis_id) === $a->id)>{{ $a->nama }}</option>@endforeach
                    </select>
                  </li>
                @endforeach
              </ul>
              @error('analis')<p class="error">{{ $message }}</p>@enderror
              @include('partials.ttd-penyelia')
              <button class="btn-ghost btn-sm mt-3"><x-ikon n="cek" class="h-4 w-4" />Simpan disposisi</button>
            @endif
            @endif
          </form>
        @endif
        <form method="post" action="{{ route('permohonan.hasil', $p) }}" enctype="multipart/form-data" class="panel-body space-y-5" data-guard>
          @csrf
          @foreach ($parameter as $x)
            @php $bukanTugasSaya = $u->role === $R::PetugasLab && $x->analis_id && $x->analis_id !== $u->id; @endphp
            <fieldset class="rounded-lg border border-kabut-200 p-4 {{ $bukanTugasSaya ? 'bg-kabut-50 opacity-75' : '' }}" @disabled($bukanTugasSaya)>
              <legend class="px-1 text-sm font-bold">@if($labelProduk($x))<span class="block text-xs font-semibold text-laut-700">{{ $labelProduk($x) }}</span>@endif{{ $x->kode ? $x->kode.' · ' : '' }}{{ ilmiah($x->nama) }} <span class="font-normal text-kabut-500">×{{ $x->jumlah }}</span></legend>
              @if ($x->analis_id)<p class="mb-1 text-xs font-semibold {{ $x->analis_id === $u->id ? 'text-lamun-700' : 'text-kabut-500' }}">Analis: {{ $x->analis?->nama }}{{ $x->analis_id === $u->id ? ' (Anda)' : '' }}</p>@endif
                <p class="text-xs text-kabut-500">Metode {{ $x->metode }} · Persyaratan: <span class="font-semibold text-tinta">{!! $x->persyaratan ? \App\Support\Pangkat::html($x->persyaratan) : '–' !!}</span>@if($x->satuan) · Satuan {{ $x->satuan }}@endif{{ $x->lama_uji_hari ? ' · Lama uji '.$x->lama_uji_hari.' hari kerja' : '' }}</p>
              @php
                $agenda = \App\Support\AgendaMikro::untukMetode($x->metode);
                $hasilDiLembar = $agenda && (int) $x->jumlah <= 1 && ! $x->pilihanHasil();
              @endphp
              @if ($x->organoleptik())
                @if ($x->panelis)
                  @include('partials.nilai-organoleptik')
                @else
                  <p class="mt-3 text-sm text-surya-700">{{ $u->role === $R::Penyelia ? 'Pilih 6 panelis di atas lebih dulu, lalu isi nilainya di sini.' : 'Menunggu penyelia memilih 6 panelis.' }}</p>
                @endif
              @endif
              @if ($agenda)
                <div class="mt-3">
                  <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                    <span class="label !mb-0">Agenda Pemeriksaan</span>
                    <a href="{{ route('agenda-mikro.pdf', ['jenis' => $agenda['jenis'], 'bulan' => ($tahapSaya?->masuk_at ?? $p->masuk_lab_at ?? now())->format('Y-m')]) }}" target="_blank" rel="noopener" class="btn-ghost btn-sm"><x-ikon n="berkas" class="h-4 w-4" />Cetak agenda</a>
                  </div>
                  <div class="am-wrap">
                    @include('partials.agenda-mikro', [
                      'd' => $agenda, 'blok' => \App\Support\AgendaMikro::blok($x, $p), 'nama' => "lk[{$x->id}]",
                      'hasilLhp' => $hasilDiLembar ? ['id' => "hasil-{$x->id}", 'name' => "hasil[{$x->id}][hasil]", 'pangkat' => $x->pakaiPangkat()] : null,
                      'pilihanHasil' => $x->pilihanHasil(), 'hasilTeks' => $x->pilihanHasil() && (int) $x->jumlah <= 1,
                    ])
                  </div>
                  <p class="hint">Isi sel pengamatan seperti di formulir. @if($hasilDiLembar)Kolom Hasil adalah hasil yang dicetak di LHP.@elseif((int) $x->jumlah <= 1)Hasil dipilih di bawah tabel.@else Hasil per sampel diisi di tabel; hasil yang dicetak di LHP diisi di kolom Hasil di bawah.@endif</p>
                </div>
              @endif
              <div class="mt-3 grid gap-3 sm:grid-cols-[1fr_auto]">
                @if ($hasilDiLembar || $x->organoleptik())
                <div></div>
                @else
                <div>
                  <label for="hasil-{{ $x->id }}" class="label">Hasil{{ $agenda ? " di LHP" : "" }}</label>
                  @if ($x->pilihanHasil())
                    @include('partials.pilih-hasil', ['id' => "hasil-{$x->id}", 'name' => "hasil[{$x->id}][hasil]", 'nilai' => (string) old("hasil.{$x->id}.hasil", $x->hasil), 'pilihan' => $x->pilihanHasil()])
                  @else
                  <div class="flex gap-2">
                    <input id="hasil-{{ $x->id }}" name="hasil[{{ $x->id }}][hasil]" value="{{ old("hasil.{$x->id}.hasil", $x->hasil) }}" class="input" maxlength="150" placeholder="{{ $x->pakaiPangkat() ? 'mis. 2,5 x 10³ kol/g' : 'mis. Negatif/25 g, ND' }}">
                    @if ($x->pakaiPangkat())<button type="button" class="btn-ghost btn-sm shrink-0 num" data-pangkat="hasil-{{ $x->id }}" aria-pressed="false" title="Ketik pangkat: tekan x², ketik angka pangkatnya, lalu tekan x² lagi">x²</button>@endif
                  </div>
                  @if ($x->pakaiPangkat())<p class="hint">Pangkat (mis. 10³ atau 10⁴): tekan <span class="num">x²</span>, ketik angkanya, tekan <span class="num">x²</span> lagi.</p>@endif
                  @endif
                </div>
                @endif
                <div>
                  <span class="label">Persyaratan</span>
                  <div class="flex gap-2">
                    @php $m = old("hasil.{$x->id}.memenuhi", $x->memenuhi === null ? '' : ($x->memenuhi ? '1' : '0')); @endphp
                    <label class="choice px-3 py-2 has-[:checked]:bg-lamun-50"><input type="radio" name="hasil[{{ $x->id }}][memenuhi]" value="1" @checked($m === '1')><span class="text-sm font-semibold text-lamun-700">Memenuhi</span></label>
                    <label class="choice px-3 py-2 has-[:checked]:bg-karang-50"><input type="radio" name="hasil[{{ $x->id }}][memenuhi]" value="0" @checked($m === '0')><span class="text-sm font-semibold text-karang-600">Tidak</span></label>
                  </div>
                </div>
              </div>
              <div class="mt-3">
                <label for="ket-{{ $x->id }}" class="label">Keterangan <span class="font-normal text-kabut-500">(opsional, dicetak di LHP)</span></label>
                <input id="ket-{{ $x->id }}" name="hasil[{{ $x->id }}][keterangan]" value="{{ old("hasil.{$x->id}.keterangan", $x->keterangan) }}" class="input" maxlength="300" placeholder="mis. LoD 6,03 mg/kg; LoQ 19,91 mg/kg">
              </div>
              @if ($x->diinput_at)<p class="mt-2 text-xs text-kabut-500">Terakhir diisi {{ $x->penginput?->nama }}, {{ tanggal($x->diinput_at) }}</p>@endif
            </fieldset>
          @endforeach
          <div class="flex flex-wrap gap-2">
            <button class="btn-ghost" name="aksi" value="simpan">Simpan sementara</button>
            <button class="btn-primary" name="aksi" value="selesai" data-confirm-title="Selesaikan pengujian lab?" data-confirm="Pastikan seluruh parameter di Lab {{ $u->lab->nama }} sudah terisi benar sebelum dikirim ke paraf penyelia." data-confirm-ok="Kirim ke penyelia">Selesai &amp; kirim ke paraf penyelia</button>
          </div>
        </form>
      </section>
    @elseif ($u->isLab() && $p->status === $S::DiLab)
      <div class="alert-warning"><x-ikon n="info" class="mt-0.5 h-4 w-4 shrink-0" />Pengujian Lab {{ $u->lab?->nama }} untuk sampel ini sudah selesai. Menunggu lab lain.</div>
    @endif

    {{-- 7. Validasi hasil pengujian (Administrator atau Admin Lab) --}}
    @if ($p->status === $S::MenungguPemeriksaan)
      @php $perbaikan = $p->pengembalian->where('jenis', \App\Models\Pengembalian::PERBAIKAN)->whereNull('selesai_at')->last(); @endphp
      @can('periksa', $p)
        <section class="panel ring-2 ring-laut-500">
          <div class="panel-head"><h2>Validasi hasil pengujian</h2></div>
          @if ($perbaikan)
            <div class="alert-warning m-5 mb-0"><x-ikon n="putar" class="mt-0.5 h-4 w-4 shrink-0" /><div><span class="font-semibold">Perlu perbaikan data</span> (dari {{ $perbaikan->pengirim->nama }}): {{ $perbaikan->catatan }}</div></div>
          @endif
          <form method="post" action="{{ route('permohonan.periksa', $p) }}" class="panel-body space-y-4" data-guard>
            @csrf
            <p class="text-sm text-kabut-600">Periksa kesesuaian hasil dengan permohonan dan pastikan seluruh parameter sudah terisi. Hasil sudah diparaf penyelia. Bila benar dan lengkap, LHP diteruskan ke Admin Laboratorium untuk diparaf. <a href="#hasil">Lihat tabel hasil</a>.</p>
            <div class="grid gap-2">
              @foreach (['identitas' => 'Identitas pelanggan, kode sampel, dan jenis sampel sesuai permohonan', 'parameter' => 'Seluruh parameter dan jumlah pengujian yang diminta sudah terisi', 'hasil' => 'Hasil, persyaratan mutu, metode acuan, dan keterangan sudah benar'] as $k => $l)
                <label class="choice"><input type="checkbox" name="cek[{{ $k }}]" value="1" @checked(old("cek.$k")) class="h-4 w-4 accent-laut-600"><span class="text-sm">{{ $l }}</span></label>
              @endforeach
              @error('cek')<p class="error">{{ $message }}</p>@enderror
              @error('cek.*')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div><label for="catatan_periksa" class="label">Catatan di LHP <span class="font-normal text-kabut-500">(opsional)</span></label><input id="catatan_periksa" name="catatan" maxlength="500" class="input" value="{{ old('catatan') }}"><p class="hint">Perhatian: catatan ini dicetak di LHP pada bagian Catatan. Kosongkan bila tidak ada yang perlu ditulis di LHP.</p>@error('catatan')<p class="error">{{ $message }}</p>@enderror</div>
            <button class="btn-primary" data-confirm-title="Teruskan ke Admin Lab?" data-confirm="Hasil pengujian {{ $p->kodeTampil() }} dinyatakan benar dan lengkap lalu diteruskan ke Admin Laboratorium." data-confirm-ok="Teruskan"><x-ikon n="cek" class="h-4 w-4" />Benar &amp; lengkap, teruskan ke Admin Lab</button>
            <p class="text-xs text-kabut-500">Data belum benar atau belum lengkap? Gunakan <a href="#kembalikan">Kembalikan</a> di bawah untuk mengirim kembali ke pengujian.</p>
          </form>
        </section>
      @endcan
    @endif

    {{-- 6b. Paraf (Penyelia), sebelum validasi Administrator --}}
    @if ($p->status === $S::MenungguParaf && ($staff || $u->isLab()))
      <section class="panel {{ Gate::allows('paraf', $p) && ! $paraf->contains('lab_id', $u->lab_id) ? 'ring-2 ring-laut-500' : '' }}">
        <div class="panel-head"><h2>Paraf penyelia</h2></div>
        <div class="panel-body space-y-4">
          <ul class="grid gap-2 sm:grid-cols-2">
            @foreach ($labTerlibat as $l)
              @php $pf = $paraf->firstWhere('lab_id', $l->id); @endphp
              <li class="flex items-center gap-3 rounded-lg border border-kabut-200 px-3 py-2.5">
                <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full {{ $pf ? 'bg-lamun-600 text-white' : 'bg-kabut-100 text-kabut-500' }}"><x-ikon :n="$pf ? 'cek' : 'pena'" class="h-4 w-4" /></span>
                <span class="text-sm"><span class="block font-semibold">Lab {{ $l->nama }}</span><span class="text-xs text-kabut-500">{{ $pf ? $pf->user->nama.', '.tanggal($pf->created_at) : 'Belum diparaf' }}</span></span>
              </li>
            @endforeach
          </ul>
          @can('paraf', $p)
            @unless ($paraf->contains('lab_id', $u->lab_id))
              <form method="post" action="{{ route('permohonan.paraf', $p) }}" data-guard>
                @csrf
                <p class="mb-3 text-sm text-kabut-600">Dengan memaraf, Anda menyatakan hasil bidang {{ $u->lab->nama }} pada tabel di bawah sudah benar. Paraf digital mencatat nama, waktu, dan sidik hasil; bila hasil berubah setelahnya, paraf gugur.</p>
                <div class="mb-4" data-paraf>
                  <label class="label" for="paraf-kanvas">Gambar paraf Anda</label>
                  <canvas id="paraf-kanvas" width="480" height="160" class="block w-full max-w-sm touch-none rounded-lg border-2 border-dashed border-kabut-300 bg-white" aria-label="Kotak paraf: gambar paraf dengan mouse atau jari"></canvas>
                  <input type="hidden" name="paraf" value="">
                  <div class="mt-2 flex items-center gap-3"><button type="button" class="btn-ghost btn-sm" data-paraf-hapus>Hapus</button></div>
                  @error('paraf')<p class="error">{{ $message }}</p>@enderror
                </div>
                <button class="btn-primary" data-confirm-title="Paraf hasil pengujian?" data-confirm="Paraf Anda untuk Lab {{ $u->lab->nama }} pada {{ $p->kodeTampil() }} akan disimpan dan dicetak di LHP." data-confirm-ok="Simpan paraf"><x-ikon n="pena" class="h-4 w-4" />Paraf hasil Lab {{ $u->lab->nama }}</button>
              </form>
            @endunless
          @endcan
        </div>
      </section>
    @endif

    {{-- 9. Paraf Admin Laboratorium (setelah validasi Administrator) --}}
    @if ($p->status === $S::MenungguParafAdmin && $staff)
      <section class="panel {{ Gate::allows('parafAdmin', $p) ? 'ring-2 ring-laut-500' : '' }}">
        <div class="panel-head"><h2>Paraf Admin Laboratorium</h2></div>
        <div class="panel-body space-y-4">
          @can('parafAdmin', $p)
            <form method="post" action="{{ route('permohonan.paraf-admin', $p) }}" data-guard>
              @csrf
              <p class="mb-3 text-sm text-kabut-600">Hasil sudah diparaf penyelia dan divalidasi Administrator. Dengan memaraf, Anda menyatakan LHP siap disahkan Penanggung Jawab. Bila hasil berubah setelahnya, paraf gugur.</p>
              <div class="mb-4" data-paraf>
                @if ($catatanLhp)<p class="mb-3 text-sm">Catatan yang dicetak di LHP: <span class="font-semibold">{{ $catatanLhp }}</span></p>@endif
                <label class="label" for="paraf-kanvas">Gambar paraf Anda</label>
                <canvas id="paraf-kanvas" width="480" height="160" class="block w-full max-w-sm touch-none rounded-lg border-2 border-dashed border-kabut-300 bg-white" aria-label="Kotak paraf: gambar paraf dengan mouse atau jari"></canvas>
                <input type="hidden" name="paraf" value="">
                <div class="mt-2 flex items-center gap-3"><button type="button" class="btn-ghost btn-sm" data-paraf-hapus>Hapus</button><span class="hint !mt-0">Paraf ini dicetak di LHP sebelah kiri.</span></div>
                @error('paraf')<p class="error">{{ $message }}</p>@enderror
              </div>
              <button class="btn-primary" data-confirm-title="Paraf sebagai Admin Lab?" data-confirm="Paraf Admin Laboratorium untuk {{ $p->kodeTampil() }} akan disimpan dan LHP diteruskan ke validasi akhir." data-confirm-ok="Simpan paraf"><x-ikon n="pena" class="h-4 w-4" />Paraf sebagai Admin Lab</button>
            </form>
          @else
            <p class="text-sm text-kabut-600">Menunggu paraf Admin Laboratorium.</p>
          @endcan
        </div>
      </section>
    @endif

    {{-- 10. Pengesahan (Penanggung Jawab) --}}
    @if ($p->status === $S::MenungguPengesahan)
      @can('sahkan', $p)
        <section class="panel ring-2 ring-laut-500">
          <div class="panel-head"><h2>Validasi &amp; pengesahan LHP</h2></div>
          <form method="post" action="{{ route('permohonan.sahkan', $p) }}" class="panel-body space-y-4" data-guard>
            @csrf
            <p class="text-sm text-kabut-600">Seluruh hasil sudah diparaf penyelia, divalidasi Administrator, dan diparaf Admin Laboratorium. Setelah disahkan, sistem memberi nomor LHP urut agenda, kode verifikasi, dan QR Code keaslian.{{ $mandiri ? '' : ' Layanan '.$p->jenis_bayar->label().($gratis ? ' tanpa pembayaran, LHP langsung selesai.' : ' lalu menunggu billing pelunasan.') }}</p>
            @if ($parameter->contains(fn ($x) => $x->memenuhi === false))
              <div class="alert-warning"><x-ikon n="info" class="mt-0.5 h-4 w-4 shrink-0" />Ada parameter yang <span class="font-semibold">tidak memenuhi</span> persyaratan mutu.</div>
            @endif
            @if ($catatanLhp)<p class="text-sm">Catatan yang dicetak di LHP: <span class="font-semibold">{{ $catatanLhp }}</span></p>@endif
            <fieldset class="grid gap-2 sm:grid-cols-2">
              <legend class="label">Ditandatangani sebagai</legend>
              @foreach (\App\Models\Lhu::JABATAN as $kode => [$id, $en])
                <label class="choice"><input type="radio" name="jabatan" value="{{ $kode }}" @checked(old('jabatan') === $kode)><span><span class="block font-semibold">{{ $id }}</span><span class="text-xs italic text-kabut-500">{{ $en }}</span></span></label>
              @endforeach
            </fieldset>
            <p class="hint">Jabatan yang tidak dipilih dicetak dengan coretan di LHP.</p>
            @error('jabatan')<p class="error">{{ $message }}</p>@enderror
            <fieldset class="grid gap-2 sm:grid-cols-2">
              <legend class="label">Catatan nomor 1: kalimat yang dicoret</legend>
              @foreach (\App\Models\Lhu::CORET as $kode => [$id, $en])
                <label class="choice"><input type="radio" name="coret" value="{{ $kode }}" @checked(old('coret') === $kode)><span><s class="block font-semibold">{{ $id }}</s><s class="text-xs italic text-kabut-500">{{ $en }}</s></span></label>
              @endforeach
            </fieldset>
            @error('coret')<p class="error">{{ $message }}</p>@enderror
            @php $penandaLhp = \App\Models\Lhu::pilihanPenanda(); @endphp
            @if ($penandaLhp)
              <div>
                <label for="penanda-lhp" class="label">Nama penanda tangan</label>
                <select id="penanda-lhp" name="penanda" class="input" required>
                  <option value="">Pilih penanda tangan</option>
                  @foreach ($penandaLhp as $k => $x)<option value="{{ $k }}" @selected(old('penanda') === $k)>{{ $x['nama'] }}</option>@endforeach
                </select>
                <p class="hint">Daftar penandatangan LHP diatur di Pengaturan.</p>
                @error('penanda')<p class="error">{{ $message }}</p>@enderror
              </div>
            @endif
            <button class="btn-ok" data-confirm-title="Sahkan LHP sekarang?" data-confirm="Nomor LHP untuk {{ $p->kodeTampil() }} akan diterbitkan secara permanen dan tidak dapat dibatalkan." data-confirm-ok="Sahkan LHP" data-confirm-tone="ok"><x-ikon n="perisai" class="h-4 w-4" />Sahkan LHP</button>
          </form>
        </section>
      @endcan
    @endif

    {{-- Kembalikan (sesuai flowchart):
         paraf penyelia / validasi hasil -> data belum benar/lengkap -> pengujian (revisi/uji ulang);
         paraf Admin Lab / pengesahan tidak disetujui -> perbaikan data (ke Administrator) atau pengujian ulang (ke lab). --}}
    @if ($bolehKembali)
      @php
        $pilihanLab = $u->role === $R::Penyelia ? $labTerlibat->where('id', $u->lab_id) : $labTerlibat;
        $pilihan = \App\Services\Workflow::pilihanKembali($p->status);
        $keLab = in_array($p->status, [$S::MenungguParaf, $S::MenungguPemeriksaan], true);
        $ket = [
            'REVISI' => 'Data belum benar/lengkap; analis memperbaiki input, hasil lama tetap ada',
            'UJI_ULANG' => 'Sampel diuji ulang; hasil lab itu dikosongkan, norma waktu dihitung ulang',
            'PERBAIKAN' => 'Kembali ke validasi hasil oleh Administrator untuk diperbaiki',
        ];
      @endphp
      <details id="kembalikan" class="panel scroll-mt-6" @if($errors->has('catatan') || $errors->has('jenis')) open @endif>
        <summary class="cursor-pointer list-none px-5 py-4 font-bold"><span class="inline-flex items-center gap-2"><x-ikon n="putar" class="h-4 w-4" />{{ $keLab ? 'Kembalikan ke pengujian' : 'Hasil tidak disetujui' }}</span><span class="block text-xs font-normal text-kabut-500">{{ $keLab ? 'Data hasil belum benar atau belum lengkap? Kirim kembali ke lab beserta catatan perbaikan.' : 'Perlu perbaikan data atau pengujian ulang? Paraf yang sudah ada akan diulang.' }}</span></summary>
        <form method="post" action="{{ route('permohonan.kembalikan', $p) }}" class="space-y-4 border-t border-kabut-200 px-5 py-5" data-guard>
          @csrf
          <fieldset class="grid gap-2 sm:grid-cols-2">
            <legend class="label">Tindak lanjut</legend>
            @foreach ($pilihan as $j)
              <label class="choice"><input type="radio" name="jenis" value="{{ $j }}" @if(! $keLab) data-reveal="{{ $j }}" @endif @checked(old('jenis', $pilihan[0]) === $j)><span><span class="block font-semibold">{{ \App\Models\Pengembalian::labelJenis($j) }}</span><span class="text-xs text-kabut-500">{{ $ket[$j] }}</span></span></label>
            @endforeach
          </fieldset>
          @error('jenis')<p class="error">{{ $message }}</p>@enderror
          <div @if(! $keLab) data-reveal-target="UJI_ULANG" @endif>
            <label for="kembali-lab" class="label">Lab yang menguji ulang / memperbaiki</label>
            <select id="kembali-lab" name="lab_id" class="input max-w-sm">@foreach ($pilihanLab as $l)<option value="{{ $l->id }}" @selected((int) old('lab_id') === $l->id)>Lab {{ $l->nama }}</option>@endforeach</select>
            @error('lab_id')<p class="error">{{ $message }}</p>@enderror
          </div>
          <div>
            <label for="kembali-catatan" class="label">Catatan perbaikan</label>
            <textarea id="kembali-catatan" name="catatan" rows="3" maxlength="1000" class="input" placeholder="Jelaskan apa yang salah dan harus diperbaiki">{{ old('catatan') }}</textarea>
            @error('catatan')<p class="error">{{ $message }}</p>@enderror
          </div>
          <button class="btn-danger" data-confirm-title="Kembalikan untuk perbaikan?" data-confirm="Permohonan {{ $p->kodeTampil() }} akan dikembalikan dan seluruh validasi serta paraf sebelumnya harus diulang." data-confirm-ok="Kembalikan" data-confirm-tone="danger">Kembalikan</button>
        </form>
      </details>
    @endif

    {{-- ===================== LHP ===================== --}}
    @if ($lhpTerbit)
      @php $lhu = $p->lhu; @endphp
      <section class="panel overflow-hidden">
        <div class="bg-laut-700 px-5 py-4 text-white">
          <p class="text-xs font-semibold opacity-80">Laporan Hasil Pengujian</p>
          <p class="mt-0.5 text-lg font-extrabold">{{ $p->status === $S::Selesai ? 'LHP selesai' : 'LHP disahkan, menunggu pelunasan' }}</p>
        </div>
        <div class="panel-body flex flex-wrap items-end justify-between gap-4">
          <dl class="grid gap-x-8 gap-y-3 text-sm sm:grid-cols-2">
            <div class="sm:col-span-2"><dt class="text-xs text-kabut-500">Nomor LHP</dt><dd class="kode mt-0.5 break-words">{{ $lhu->nomor }}</dd></div>
            <div><dt class="text-xs text-kabut-500">Disahkan</dt><dd class="mt-0.5 font-semibold">{{ tanggal($lhu->validated_at) }}</dd></div>
            @if ($u->role->bolehCetakLhp())
              <div><dt class="text-xs text-kabut-500">Kode verifikasi</dt><dd class="kode mt-0.5 tracking-wider">{{ $lhu->kode_verifikasi }}</dd></div>
              <div><dt class="text-xs text-kabut-500">Disahkan oleh</dt><dd class="mt-0.5 font-semibold">{{ $lhu->validator?->nama }}</dd>@if($lhu->penanda_nama && $lhu->penanda_nama !== $lhu->validator?->nama)<dd class="text-xs text-kabut-500">Penanda tangan di LHP: {{ $lhu->penanda_nama }}</dd>@endif</div>
            @endif
          </dl>
          @can('lihatLhu', $p)
            <span class="flex flex-wrap gap-2">
              @unless ($pengguna)<a href="{{ route('permohonan.lhu', $p) }}" class="btn-ghost" target="_blank" rel="noopener"><x-ikon n="cetak" class="h-4 w-4" />Pratinjau</a>@endunless
              <a href="{{ route('permohonan.lhp-pdf', $p) }}" class="btn-primary" target="_blank" rel="noopener"><x-ikon n="berkas" class="h-4 w-4" />LHP (PDF)</a>
            </span>
          @endcan
        </div>
        @if ($pengguna)
          <p class="border-t border-kabut-200 px-5 py-3 text-sm text-kabut-600">{{ $p->status === $S::Selesai ? 'LHP sudah selesai. Dokumen LHP dicetak dan diserahkan oleh petugas di kantor Balai.' : 'LHP sudah disahkan. Selesaikan pembayaran, lalu LHP dicetak dan diserahkan oleh petugas di kantor Balai.' }} Keaslian LHP bisa dicek siapa pun lewat QR Code atau kode verifikasi yang tercetak.</p>
        @endif
      </section>
    @endif

    {{-- ===================== Hasil per parameter ===================== --}}
    @if ($adaHasil && ! $tahapSaya && (! $pengguna || $p->status === $S::Selesai))
      <section id="hasil" class="panel scroll-mt-6 overflow-hidden">
        <div class="panel-head"><h2>{{ $lab ? 'Hasil lab Anda' : 'Hasil pengujian' }}</h2>@if($parameter->contains(fn ($x) => $x->memenuhi === false))<span class="badge-bad">Tidak memenuhi</span>@endif</div>
        <div class="overflow-x-auto">
        <table class="tabel tabel-hp">
          <thead><tr><th>Parameter</th><th>Hasil</th><th>Persyaratan</th><th>Metode</th><th>Keterangan</th>@unless($pengguna)<th>Diinput</th>@endunless</tr></thead>
          <tbody>
          @foreach ($perBidang as $bidang => $list)
            <tr class="bg-kabut-50"><td colspan="6" class="text-xs font-bold uppercase tracking-wide text-kabut-500">{{ $bidang }}</td></tr>
            @foreach ($list as $x)
              <tr>
                <td class="min-w-[160px]"><span class="font-semibold">{{ ilmiah($x->nama) }}</span>@unless($x->akreditasi)<span class="text-kabut-500">*</span>@endunless<span class="block text-xs text-kabut-500">@if($labelProduk($x)){{ $labelProduk($x) }} · @endif×{{ $x->jumlah }}</span></td>
                <td data-label="Hasil"><span>{!! $x->hasil !== null ? \App\Support\Pangkat::html($x->hasil) : '–' !!}@if($x->memenuhi !== null)<span class="mt-1 block w-fit {{ $x->memenuhi ? 'badge-ok' : 'badge-bad' }}">{{ $x->memenuhi ? 'Memenuhi' : 'Tidak memenuhi' }}</span>@endif</span></td>
                <td class="text-sm text-kabut-600" data-label="Persyaratan">{!! $x->persyaratan ? \App\Support\Pangkat::html($x->persyaratan) : '–' !!}</td>
                <td class="text-sm text-kabut-600" data-label="Metode">{{ $x->metode }}</td>
                <td class="max-w-[200px] text-sm text-kabut-600" data-label="Keterangan">{{ $x->keterangan ?: '–' }}</td>
                @unless($pengguna)<td class="whitespace-nowrap text-xs text-kabut-500" data-label="Diinput">{{ $x->penginput?->nama ?? '–' }}@if($x->diinput_at)<span class="block">{{ tanggal($x->diinput_at) }}</span>@endif</td>@endunless
              </tr>
            @endforeach
          @endforeach
          </tbody>
        </table>
        </div>
      </section>
    @endif

    {{-- ===================== Parameter yang diminta ===================== --}}
    @if ($pengguna || ! $adaHasil)
      <section class="panel overflow-hidden">
        <div class="panel-head"><h2>Parameter uji yang diminta</h2><span class="text-xs text-kabut-500">{{ $parameter->count() }} parameter</span></div>
        <div class="overflow-x-auto">
        <table class="tabel tabel-hp">
          <thead><tr><th>Parameter</th><th>Bidang</th><th>Metode</th><th class="text-right">Jumlah uji</th>@unless($lab)<th class="text-right">Tarif</th>@endunless</tr></thead>
          <tbody>
            @foreach ($parameter as $x)
              <tr>
                <td class="font-semibold">{{ $x->kode ? $x->kode.' · ' : '' }}{{ ilmiah($x->nama) }}@if($labelProduk($x))<span class="block text-xs font-normal text-kabut-500">{{ $labelProduk($x) }}</span>@endif</td>
                <td data-label="Bidang">{{ $x->bidang }}</td>
                <td class="text-sm text-kabut-600" data-label="Metode">{{ $x->metode }}</td>
                <td class="num text-right" data-label="Jumlah uji">{{ $x->jumlah }}</td>
                @unless($lab)<td class="num whitespace-nowrap text-right" data-label="Tarif">{{ rupiah($x->subtotal()) }}</td>@endunless
              </tr>
            @endforeach
          </tbody>
        </table>
        </div>
      </section>
    @endif

    {{-- ===================== Surat tugas, persetujuan, pengembalian, norma ===================== --}}
    @if (! $pengguna && $p->suratTugas->isNotEmpty())
      @php $st = $p->suratTugas; @endphp
      <section class="panel overflow-hidden">
        <div class="panel-head"><h2>Surat tugas pengujian</h2>@can('cetakSuratTugas', $p)<span class="flex flex-wrap gap-2"><a href="{{ route('agenda-preparasi.pdf', ['bulan' => ($p->diterima_at ?? now())->format('Y-m')]) }}" target="_blank" rel="noopener" class="btn-ghost btn-sm"><x-ikon n="berkas" class="h-4 w-4" />Agenda preparasi</a><a href="{{ route('permohonan.surat-tugas', $p) }}" target="_blank" rel="noopener" class="btn-ghost btn-sm"><x-ikon n="berkas" class="h-4 w-4" />Surat tugas (PDF)</a></span>@endcan</div>
        <div class="panel-body text-sm">
          <p>No. FPPC <span class="num font-semibold">{{ $st->first()->nomor }}</span> <span class="text-kabut-500">· {{ tanggal($st->first()->created_at) }}</span></p>
          <ul class="mt-2 space-y-1">
            @foreach ($st as $s)
              <li><span class="font-semibold">{{ $s->penyelia?->nama ?? 'Penyelia '.$s->lab->nama }}</span> <span class="text-kabut-500">· Penyelia {{ $s->lab->nama }}</span></li>
            @endforeach
          </ul>
          @if ($st->first()->catatan)<p class="mt-2 text-kabut-600">Catatan: {{ $st->first()->catatan }}</p>@endif
        </div>
      </section>
    @endif

    @if (! $pengguna && $pengembalian->isNotEmpty())
      <section class="panel overflow-hidden">
        <div class="panel-head"><h2>Riwayat pengembalian ke lab</h2></div>
        <ul class="divide-y divide-kabut-100">
          @foreach ($pengembalian->reverse() as $k)
            <li class="px-5 py-3 text-sm">
              <span class="flex flex-wrap items-center gap-2"><span class="{{ $k->selesai_at ? 'badge-ok' : 'badge-wait' }}">{{ $k->label() }}{{ $k->selesai_at ? ', selesai' : '' }}</span>@if($k->jenis === \App\Models\Pengembalian::UJI_ULANG)<span class="num text-xs font-semibold">{{ \App\Models\Pengembalian::kodeUjiUlang($p->kodeTampil(), $p->pengembalian, $k->lab_id, $k) }}</span>@endif<span class="font-semibold">{{ $k->lab ? 'Lab '.$k->lab->nama : 'Validasi hasil (Administrator)' }}</span><span class="text-xs text-kabut-500">oleh {{ $k->pengirim->nama }}, {{ tanggal($k->created_at) }}</span></span>
              <p class="mt-1 text-kabut-600">{{ $k->catatan }}</p>
              @if ($k->data_lama)<p class="mt-1 text-xs text-kabut-500">Hasil sebelum uji ulang: {{ collect($k->data_lama)->map(fn ($d) => $d['nama'].' = '.($d['hasil'] ?? '–'))->join('; ') }}</p>@endif
            </li>
          @endforeach
        </ul>
      </section>
    @endif

    @if ($tahap->isNotEmpty())
      <section class="panel overflow-hidden">
        <div class="panel-head"><h2>Tim penanganan &amp; norma waktu</h2></div>
        <div class="overflow-x-auto">
        <table class="tabel tabel-hp">
          <thead><tr><th>Lab</th><th>{{ $tahap->contains(fn ($t) => $t->lab->nama === \App\Models\Lab::ORGANOLEPTIK) ? ($tahap->count() > 1 ? 'Analis / Panelis yang menangani' : 'Panelis yang menangani') : 'Analis yang menangani' }}</th><th>Masuk</th><th>Batas norma</th><th>Status</th></tr></thead>
          <tbody>
            @foreach ($tahap as $t)
              @php [$tTeks, $tNada] = $t->norma(); @endphp
              <tr>
                <td class="whitespace-nowrap font-semibold">Lab {{ $t->lab->nama }} <span class="font-normal text-kabut-500 sm:block sm:text-xs">· {{ $t->norma_hari }} hari kerja</span></td>
                <td class="min-w-[160px]" data-label="{{ $t->lab->nama === \App\Models\Lab::ORGANOLEPTIK ? 'Panelis' : 'Analis' }}">
                  <span>
                    @forelse ($t->operator as $op)
                      <span class="mb-1 mr-1 inline-flex items-center gap-1.5 rounded-full bg-kabut-100 px-2.5 py-1 text-xs font-semibold"><span class="grid h-5 w-5 place-items-center rounded-full bg-laut-600 text-2xs text-white">{{ $op->initials() }}</span>{{ $op->nama }}</span>
                    @empty
                      <span class="text-xs text-kabut-500">{{ $t->selesai_at ? '–' : 'Belum ada yang menangani' }}</span>
                    @endforelse
                  </span>
                </td>
                <td class="num whitespace-nowrap text-kabut-600" data-label="Masuk">{{ tanggal($t->masuk_at) }}</td>
                <td class="num whitespace-nowrap text-kabut-600" data-label="Batas norma">{{ tanggal($t->batas_at, false) }}</td>
                <td class="whitespace-nowrap" data-label="Status"><span><span class="badge-{{ $tNada }}">{{ $t->selesai_at ? ($tNada === 'ok' ? 'Selesai, tepat waktu' : 'Selesai, '.mb_strtolower($tTeks)) : $tTeks }}</span>@if($t->selesai_at)<span class="mt-1 block text-xs text-kabut-500">{{ tanggal($t->selesai_at) }}</span>@endif</span></td>
              </tr>
            @endforeach
          </tbody>
        </table>
        </div>
        <p class="border-t border-kabut-100 px-5 py-3 text-xs text-kabut-500">Hari kerja: Senin–Jumat di luar hari libur nasional. Batas = akhir hari kerja terakhir.</p>
      </section>
    @endif

    {{-- ===================== Dokumen ===================== --}}
    @if ($dokumen->isNotEmpty())
      <section class="panel">
        <div class="panel-head"><h2>Dokumen</h2></div>
        <ul class="divide-y divide-kabut-100">
          @foreach ($dokumen as $d)
            <li class="flex items-center justify-between gap-3 px-5 py-3">
              <span class="flex min-w-0 items-center gap-3"><x-ikon n="berkas" class="h-5 w-5 shrink-0 text-kabut-400" /><span class="min-w-0"><span class="block truncate text-sm font-semibold">{{ $d->original_name }}</span><span class="text-xs text-kabut-500">{{ $d->jenisLabel() }}, {{ ukuran_berkas($d->size) }}, {{ tanggal($d->created_at) }}</span></span></span>
              <a href="{{ route('permohonan.dokumen', [$p, $d]) }}" class="btn-ghost btn-sm shrink-0">Unduh</a>
            </li>
          @endforeach
        </ul>
      </section>
    @endif
  </div>

  {{-- ===================== Kolom samping ===================== --}}
  <aside class="space-y-6">
    <section class="panel">
      <div class="panel-head"><h2>Data sampel</h2></div>
      <dl class="panel-body grid gap-3.5 text-sm">
        @if ($p->kode_sampel)<div><dt class="text-xs text-kabut-500">Kode sampel</dt><dd class="kode mt-0.5">{{ $p->kode_sampel }}</dd>@if($p->no_agenda && ! $pengguna)<dd class="num mt-0.5 text-xs text-kabut-500">No. agenda {{ $p->no_agenda }}/{{ $p->tahun_agenda }}</dd>@endif @can('buktiTerima', $p)<a href="{{ route('permohonan.bukti-terima', $p) }}" target="_blank" rel="noopener" class="btn-ghost btn-sm mt-2"><x-ikon n="berkas" class="h-4 w-4" />Bukti terima sampel (PDF)</a>@endcan @can('fppcu', $p)<a href="{{ route('permohonan.fppcu', $p) }}" target="_blank" rel="noopener" class="btn-ghost btn-sm mt-2"><x-ikon n="berkas" class="h-4 w-4" />Formulir FPPCU (PDF)</a>@endcan</div>@endif
        <div><dt class="text-xs text-kabut-500">{{ $multiProduk ? 'Produk ('.$p->produk->count().')' : 'Produk' }}</dt>
          <dd class="mt-0.5"><ul class="space-y-2">@foreach ($p->produk as $pr)<li><span class="font-semibold">{{ $pr->nama }}</span>@if($pr->komoditas)<span class="text-kabut-500"> · {{ $pr->komoditas }}</span>@endif<span class="num block text-xs text-kabut-500">{{ $pr->jumlah }} sampel{{ $pr->berat ? ' · '.$pr->berat : '' }}</span>@if($multiProduk && $pr->kode)<span class="kode block text-xs">{{ $pr->kode }}</span>@endif</li>@endforeach</ul>
          @if ($p->produk->isEmpty())<span class="font-semibold">{{ $p->nama_sampel }}</span><span class="block text-xs text-kabut-500">{{ $p->jenis_komoditas }} · {{ $p->jumlah_sampel }} sampel</span>@endif</dd></div>
        @if ($p->bentuk || $p->kemasan || $p->suhu || $p->berat)
          <div><dt class="text-xs text-kabut-500">Kondisi saat diterima</dt><dd class="mt-0.5 font-semibold">{{ collect([$p->bentuk, $p->kemasan, $p->suhu !== null ? $p->suhu.' °C' : null, $p->berat])->filter()->join(' · ') }}</dd></div>
        @endif
        @unless ($lab)
          @if ($pengguna)<div><dt class="text-xs text-kabut-500">Nama PT</dt><dd class="mt-0.5 font-semibold">{{ $p->namaPelanggan() }}</dd></div>@endif
          @if ($p->asal_sampel)<div><dt class="text-xs text-kabut-500">Asal</dt><dd class="mt-0.5 font-semibold">{{ $p->asal_sampel }}</dd></div>@endif
          <div><dt class="text-xs text-kabut-500">Tujuan permohonan</dt><dd class="mt-0.5 font-semibold">{{ $p->jenis_bayar->label() }}@unless ($pengguna)<span class="block text-xs font-normal text-kabut-500">{{ $p->jenis_bayar->keterangan() }}</span>@endunless</dd></div>
          @if ($p->pemohon_setuju_at)<div><dt class="text-xs text-kabut-500">Pemohon menyetujui</dt><dd class="mt-0.5">Metode, biaya, dan waktu pengujian</dd></div>@endif
          @if ($p->kaji_ulang && ($p->kaji_ulang['kesimpulan'] ?? null) !== 'tidak')
            <div><dt class="text-xs text-kabut-500">Kaji ulang permintaan</dt><dd class="mt-0.5">{{ \App\Services\Workflow::KESIMPULAN[$p->kaji_ulang['kesimpulan']] ?? '–' }}@if(! empty($p->kaji_ulang['catatan']))<span class="block text-xs text-kabut-500">{{ $p->kaji_ulang['catatan'] }}</span>@endif</dd></div>
          @endif
        @endunless
        @if ($p->keterangan)<div><dt class="text-xs text-kabut-500">Keterangan</dt><dd class="mt-0.5 whitespace-pre-line">{{ $p->keterangan }}</dd></div>@endif
        <div><dt class="text-xs text-kabut-500">Diajukan</dt><dd class="mt-0.5">{{ tanggal($p->created_at) }}</dd></div>
        @if ($p->diterima_at)<div><dt class="text-xs text-kabut-500">Sampel diterima</dt><dd class="mt-0.5">{{ tanggal($p->diterima_at) }}@if(! $pengguna && $p->namaPenerima() !== '') oleh {{ $p->namaPenerima() }}@endif</dd></div>@endif
      </dl>
    </section>

    @if ($staff && $p->diinputPetugas())
      <section class="panel">
        <div class="panel-head"><h2>Pelanggan</h2></div>
        <dl class="panel-body grid gap-3 text-sm">
          <div><dt class="text-xs text-kabut-500">Nama</dt><dd class="mt-0.5 font-semibold">{{ $p->pelanggan }}</dd></div>
          <div><dt class="text-xs text-kabut-500">Alamat</dt><dd class="mt-0.5">{{ $p->alamat ?: '–' }}</dd></div>
          <div><dt class="text-xs text-kabut-500">Telepon</dt><dd class="num mt-0.5">{{ $p->pelanggan_telepon ?: '–' }}</dd></div>
          <div><dt class="text-xs text-kabut-500">Dimasukkan oleh</dt><dd class="mt-0.5">{{ $p->pemohon?->nama }} ({{ $p->pemohon?->labelPeran() }})</dd></div>
        </dl>
      </section>
    @elseif ($staff && $p->pemohon)
      <section class="panel">
        <div class="panel-head"><h2>Pelanggan</h2></div>
        <dl class="panel-body grid gap-3 text-sm">
          <div><dt class="text-xs text-kabut-500">Instansi</dt><dd class="mt-0.5 font-semibold">{{ $p->namaPelanggan() }}</dd></div>
          <div><dt class="text-xs text-kabut-500">Alamat</dt><dd class="mt-0.5">{{ $p->alamat ?: ($p->pemohon->alamat ?: '–') }}</dd></div>
          <div><dt class="text-xs text-kabut-500">Penanggung jawab</dt><dd class="mt-0.5 font-semibold">{{ $p->namaKontak() }}</dd></div>
          <div><dt class="text-xs text-kabut-500">Kontak</dt><dd class="mt-0.5"><a href="mailto:{{ $p->pemohon->email }}">{{ $p->pemohon->email }}</a>@if($p->teleponKontak())<span class="num block">{{ $p->teleponKontak() }}</span>@endif</dd></div>
        </dl>
      </section>
    @endif

    @unless ($lab)
      <section class="panel">
        <div class="panel-head"><h2>Pembayaran</h2></div>
        <dl class="panel-body grid gap-3 text-sm">
          @if ($gratis)
            <div><dt class="text-xs text-kabut-500">Tagihan</dt><dd class="num mt-0.5 font-bold">{{ rupiah(0) }}</dd></div>
          @else
          <div><dt class="text-xs text-kabut-500">{{ $p->kode_billing ? 'Tagihan' : 'Perkiraan tagihan' }}</dt><dd class="num mt-0.5 font-bold">{{ rupiah($p->kode_billing ? $p->tagihan : $perkiraanTagihan) }}</dd></div>
          <div><dt class="text-xs text-kabut-500">Kode billing SIMPONI</dt><dd class="num mt-0.5 font-semibold">{{ $p->kode_billing ?: ($pengguna ? 'Belum terbit' : ($mandiri ? 'Terbit setelah sampel diregistrasi' : 'Terbit setelah LHP disahkan')) }}</dd></div>
          @endif
          @unless ($pengguna)<p class="text-xs text-kabut-500">{{ $p->jenis_bayar->keterangan() }}.</p>@endunless
        </dl>
      </section>
    @endunless

    @if (! $pengguna && $p->persetujuan->isNotEmpty())
      <section class="panel">
        <div class="panel-head"><h2>Pemeriksaan &amp; paraf</h2></div>
        <ul class="panel-body space-y-3 text-sm">
          @foreach ($p->persetujuan as $ps)
            <li class="flex items-start gap-2"><x-ikon n="cek" class="mt-0.5 h-4 w-4 shrink-0 text-lamun-600" /><span><span class="font-semibold">{{ $ps->label() }}{{ $ps->lab ? ' (Lab '.$ps->lab->nama.')' : '' }}</span><span class="block text-xs text-kabut-500">{{ $ps->user->nama }}, {{ tanggal($ps->created_at) }}</span>@if($ps->catatan)<span class="block text-xs text-kabut-600">{{ isset(\App\Models\Lhu::CORET[$ps->catatan]) ? 'Dicoret di catatan nomor 1: '.\App\Models\Lhu::CORET[$ps->catatan][0] : $ps->catatan }}</span>@endif</span></li>
          @endforeach
        </ul>
      </section>
    @endif

    <section class="panel">
      <div class="panel-head"><h2>Riwayat</h2></div>
      <ol class="panel-body relative space-y-5 before:absolute before:bottom-6 before:left-[27px] before:top-6 before:w-px before:bg-kabut-200">
        @foreach ($riwayat->reverse() as $r)
          <li class="relative min-w-0 pl-7 [overflow-wrap:anywhere]">
            <span class="absolute left-0 top-1.5 h-[9px] w-[9px] rounded-full {{ $loop->first ? 'bg-laut-600 ring-4 ring-laut-100' : 'bg-kabut-300' }}"></span>
            <p class="text-sm {{ $loop->first ? 'font-semibold' : '' }}">{{ $r->keterangan }}</p>
            <p class="mt-0.5 text-xs text-kabut-500">{{ tanggal($r->created_at) }}@if(! $lab && ! $pengguna && $r->user) oleh {{ $r->user->nama }}@endif</p>
          </li>
        @endforeach
      </ol>
    </section>
  </aside>
</div>
@endsection
