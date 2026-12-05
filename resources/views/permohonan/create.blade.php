@extends('layouts.app')
@section('title', 'Ajukan uji')
@section('content')
<a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 text-sm font-semibold no-underline"><x-ikon n="kembali" class="h-4 w-4" />Beranda</a>
<h1 class="mt-3">{{ $petugas ? 'Masukkan permohonan' : 'Ajukan permohonan uji' }}</h1>
@if ($petugas)
<p class="mt-1 max-w-prose text-kabut-600">Untuk sampel surveilen, monitoring, uji profisiensi, atau pengujian eksternal yang dimasukkan petugas Balai atas nama pelanggan. Setelah disimpan, permohonan lanjut ke verifikasi dan registrasi sampel seperti biasa. Tagihan dibayar di belakang, setelah LHP disahkan.</p>
@else
<p class="mt-1 max-w-prose text-kabut-600">Setelah dikirim, bawa sampel fisik ke loket penerimaan Balai. Kode billing SIMPONI diterbitkan setelah sampel diregistrasi.</p>
@endif

<form method="post" action="{{ route('permohonan.store') }}" enctype="multipart/form-data" class="mt-7 grid grid-cols-1 gap-6 lg:grid-cols-[1fr_320px]" novalidate data-guard>
  @csrf
  <div class="space-y-6">
    <div class="panel">
      <div class="panel-head"><h2>Data permohonan</h2></div>
      <div class="panel-body grid gap-5">
        <fieldset>
          <legend class="label">{{ $petugas ? 'Jenis layanan' : 'Tujuan permohonan' }}</legend>
          <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($petugas ? \App\Enums\JenisBayar::pilihanPetugas() : \App\Enums\JenisBayar::pilihanPengguna() as $jb)
              <label class="choice"><input type="radio" name="jenis_layanan" value="{{ $jb->value }}" @checked(old('jenis_layanan', $petugas ? 'SURVEILEN' : 'MANDIRI') === $jb->value)><span><span class="block font-semibold">{{ $jb->label() }}</span><span class="text-xs text-kabut-500">{{ $jb->penjelasan() }}</span></span></label>
            @endforeach
          </div>
          @error('jenis_layanan')<p class="error">{{ $message }}</p>@enderror
        </fieldset>
        @if ($petugas)
        <fieldset class="grid gap-3 sm:grid-cols-2">
          <legend class="label">Pelanggan (dicetak di LHP)</legend>
          <div class="sm:col-span-2">
            <label for="pelanggan" class="label">Nama UPI/perusahaan/instansi</label>
            <input id="pelanggan" name="pelanggan" value="{{ old('pelanggan') }}" class="input" required maxlength="150" placeholder="mis. PT Samudra Jaya" @error('pelanggan') aria-invalid="true" @enderror>
            @error('pelanggan')<p class="error">{{ $message }}</p>@enderror
          </div>
          <div>
            <label for="alamat" class="label">Alamat</label>
            <input id="alamat" name="alamat" value="{{ old('alamat') }}" class="input" required maxlength="300" @error('alamat') aria-invalid="true" @enderror>
            @error('alamat')<p class="error">{{ $message }}</p>@enderror
          </div>
          <div>
            <label for="pelanggan_telepon" class="label">Telepon <span class="font-normal text-kabut-500">(opsional)</span></label>
            <input id="pelanggan_telepon" name="pelanggan_telepon" value="{{ old('pelanggan_telepon') }}" class="input num" inputmode="tel" maxlength="30" @error('pelanggan_telepon') aria-invalid="true" @enderror>
            @error('pelanggan_telepon')<p class="error">{{ $message }}</p>@enderror
          </div>
        </fieldset>
        @else
        <div class="rounded-lg bg-kabut-50 px-4 py-3 text-sm">
          @if (count($pilihanPt) > 1)
            <fieldset>
              <legend class="label">Nama PT (dicetak di LHP)</legend>
              <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($pilihanPt as $idPt => $pt)
                  <label class="choice bg-white"><input type="radio" name="pt" value="{{ $idPt }}" @checked((string) old('pt', $pemohon->id) === (string) $idPt)><span><span class="block font-semibold">{{ $pt['nama'] }}</span><span class="text-xs text-kabut-500">{{ $pt['alamat'] ?: 'Alamat belum diisi' }}</span></span></label>
                @endforeach
              </div>
              <p class="hint">Satu akun bisa mengajukan untuk beberapa PT. Buat permohonan terpisah untuk tiap PT.</p>
              @error('pt')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
          @else
            <p class="text-xs text-kabut-500">Pemohon (dicetak di LHP)</p>
            @foreach ($pilihanPt as $pt)
              <p class="mt-0.5 font-semibold">{{ $pt['nama'] }}</p>
              @if ($pt['alamat'])<p class="text-kabut-600">{{ $pt['alamat'] }}</p>@endif
            @endforeach
          @endif
          <details class="mt-3 rounded-lg border border-kabut-200 bg-white px-3 py-2" @if(old('pt_lain') || $errors->has('pt_lain')) open @endif>
            <summary class="cursor-pointer font-semibold">Pengujian Eksternal atas nama PT lain, mis. BKHIT</summary>
            <label for="pt_lain" class="label mt-2">Nama PT (dicetak di LHP)</label>
            <input id="pt_lain" name="pt_lain" value="{{ old('pt_lain') }}" class="input" maxlength="150" placeholder="mis. PT Kirana Food" @error('pt_lain') aria-invalid="true" @enderror>
            @error('pt_lain')<p class="error">{{ $message }}</p>@enderror
            <p class="hint">Isi bila sampel ini milik perusahaan lain. Pilih tujuan Pengujian Eksternal dan isi juga alamat PT tersebut. Buat permohonan terpisah untuk tiap PT.</p>
            <label for="alamat_lain" class="label mt-2">Alamat PT</label>
            <input id="alamat_lain" name="alamat_lain" value="{{ old('alamat_lain') }}" class="input" maxlength="300" placeholder="Dicetak di LHP" @error('alamat_lain') aria-invalid="true" @enderror>
            @error('alamat_lain')<p class="error">{{ $message }}</p>@enderror
          </details>
          @if (collect($pilihanPt)->contains(fn ($pt) => ! $pt['alamat']))
            {{-- Akun lama yang belum punya alamat: diisi sekali di sini, lalu tersimpan di akun. --}}
            <label for="alamat" class="label mt-2">Alamat usaha/instansi</label>
            <input id="alamat" name="alamat" value="{{ old('alamat') }}" class="input bg-white" maxlength="300" placeholder="Wajib bila alamat PT di atas belum ada; dicetak di LHP" @error('alamat') aria-invalid="true" @enderror>
          @endif
          @error('alamat')<p class="error">{{ $message }}</p>@enderror
        </div>
        @endif
      </div>
    </div>

    @php
      // Indeks asli dipertahankan supaya pesan galat produk.N.* tampil di blok yang benar.
      $isianProduk = collect(old('produk', [[]]))->filter(fn ($v, $k) => is_int($k) && is_array($v))->all() ?: [[]];
    @endphp
    <div class="space-y-6" data-produk-daftar data-maks="{{ $maksProduk }}" data-berikut="{{ max(array_keys($isianProduk)) + 1 }}">
      @error('produk')<p class="error">{{ $message }}</p>@enderror
      @foreach ($isianProduk as $i => $nilai)
        @include('permohonan._produk', ['i' => $i, 'nilai' => $nilai])
      @endforeach
    </div>
    <datalist id="daftar-komoditas"><option value="Ikan segar"><option value="Ikan beku"><option value="Krustasea"><option value="Moluska"><option value="Kekerangan"><option value="Rumput laut"><option value="Produk olahan"><option value="Air/Es"></datalist>
    <template data-produk-template>@include('permohonan._produk', ['i' => '__i__', 'nilai' => []])</template>
    <div class="flex flex-wrap items-center gap-3">
      <button type="button" class="btn-ghost" data-produk-tambah><x-ikon n="tambah" class="h-4 w-4" />Tambah produk</button>
      <p class="hint">Satu perusahaan menguji beberapa produk di hari yang sama? Tambahkan di sini. Semua produk memakai satu kode sampel (akhiran A, B, C, ... bila lebih dari satu produk) dan satu nomor LHP. Maksimal {{ $maksProduk }} produk.</p>
    </div>
    <div class="panel">
      <div class="panel-body grid gap-5">
        @unless ($petugas)
        <fieldset>
          <legend class="label">Pemohon menyetujui</legend>
          <div class="grid gap-2 sm:grid-cols-3">
            @foreach (['metode' => ['Metode pengujian', 'Testing method'], 'biaya' => ['Biaya pengujian', 'Testing fee'], 'waktu' => ['Waktu pengujian', 'Testing duration']] as $k => [$l, $en])
              <label class="choice"><input type="checkbox" name="setuju[{{ $k }}]" value="1" @checked(old("setuju.$k")) class="h-4 w-4 accent-laut-600" required><span><span class="block text-sm font-semibold">{{ $l }}</span><span class="text-xs italic text-kabut-500">{{ $en }}</span></span></label>
            @endforeach
          </div>
          @error('setuju')<p class="error">{{ $message }}</p>@enderror
          @error('setuju.*')<p class="error">{{ $message }}</p>@enderror
          <p class="hint">Metode tiap parameter tercantum di daftar di atas; biaya mengikuti tarif PNBP; waktu pengujian mengikuti lama uji tiap parameter (tercantum di daftar), dihitung sejak tanggal pengujian.</p>
        </fieldset>
        @endunless
        <div>
          <label for="keterangan" class="label">Keterangan <span class="font-normal text-kabut-500">(opsional)</span></label>
          <textarea id="keterangan" name="keterangan" rows="3" maxlength="1000" class="input" placeholder="Kondisi sampel, titik uji, permintaan khusus, dan sebagainya">{{ old('keterangan') }}</textarea>
        </div>
        <div>
          <label for="dokumen" class="label">Dokumen pendukung <span class="font-normal text-kabut-500">(opsional)</span></label>
          <input id="dokumen" name="dokumen[]" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-laut-50 file:px-4 file:py-2.5 file:font-semibold file:text-laut-700 hover:file:bg-laut-100" data-max-files="3" data-max-size="5242880">
          <p class="hint">Maksimal 3 berkas PDF, JPG, atau PNG, masing-masing 5 MB. Misalnya surat permohonan atau dokumen asal-usul sampel.</p>
          @error('dokumen')<p class="error">{{ $message }}</p>@enderror
          @error('dokumen.*')<p class="error">{{ $message }}</p>@enderror
        </div>
      </div>
    </div>
  </div>

  <aside class="lg:sticky lg:top-6 lg:self-start">
    <div class="panel" data-estimasi data-admin="{{ $biayaAdmin }}">
      <div class="panel-head"><h2>Perkiraan tagihan</h2></div>
      <div class="panel-body text-sm">
        <ul class="space-y-1.5">
          <li class="flex justify-between"><span><span data-estimasi-n class="num">0</span> parameter dipilih<span class="block text-xs text-kabut-500"><span data-estimasi-produk class="num">1</span> produk</span></span><span class="num" data-estimasi-subtotal>{{ rupiah(0) }}</span></li>
          <li class="flex justify-between text-kabut-500"><span>Biaya administrasi</span><span class="num">{{ rupiah($biayaAdmin) }}</span></li>
        </ul>
        <p class="mt-3 flex items-baseline justify-between border-t border-kabut-200 pt-3"><span class="font-semibold">Total</span><span class="num text-xl font-extrabold text-laut-600" data-estimasi-total>{{ rupiah($biayaAdmin) }}</span></p>
        <p class="mt-2 text-xs text-kabut-500">Angka final mengikuti billing SIMPONI resmi yang diterbitkan Operator Bendahara.</p>
      </div>
    </div>
    <button class="btn-primary mt-4 w-full py-3">{{ $petugas ? 'Simpan permohonan' : 'Kirim permohonan' }}</button>
  </aside>
</form>
@endsection
