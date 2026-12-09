@extends('layouts.app')
@section('title', $petugas ? 'Masukkan Permohonan' : 'Ajukan Uji')
@section('content')
{{-- Submission form page for service users and staff --}}
<div class="mb-4">
  <a href="{{ route('dashboard') }}"
     class="inline-flex min-h-[44px] items-center gap-1.5 text-sm font-semibold text-kabut-600 no-underline transition-colors duration-150 hover:text-laut-700 hover:no-underline">
    <x-ikon n="kembali" class="h-4 w-4" />
    <span>Beranda</span>
  </a>
  <h1 class="mt-1 text-2xl font-bold tracking-tight text-tinta">
    {{ $petugas ? 'Masukkan Permohonan' : 'Ajukan Permohonan Uji' }}
  </h1>
  <p class="mt-1 max-w-prose text-sm text-kabut-600">
    @if ($petugas)
      Untuk sampel surveilen, monitoring, uji profisiensi, atau pengujian eksternal atas nama pelanggan.
    @else
      Isi data sampel dan parameter uji. Kode billing SIMPONI diterbitkan setelah pengajuan diverifikasi.
    @endif
  </p>
</div>

<form method="post"
      action="{{ route('permohonan.store') }}"
      enctype="multipart/form-data"
      class="mt-6 grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]"
      novalidate
      data-guard
      data-permohonan-validate>
  @csrf

  <div class="space-y-6">

    {{-- Section 1 Service type and applicant identity --}}
    <section class="d-card border border-kabut-300 bg-base-100 shadow-[0_6px_18px_rgba(19,35,43,0.10)]" aria-label="Data permohonan">
      <div class="d-card-body p-0">
        <div class="border-b border-kabut-200 bg-white px-5 py-4">
          <h2 class="text-base font-bold text-tinta">Data Permohonan</h2>
        </div>

        <div class="space-y-5 p-5">
          <fieldset>
            <legend class="label">{{ $petugas ? 'Jenis Layanan' : 'Tujuan Permohonan' }}</legend>
            <div class="grid gap-2.5 {{ $petugas ? 'sm:grid-cols-2 xl:grid-cols-4' : 'sm:grid-cols-3' }}">
              @foreach ($petugas ? \App\Enums\JenisBayar::pilihanPetugas() : \App\Enums\JenisBayar::pilihanPengguna() as $jb)
                <label class="choice min-h-[48px] transition-colors duration-150 hover:border-laut-300">
                  <input type="radio"
                         name="jenis_layanan"
                         value="{{ $jb->value }}"
                         @checked(old('jenis_layanan', $petugas ? 'SURVEILEN' : 'MANDIRI') === $jb->value)>
                  <span>
                    <span class="block text-sm font-semibold text-tinta">{{ $jb->label() }}</span>
                    <span class="mt-0.5 block text-xs text-kabut-600">{{ $jb->penjelasan() }}</span>
                  </span>
                </label>
              @endforeach
            </div>
            @error('jenis_layanan')<p class="error">{{ $message }}</p>@enderror
          </fieldset>

          @if ($petugas)
            <fieldset class="grid gap-4 border-t border-kabut-100 pt-5 sm:grid-cols-2">
              <legend class="sr-only">Identitas pelanggan</legend>
              <div class="sm:col-span-2">
                <label for="pelanggan" class="label">Nama UPI / Perusahaan / Instansi</label>
                <input id="pelanggan"
                       name="pelanggan"
                       value="{{ old('pelanggan') }}"
                       class="input min-h-[46px]"
                       required
                       maxlength="150"
                       placeholder="Nama instansi yang dicetak di LHP"
                       @error('pelanggan') aria-invalid="true" @enderror>
                @error('pelanggan')<p class="error">{{ $message }}</p>@enderror
              </div>
              <div>
                <label for="alamat" class="label">Alamat</label>
                <input id="alamat"
                       name="alamat"
                       value="{{ old('alamat') }}"
                       class="input min-h-[46px]"
                       required
                       maxlength="300"
                       @error('alamat') aria-invalid="true" @enderror>
                @error('alamat')<p class="error">{{ $message }}</p>@enderror
              </div>
              <div>
                <label for="pelanggan_telepon" class="label">Telepon <span class="font-normal text-kabut-600">(opsional)</span></label>
                <input id="pelanggan_telepon"
                       name="pelanggan_telepon"
                       value="{{ old('pelanggan_telepon') }}"
                       class="input num min-h-[46px]"
                       inputmode="tel"
                       maxlength="30"
                       @error('pelanggan_telepon') aria-invalid="true" @enderror>
                @error('pelanggan_telepon')<p class="error">{{ $message }}</p>@enderror
              </div>
            </fieldset>
          @else
            <div class="rounded-xl border border-kabut-200 bg-kabut-50 px-4 py-3.5 text-sm">
              @if (count($pilihanPt) > 1)
                <fieldset>
                  <legend class="label">Nama PT (dicetak di LHP)</legend>
                  <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($pilihanPt as $idPt => $pt)
                      <label class="choice bg-white">
                        <input type="radio" name="pt" value="{{ $idPt }}" @checked((string) old('pt', $pemohon->id) === (string) $idPt)>
                        <span>
                          <span class="block text-sm font-semibold text-tinta">{{ $pt['nama'] }}</span>
                          <span class="mt-0.5 block text-xs text-kabut-600">{{ $pt['alamat'] ?: 'Alamat belum diisi' }}</span>
                        </span>
                      </label>
                    @endforeach
                  </div>
                  <p class="hint">Satu akun bisa mengajukan untuk beberapa PT. Buat permohonan terpisah untuk tiap PT.</p>
                  @error('pt')<p class="error">{{ $message }}</p>@enderror
                </fieldset>
              @else
                <p class="text-xs font-medium text-kabut-600">Pemohon (dicetak di LHP)</p>
                @foreach ($pilihanPt as $pt)
                  <p class="mt-0.5 font-bold text-tinta">{{ $pt['nama'] }}</p>
                  @if ($pt['alamat'])
                    <p class="mt-0.5 text-xs text-kabut-600">{{ $pt['alamat'] }}</p>
                  @endif
                @endforeach
              @endif

              <details class="d-collapse d-collapse-arrow mt-3 rounded-xl border border-kabut-200 bg-white" @if(old('pt_lain') || old('alamat_lain') || $errors->has('pt_lain') || $errors->has('alamat_lain')) open @endif>
                <summary class="d-collapse-title min-h-[44px] px-4 py-3 text-sm font-semibold text-tinta">
                  <span>Pengujian Eksternal</span>
                  <span class="ml-1.5 text-xs font-medium text-kabut-600">(opsional)</span>
                </summary>
                <div class="d-collapse-content px-0 pb-0">
                  <div class="space-y-3.5 border-t border-kabut-200 bg-white p-4">
                    <p class="text-xs text-kabut-600">
                      Pilih Pengujian Eksternal jika sampel berasal dari perusahaan lain.
                    </p>
                    <div>
                      <label for="pt_lain" class="label">Nama Perusahaan <span class="font-normal text-kabut-600">(dicetak di LHP)</span></label>
                      <input id="pt_lain"
                             name="pt_lain"
                             value="{{ old('pt_lain') }}"
                             class="input min-h-[46px]"
                             maxlength="150"                
                             @error('pt_lain') aria-invalid="true" @enderror>
                      @error('pt_lain')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                      <label for="alamat_lain" class="label">Alamat Perusahaan</label>
                      <input id="alamat_lain"
                             name="alamat_lain"
                             value="{{ old('alamat_lain') }}"
                             class="input min-h-[46px]"
                             maxlength="300"
                             placeholder="Alamat dicetak di LHP"
                             @error('alamat_lain') aria-invalid="true" @enderror>
                      @error('alamat_lain')<p class="error">{{ $message }}</p>@enderror
                    </div>
                  </div>
                </div>
              </details>

              @if (collect($pilihanPt)->contains(fn ($pt) => ! $pt['alamat']))
                <label for="alamat" class="label mt-3">Alamat Usaha / Instansi</label>
                <input id="alamat"
                       name="alamat"
                       value="{{ old('alamat') }}"
                       class="input min-h-[46px] bg-white"
                       maxlength="300"
                       placeholder="Wajib bila alamat PT di atas belum ada; dicetak di LHP"
                       @error('alamat') aria-invalid="true" @enderror>
              @endif
              @error('alamat')<p class="error">{{ $message }}</p>@enderror
            </div>
          @endif
        </div>
      </div>
    </section>

    {{-- Section 2 Dynamic sample and parameter blocks --}}
    @php
      $isianProduk = collect(old('produk', [[]]))->filter(fn ($v, $k) => is_int($k) && is_array($v))->all() ?: [[]];
    @endphp
    <div class="space-y-5" data-produk-daftar data-maks="{{ $maksProduk }}" data-berikut="{{ max(array_keys($isianProduk)) + 1 }}">
      @error('produk')<p class="error">{{ $message }}</p>@enderror
      @foreach ($isianProduk as $i => $nilai)
        @include('permohonan._produk', ['i' => $i, 'nilai' => $nilai])
      @endforeach
    </div>

    <datalist id="daftar-komoditas">
      <option value="Ikan segar">
      <option value="Ikan beku">
      <option value="Krustasea">
      <option value="Moluska">
      <option value="Kekerangan">
      <option value="Rumput laut">
      <option value="Produk olahan">
      <option value="Air/Es">
    </datalist>
    <template data-produk-template>@include('permohonan._produk', ['i' => '__i__', 'nilai' => []])</template>

    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed border-kabut-300 bg-white px-4 py-3">
      <p class="text-xs text-kabut-600">Uji beberapa produk sekaligus dalam satu LHP (maksimal {{ $maksProduk }} produk).</p>
      <button type="button"
              class="d-btn d-btn-outline d-btn-sm min-h-[44px] w-full shrink-0 gap-1.5 border-kabut-300 bg-white px-4 text-xs font-semibold text-tinta normal-case hover:border-laut-600 hover:bg-laut-50 hover:text-laut-700 sm:w-auto"
              data-produk-tambah>
        <x-ikon n="tambah" class="h-4 w-4" />
        <span>Tambah Produk</span>
      </button>
    </div>

    {{-- Section 3 Confirmation, notes, and supporting documents --}}
    <section class="d-card border border-kabut-300 bg-base-100 shadow-[0_6px_18px_rgba(19,35,43,0.10)]" aria-label="Konfirmasi dan dokumen pendukung">
      <div class="d-card-body p-0">
        <div class="border-b border-kabut-200 bg-white px-5 py-4">
          <h2 class="text-base font-bold text-tinta">Catatan &amp; Dokumen</h2>
        </div>

        <div class="space-y-5 p-5">
          @unless ($petugas)
            {{-- Applicant consent checklist required by backend validation --}}
            <fieldset data-setuju-group>
              <legend class="label">Persetujuan Permohonan</legend>
              <p class="mb-3 text-xs text-kabut-600">Dengan mengajukan permohonan ini, saya menyetujui ketentuan berikut.</p>
              <div class="divide-y divide-kabut-200 overflow-hidden rounded-xl border border-kabut-200 bg-white" data-setuju-box>
                @foreach ([
                  'metode' => ['Metode pengujian', 'Mengikuti metode standar laboratorium yang dipilih.'],
                  'biaya' => ['Biaya pengujian', 'Mengikuti tarif PNBP resmi pada kode billing SIMPONI.'],
                  'waktu' => ['Waktu pengujian', 'Mengikuti estimasi lama uji tiap parameter sejak sampel diterima.'],
                ] as $k => [$judulSetuju, $ketSetuju])
                  <label class="flex min-h-[52px] cursor-pointer items-start gap-3 px-4 py-3 transition-colors duration-150 hover:bg-kabut-50 has-[:checked]:bg-laut-50/50">
                    <input type="checkbox"
                           name="setuju[{{ $k }}]"
                           value="1"
                           @checked(old("setuju.$k"))
                           class="mt-0.5 h-4 w-4 shrink-0 rounded border-kabut-300 accent-laut-600"
                           required>
                    <span class="min-w-0">
                      <span class="block text-sm font-semibold text-tinta">{{ $judulSetuju }}</span>
                      <span class="mt-0.5 block text-xs text-kabut-600">{{ $ketSetuju }}</span>
                    </span>
                  </label>
                @endforeach
              </div>
              @error('setuju')<p class="error">{{ $message }}</p>@enderror
              @error('setuju.*')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
          @endunless

          <div>
            <label for="keterangan" class="label">Catatan Tambahan <span class="font-normal text-kabut-600">(opsional)</span></label>
            <textarea id="keterangan"
                      name="keterangan"
                      rows="3"
                      maxlength="1000"
                      class="input text-sm"
                      placeholder="Kondisi sampel, titik uji, atau permintaan khusus">{{ old('keterangan') }}</textarea>
          </div>

          {{-- Cloud drag-and-drop file uploader with client-side validation and progress bar --}}
          <div data-file-upload>
            <label for="dokumen" class="label">Dokumen Pendukung <span class="font-normal text-kabut-600">(opsional)</span></label>

            <div class="space-y-3 rounded-xl border border-kabut-200 bg-white p-4">
              {{-- Summary header and selected file list (hidden when empty) --}}
              <div class="hidden items-center justify-between border-b border-kabut-100 pb-2.5 text-xs" data-file-summary>
                <span class="font-bold text-tinta" data-file-count>0 / 3 berkas</span>
                <span class="num text-kabut-600" data-file-total>0 KB (maks. 5 MB/berkas)</span>
              </div>

              <ul class="hidden space-y-2.5" data-file-list aria-live="polite"></ul>

              {{-- Prominent error alert when file exceeds limit or format --}}
              <div class="hidden items-start gap-2.5 rounded-xl border border-karang-200 bg-karang-50 px-3.5 py-3 text-xs font-semibold text-karang-700" data-file-error role="alert">
                <x-ikon n="peringatan" class="mt-0.5 h-4 w-4 shrink-0 text-karang-600" />
                <span data-file-error-text></span>
              </div>

              {{-- Cloud dropzone --}}
              <label for="dokumen"
                     data-dropzone
                     class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-laut-300/80 bg-laut-50/40 px-5 py-7 text-center transition-colors duration-150 hover:border-laut-500 hover:bg-laut-50/80">
                <svg class="h-11 w-11 text-laut-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M12 16V10m0 0-2.5 2.5M12 10l2.5 2.5" />
                  <path d="M20 16.58A5 5 0 0 0 18 7h-1.26A8 8 0 1 0 4 15.25" />
                </svg>
                <span class="mt-2 text-sm font-semibold text-laut-700 underline underline-offset-2">Pilih berkas</span>
                <span class="mt-0.5 text-xs text-kabut-600">atau seret dan lepas di sini</span>
                <span class="mt-2 text-[11px] text-kabut-600">PDF, JPG, atau PNG (maks. 3 berkas, 5 MB/berkas)</span>
              </label>

              <input id="dokumen"
                     name="dokumen[]"
                     type="file"
                     multiple
                     accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                     class="sr-only"
                     data-max-files="3"
                     data-max-size="5242880">
            </div>

            @error('dokumen')<p class="error">{{ $message }}</p>@enderror
            @error('dokumen.*')<p class="error">{{ $message }}</p>@enderror
          </div>
        </div>
      </div>
    </section>

  </div>

  {{-- Sticky Right Column Cost summary and submit button --}}
  <aside class="space-y-4 lg:sticky lg:top-6 lg:self-start" aria-label="Ringkasan perkiraan biaya">
    <section class="d-card border border-kabut-300 border-t-[3px] border-t-laut-600 bg-base-100 shadow-[0_6px_18px_rgba(19,35,43,0.10)]" data-estimasi data-admin="{{ $biayaAdmin }}">
      <div class="d-card-body p-5">
        <h2 class="text-base font-bold text-tinta">Perkiraan Tagihan</h2>

        <dl class="mt-4 space-y-2.5 border-t border-kabut-100 pt-3.5 text-sm">
          <div class="flex items-baseline justify-between gap-3">
            <dt class="text-kabut-600">
              <span data-estimasi-n class="num font-semibold text-tinta">0</span> parameter
              <span class="block text-xs text-kabut-600"><span data-estimasi-produk class="num">1</span> produk</span>
            </dt>
            <dd class="num font-semibold text-tinta" data-estimasi-subtotal>{{ rupiah(0) }}</dd>
          </div>
          <div class="flex items-baseline justify-between gap-3 text-kabut-600">
            <dt>Biaya administrasi</dt>
            <dd class="num">{{ rupiah($biayaAdmin) }}</dd>
          </div>
          <div class="flex items-baseline justify-between gap-3 border-t border-kabut-200 pt-3">
            <dt class="font-bold text-tinta">Estimasi Total</dt>
            <dd class="num text-xl font-extrabold text-laut-700" data-estimasi-total>{{ rupiah($biayaAdmin) }}</dd>
          </div>
        </dl>

        <p class="mt-3 text-xs leading-relaxed text-kabut-600">
          Nominal final mengikuti kode billing SIMPONI resmi dari Bendahara.
        </p>

        <button type="submit"
                class="d-btn d-btn-primary mt-4 min-h-[48px] w-full rounded-lg border-0 bg-laut-600 text-sm font-bold text-white normal-case shadow-[0_4px_12px_rgba(14,77,100,0.22)] transition-colors duration-150 hover:bg-laut-700">
          {{ $petugas ? 'Simpan Permohonan' : 'Kirim Permohonan' }}
        </button>
      </div>
    </section>
  </aside>
</form>
@endsection
