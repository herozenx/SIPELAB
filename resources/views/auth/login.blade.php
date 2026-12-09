@extends('layouts.guest')
@section('title', 'Masuk')
@section('content')
{{--
  Halaman masuk akun.
  Seluruh atribut data-* dan kelas .input dipertahankan untuk validasi sisi klien,
  toggle kata sandi, dan indikator loading.
--}}
<div class="flex min-h-[calc(100dvh-72px)] items-center bg-[#EDF2F5] px-4 py-6 sm:px-6 sm:py-10">
  <div class="mx-auto grid w-full max-w-[900px] overflow-hidden rounded-xl border border-kabut-200 bg-white shadow-sm lg:min-h-[480px] lg:grid-cols-[310px_minmax(0,1fr)]">

    {{-- Panel Informasi Kiri (desktop): hanya ilustrasi resmi dan ringkasan singkat --}}
    <section class="hidden flex-col justify-center bg-laut-700 px-8 py-10 text-white lg:flex" aria-label="Tentang masuk ke SILANTRO">
      <svg viewBox="0 0 560 400" class="mx-auto h-auto max-h-[200px] w-full" role="img" aria-label="Ilustrasi pengujian hasil perikanan dan penerbitan LHP">
        <circle cx="300" cy="200" r="185" fill="#0E4D64"/>
        <g transform="rotate(-4 405 195)">
          <path d="M330 60 H452 L496 104 V316 Q496 328 484 328 H342 Q330 328 330 316 V72 Q330 60 342 60 Z" fill="#F7F9FA"/>
          <path d="M452 60 L496 104 H462 Q452 104 452 94 Z" fill="#CBD5DA"/>
          <rect x="354" y="104" width="118" height="11" rx="5.5" fill="#0B3D50"/>
          <rect x="354" y="130" width="132" height="7" rx="3.5" fill="#CBD5DA"/>
          <rect x="354" y="144" width="108" height="7" rx="3.5" fill="#CBD5DA"/>
          <rect x="354" y="182" width="120" height="58" rx="8" fill="#EEF6F8"/>
          <rect x="366" y="196" width="72" height="6" rx="3" fill="#A9D0DC"/>
          <rect x="444" y="196" width="18" height="6" rx="3" fill="#1C6F8C"/>
          <circle cx="468" cy="300" r="30" fill="#1C6F8C"/>
          <circle cx="468" cy="300" r="22" fill="none" stroke="#A9D0DC" stroke-width="2"/>
          <path d="M456 300l9 9 17-17" fill="none" stroke="#F7F9FA" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
        </g>
        <path d="M232 246L286 210C276 234 276 258 286 282Z" fill="#3F8EA8"/>
        <path d="M58 248C96 206 172 200 224 238C232 243 232 253 224 258C172 296 96 290 58 248Z" fill="#74B1C4"/>
        <circle cx="90" cy="240" r="6.5" fill="#05202B"/>
        <g fill="none" stroke="#74B1C4" stroke-width="3" stroke-linecap="round">
          <path d="M44 330Q84 316 124 330T204 330"/>
          <path d="M84 356Q124 342 164 356T244 356"/>
        </g>
      </svg>

      <h2 class="mt-5 text-lg font-bold leading-snug text-white">SILANTRO</h2>
      <p class="mt-2 text-sm leading-relaxed text-laut-100">
        Pantau permohonan yang sedang berjalan dan unduh dokumen LHP saat sudah tersedia.
      </p>
    </section>

    {{-- Panel Formulir Kanan --}}
    <section class="flex min-w-0 items-center px-5 py-6 sm:px-9 sm:py-8" aria-labelledby="judul-masuk">
      <div class="mx-auto w-full max-w-[420px]">
        <a href="{{ route('home') }}"
           class="mb-3 inline-flex min-h-[44px] items-center gap-1.5 text-sm font-semibold text-kabut-600 no-underline transition-colors duration-150 hover:text-laut-700 hover:no-underline">
          <x-ikon n="kembali" class="h-4 w-4" />
          <span>Kembali</span>
        </a>

        <header>
          <h1 id="judul-masuk" class="text-2xl font-extrabold tracking-tight text-tinta">Masuk ke SILANTRO</h1>
        </header>

        <div class="mt-3">@include('partials.flash', ['sembunyikanError' => true, 'sembunyikanSuccess' => true])</div>

        <form method="post" action="{{ url('/masuk') }}" class="mt-5 space-y-4" novalidate data-login-form>
          @csrf

          {{-- Input Email: mendukung autocomplete="username" & paste untuk pengelola kata sandi --}}
          <div data-field>
            <label for="email" class="label">
              Email <span class="text-karang-600" aria-hidden="true">*</span><span class="sr-only"> wajib</span>
            </label>
            <div class="relative">
              <input id="email"
                     name="email"
                     type="email"
                     value="{{ old('email') }}"
                     placeholder="nama@email.com"
                     class="form-input input min-h-[46px] pr-10"
                     autocomplete="username"
                     inputmode="email"
                     required
                     autofocus
                     @error('email') aria-invalid="true" aria-describedby="email-error" data-server-error="{{ $errors->first('email') }}" @enderror>
              <span data-error-icon="email" class="field-error-icon hidden" aria-hidden="true"><x-ikon n="peringatan" class="h-5 w-5" /></span>
            </div>
            <p data-field-error="email" class="auth-field-error hidden"></p>
          </div>

          {{-- Input Kata Sandi: tombol tampil/sembunyikan minimal 46x46px --}}
          <div data-field>
            <label for="password" class="label">
              Kata sandi <span class="text-karang-600" aria-hidden="true">*</span><span class="sr-only"> wajib</span>
            </label>
            <div class="relative">
              <input id="password"
                     name="password"
                     type="password"
                     placeholder="Masukkan kata sandi"
                     class="form-input input min-h-[46px] pr-20"
                     autocomplete="current-password"
                     required
                     @error('password') aria-invalid="true" aria-describedby="password-error" data-server-error="{{ $errors->first('password') }}" @enderror>
              <span data-error-icon="password" class="field-error-icon !right-12 hidden" aria-hidden="true"><x-ikon n="peringatan" class="h-5 w-5" /></span>
              <button type="button"
                      class="absolute inset-y-0 right-0 flex min-h-[46px] min-w-[46px] items-center justify-center text-kabut-600 transition-colors duration-150 hover:text-tinta"
                      data-toggle-password="password"
                      aria-label="Tampilkan kata sandi"
                      aria-controls="password">
                <span data-eye-open><x-ikon n="mata" class="h-5 w-5" /></span>
                <span data-eye-closed class="hidden"><x-ikon n="mata-tutup" class="h-5 w-5" /></span>
              </button>
            </div>
            <p data-field-error="password" class="auth-field-error hidden"></p>
          </div>

          <button type="submit"
                  class="d-btn d-btn-primary min-h-[46px] w-full rounded-lg border-0 bg-laut-600 text-sm font-bold text-white normal-case transition-colors duration-150 hover:bg-laut-700"
                  data-submit-button>
            <span data-submit-label>Masuk</span>
          </button>

          <p class="border-t border-kabut-200 pt-4 text-center text-sm text-kabut-600">
            Belum punya akun?
            <a href="{{ route('register') }}"
               class="inline-flex min-h-[44px] items-center font-semibold text-laut-700 no-underline transition-colors duration-150 hover:text-laut-600 hover:no-underline">
              Daftar
            </a>
          </p>
        </form>
      </div>
    </section>

  </div>
</div>
@include('auth._loading')
@endsection
