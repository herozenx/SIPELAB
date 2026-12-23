@extends('layouts.app')
@section('title', 'Semua Permohonan')
@section('content')
@php
  /**
   * Halaman daftar seluruh permohonan:
   * - Bilah alat atas berisi pencarian langsung, dropdown tahapan (disesuaikan peran), urutan, dan tombol aksi.
   * - Kartu tabel utama dengan pembatas tegas di atas kanvas.
   * - Bilah paginasi di luar kartu tabel (kiri: per halaman, tengah: info halaman, kanan: nomor halaman jika > 1).
   */
  $staff = auth()->user()->isStaff();
  $lab = auth()->user()->isLab();
  $faseAktif = $fase ?? '';
  $statusAktif = $status?->value ?? '';
  $perHalamanAktif = (int) ($perHalaman ?? 10);
  $urutAktif = $urut ?? 'terbaru';

  // Analis dan penyelia lab hanya menangani sampel yang sudah masuk tahap lab, sehingga opsi fase disaring agar relevan.
  $daftarFase = $lab
    ? [
        '' => 'Semua',
        'uji' => 'Pengujian',
        'selesai' => 'Selesai',
      ]
    : [
        '' => 'Semua',
        'awal' => 'Tahap Awal',
        'bayar' => 'Pembayaran',
        'uji' => 'Pengujian',
        'selesai' => 'Selesai',
        'ditolak' => 'Ditolak',
      ];

  $daftarUrut = [
    'terbaru' => 'Terbaru',
    'terlama' => 'Terlama',
  ];
  $daftarPerHalaman = [10, 20, 50];

  $labelFaseAktif = $daftarFase[$faseAktif] ?? 'Semua';
  $labelUrutAktif = $daftarUrut[$urutAktif] ?? 'Terbaru';
@endphp

{{-- Header Halaman --}}
<div>
  <h1 class="text-2xl font-bold tracking-tight text-tinta">
    {{ $staff ? 'Semua Permohonan' : ($lab ? 'Sampel Lab Saya' : 'Permohonan Saya') }}
  </h1>
  <p class="mt-1 text-sm text-kabut-600" data-permohonan-count>
    <span class="num font-semibold text-tinta">{{ $rows->total() }}</span> permohonan{{ $status ? ' berstatus "'.($staff || $lab ? $status->label() : $status->labelPengguna()).'"' : ($faseAktif !== '' && isset($daftarFase[$faseAktif]) ? ' pada fase '.$daftarFase[$faseAktif] : '') }}{{ $cari !== '' ? ' cocok dengan "'.$cari.'"' : '' }}.
  </p>
</div>

{{-- Kartu Utama Daftar Permohonan dengan pembatas dan bayangan tegas --}}
<section class="d-card mt-6 border border-kabut-300 bg-base-100 shadow-[0_6px_18px_rgba(19,35,43,0.10)]" aria-label="Daftar permohonan" data-permohonan-card>
  <div class="d-card-body p-0">

    {{-- Bilah Alat Atas: di layar kecil search penuh di atas, Tahapan & Urutan berdampingan 2 kolom agar ringkas --}}
    <div class="flex flex-col gap-4 border-b border-kabut-300 bg-white p-4 sm:p-5 lg:flex-row lg:items-center lg:justify-between">
      <form id="form-permohonan" method="get" action="{{ route('permohonan.index') }}" class="flex flex-1 flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:gap-3.5" role="search" data-live-form>
        {{-- Menyimpan filter status spesifik dari tautan beranda agar tidak hilang saat mengganti halaman atau urutan --}}
        <input type="hidden" name="status" value="{{ $statusAktif }}" data-status-input>

        <div class="relative w-full sm:w-80">
          <label for="cari" class="sr-only">Cari permohonan</label>
          <x-ikon n="cari" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-kabut-600" />
          <input id="cari"
                 name="cari"
                 value="{{ $cari }}"
                 autocomplete="off"
                 data-live-search
                 class="d-input d-input-bordered min-h-[44px] w-full border-kabut-300 bg-white pl-10 pr-11 text-sm text-tinta placeholder:text-kabut-500 focus:border-laut-600 focus:outline-none"
                 placeholder="{{ $staff ? 'Cari kode, sampel, atau pemohon...' : 'Cari kode, sampel, atau komoditas...' }}">
          <button type="button"
                  data-search-clear
                  aria-label="Hapus kata kunci pencarian"
                  title="Hapus pencarian"
                  class="absolute inset-y-0 right-0 flex min-h-[44px] min-w-[44px] items-center justify-center rounded-r-lg text-kabut-600 transition-colors duration-150 hover:text-tinta {{ $cari === '' ? 'hidden' : '' }}">
            <x-ikon n="silang" class="h-4 w-4" />
          </button>
        </div>

        <div class="grid grid-cols-2 gap-3 sm:flex sm:items-center sm:gap-3.5">
          {{-- Dropdown Tahapan (opsi bawaan: Semua) --}}
          <div class="relative w-full sm:w-44" data-custom-dropdown data-fase-dropdown>
            <input type="hidden" name="fase" value="{{ $faseAktif }}" data-dropdown-input data-default-label="Semua">
            <button type="button"
                    data-dropdown-toggle
                    aria-haspopup="listbox"
                    aria-expanded="false"
                    aria-label="Filter tahapan permohonan"
                    class="flex min-h-[44px] w-full items-center justify-between gap-2 rounded-lg border border-kabut-300 bg-white px-3.5 text-sm font-medium text-tinta transition-colors duration-150 hover:border-laut-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600 focus-visible:ring-offset-2">
              <span data-dropdown-label class="truncate">{{ $labelFaseAktif }}</span>
              <x-ikon n="panah-bawah" class="h-4 w-4 shrink-0 text-kabut-600 transition-transform duration-200" data-dropdown-chevron />
            </button>

            <ul data-dropdown-menu
                role="listbox"
                aria-label="Filter tahapan permohonan"
                class="d-menu invisible absolute left-0 right-0 top-full z-30 mt-1.5 rounded-xl border border-kabut-200 bg-base-100 p-1.5 opacity-0 shadow-[0_12px_28px_rgba(19,35,43,0.14)] transition-all duration-150 max-h-72 flex-nowrap overflow-y-auto overscroll-contain">
              @foreach ($daftarFase as $kode => $label)
                @php $dipilih = $faseAktif === $kode; @endphp
                <li>
                  <button type="button"
                          role="option"
                          aria-selected="{{ $dipilih ? 'true' : 'false' }}"
                          data-dropdown-option="{{ $kode }}"
                          data-dropdown-text="{{ $label }}"
                          class="flex min-h-[40px] w-full items-center gap-2 rounded-lg px-3 text-left text-sm font-medium transition-colors duration-150 hover:bg-kabut-100 {{ $dipilih ? 'bg-kabut-100 font-semibold text-tinta' : 'text-tinta' }}">
                    <x-ikon n="cek" class="h-4 w-4 shrink-0 text-laut-700 {{ $dipilih ? '' : 'opacity-0' }}" data-dropdown-check />
                    <span>{{ $label }}</span>
                  </button>
                </li>
              @endforeach
            </ul>
          </div>

          {{-- Dropdown Urutan (Terbaru / Terlama) dengan gaya seragam --}}
          <div class="relative w-full sm:w-40" data-custom-dropdown data-urut-dropdown>
            <input type="hidden" name="urut" value="{{ $urutAktif }}" data-dropdown-input data-default-label="Terbaru">
            <button type="button"
                    data-dropdown-toggle
                    aria-haspopup="listbox"
                    aria-expanded="false"
                    aria-label="Urutan permohonan"
                    class="flex min-h-[44px] w-full items-center justify-between gap-2 rounded-lg border border-kabut-300 bg-white px-3.5 text-sm font-medium text-tinta transition-colors duration-150 hover:border-laut-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600 focus-visible:ring-offset-2">
              <span data-dropdown-label class="truncate">{{ $labelUrutAktif }}</span>
              <x-ikon n="panah-bawah" class="h-4 w-4 shrink-0 text-kabut-600 transition-transform duration-200" data-dropdown-chevron />
            </button>

            <ul data-dropdown-menu
                role="listbox"
                aria-label="Urutan permohonan"
                class="d-menu invisible absolute left-0 right-0 top-full z-30 mt-1.5 rounded-xl border border-kabut-200 bg-base-100 p-1.5 opacity-0 shadow-[0_12px_28px_rgba(19,35,43,0.14)] transition-all duration-150 max-h-72 flex-nowrap overflow-y-auto overscroll-contain">
              @foreach ($daftarUrut as $kode => $label)
                @php $dipilih = $urutAktif === $kode; @endphp
                <li>
                  <button type="button"
                          role="option"
                          aria-selected="{{ $dipilih ? 'true' : 'false' }}"
                          data-dropdown-option="{{ $kode }}"
                          data-dropdown-text="{{ $label }}"
                          class="flex min-h-[40px] w-full items-center gap-2 rounded-lg px-3 text-left text-sm font-medium transition-colors duration-150 hover:bg-kabut-100 {{ $dipilih ? 'bg-kabut-100 font-semibold text-tinta' : 'text-tinta' }}">
                    <x-ikon n="cek" class="h-4 w-4 shrink-0 text-laut-700 {{ $dipilih ? '' : 'opacity-0' }}" data-dropdown-check />
                    <span>{{ $label }}</span>
                  </button>
                </li>
              @endforeach
            </ul>
          </div>
        </div>
      </form>

      {{-- Tombol aksi utama di kanan bilah alat (desktop) --}}
      @unless ($staff || $lab)
        <a href="{{ route('permohonan.create') }}"
           class="d-btn d-btn-primary hidden min-h-[44px] shrink-0 items-center gap-2 rounded-lg border-0 bg-laut-600 px-4 text-sm font-semibold text-white normal-case no-underline shadow-[0_4px_12px_rgba(14,77,100,0.20)] transition-all duration-200 hover:bg-laut-700 hover:no-underline hover:shadow-[0_6px_16px_rgba(14,77,100,0.28)] sm:inline-flex">
          <x-ikon n="tambah" class="h-4 w-4" />
          <span>Ajukan Uji Baru</span>
        </a>
      @endunless
      @if ($staff)
        @can('create', \App\Models\Permohonan::class)
          <a href="{{ route('permohonan.create') }}"
             class="d-btn d-btn-primary hidden min-h-[44px] shrink-0 items-center gap-2 rounded-lg border-0 bg-laut-600 px-4 text-sm font-semibold text-white normal-case no-underline shadow-[0_4px_12px_rgba(14,77,100,0.20)] transition-all duration-200 hover:bg-laut-700 hover:no-underline hover:shadow-[0_6px_16px_rgba(14,77,100,0.28)] sm:inline-flex">
            <x-ikon n="tambah" class="h-4 w-4" />
            <span>Masukkan Permohonan</span>
          </a>
        @endcan
      @endif
    </div>

    {{-- Kontainer isi tabel (diperbarui asinkron saat mencari, menyaring, atau berpindah halaman) --}}
    <div data-permohonan-tabel class="transition-opacity duration-150">
      @if ($rows->isEmpty())
        <div class="px-6 py-14 text-center">
          <p class="text-base font-bold text-tinta">Tidak ada permohonan yang cocok</p>
          <p class="mt-1.5 text-sm text-kabut-600">
            @if ($cari !== '' || $faseAktif !== '' || $status)
              Coba ubah kata kunci pencarian atau pilih tahapan Semua.
            @elseif (!$staff && !$lab)
              <a href="{{ route('permohonan.create') }}" class="font-semibold text-laut-700 no-underline hover:text-laut-600">Ajukan permohonan uji pertama Anda</a>.
            @else
              Permohonan dari pengguna jasa akan muncul di sini.
            @endif
          </p>
        </div>
      @else
        @include('partials.tabel-permohonan', ['rows' => $rows, 'pemohon' => $staff])
      @endif
    </div>

  </div>
</section>

{{-- Bilah Paginasi di luar kartu tabel: kiri (per halaman), tengah (... dari ... halaman), kanan (tombol halaman jika > 1) --}}
<div data-permohonan-paginasi class="pb-4 transition-opacity duration-150">
  @if ($rows->isNotEmpty())
    @php
      $cur = $rows->currentPage();
      $last = $rows->lastPage();
      $start = max(1, $cur - 1);
      $end = min($last, $cur + 1);
      if ($cur === 1) {
          $end = min($last, 3);
      } elseif ($cur === $last) {
          $start = max(1, $last - 2);
      }
    @endphp
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 px-1 sm:gap-4">
      {{-- Kiri: Dropdown Per halaman (arah ke bawah secara default, otomatis membalik ke atas jika ruang bawah sempit) --}}
      <div class="flex items-center gap-2.5 text-xs text-kabut-600">
        <span class="font-medium">Per halaman</span>
        <div class="relative w-24" data-custom-dropdown data-perpage-dropdown>
          <input type="hidden" name="per_halaman" form="form-permohonan" value="{{ $perHalamanAktif }}" data-dropdown-input data-default-label="10">
          <button type="button"
                  data-dropdown-toggle
                  aria-haspopup="listbox"
                  aria-expanded="false"
                  aria-label="Jumlah data per halaman"
                  class="flex min-h-[40px] w-full items-center justify-between gap-1.5 rounded-lg border border-kabut-300 bg-white px-3 text-xs font-semibold text-tinta shadow-sm transition-colors duration-150 hover:border-laut-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600 focus-visible:ring-offset-2">
            <span data-dropdown-label class="num">{{ $perHalamanAktif }}</span>
            <x-ikon n="panah-bawah" class="h-3.5 w-3.5 shrink-0 text-kabut-600 transition-transform duration-200" data-dropdown-chevron />
          </button>

          <ul data-dropdown-menu
              role="listbox"
              aria-label="Jumlah data per halaman"
              class="d-menu invisible absolute left-0 right-0 top-full z-30 mt-1.5 rounded-xl border border-kabut-200 bg-base-100 p-1.5 opacity-0 shadow-[0_12px_28px_rgba(19,35,43,0.14)] transition-all duration-150 max-h-72 flex-nowrap overflow-y-auto overscroll-contain">
            @foreach ($daftarPerHalaman as $opsi)
              @php $dipilih = $perHalamanAktif === $opsi; @endphp
              <li>
                <button type="button"
                        role="option"
                        aria-selected="{{ $dipilih ? 'true' : 'false' }}"
                        data-dropdown-option="{{ $opsi }}"
                        data-dropdown-text="{{ $opsi }}"
                        class="num flex min-h-[38px] w-full items-center gap-2 rounded-lg px-2.5 text-left text-xs font-medium transition-colors duration-150 hover:bg-kabut-100 {{ $dipilih ? 'bg-kabut-100 font-semibold text-tinta' : 'text-tinta' }}">
                  <x-ikon n="cek" class="h-3.5 w-3.5 shrink-0 text-laut-700 {{ $dipilih ? '' : 'opacity-0' }}" data-dropdown-check />
                  <span>{{ $opsi }}</span>
                </button>
              </li>
            @endforeach
          </ul>
        </div>
      </div>

      {{-- Tengah: Ringkasan halaman --}}
      <p class="text-xs text-kabut-600">
        <span class="num font-bold text-tinta">{{ $cur }}</span> dari <span class="num font-bold text-tinta">{{ $last }}</span> halaman
      </p>

      {{-- Kanan: Tombol halaman hanya tampil jika lebih dari 1 halaman --}}
      @if ($last > 1)
        <nav aria-label="Navigasi halaman" class="flex w-full items-center justify-center gap-1 sm:w-auto sm:justify-end">
          @if ($rows->onFirstPage())
            <span class="inline-flex h-10 w-10 items-center justify-center rounded-full text-kabut-400 sm:h-9 sm:w-9" aria-disabled="true" aria-label="Halaman sebelumnya">
              <x-ikon n="kembali" class="h-4 w-4" />
            </span>
          @else
            <a href="{{ $rows->previousPageUrl() }}"
               data-page-link
               aria-label="Halaman sebelumnya"
               class="inline-flex h-10 w-10 items-center justify-center rounded-full text-tinta no-underline transition-colors duration-150 hover:bg-kabut-200/70 hover:no-underline sm:h-9 sm:w-9">
              <x-ikon n="kembali" class="h-4 w-4" />
            </a>
          @endif

          @if ($start > 1)
            <a href="{{ $rows->url(1) }}" data-page-link class="num inline-flex h-10 w-10 items-center justify-center rounded-full text-xs font-semibold text-tinta no-underline transition-colors duration-150 hover:bg-kabut-200/70 hover:no-underline sm:h-9 sm:w-9">1</a>
            @if ($start > 2)
              <span class="px-1 text-xs text-kabut-600">...</span>
            @endif
          @endif

          @for ($page = $start; $page <= $end; $page++)
            @if ($page === $cur)
              <span aria-current="page" class="num inline-flex h-10 w-10 items-center justify-center rounded-full bg-laut-600 text-xs font-bold text-white shadow-sm sm:h-9 sm:w-9">{{ $page }}</span>
            @else
              <a href="{{ $rows->url($page) }}" data-page-link class="num inline-flex h-10 w-10 items-center justify-center rounded-full text-xs font-semibold text-tinta no-underline transition-colors duration-150 hover:bg-kabut-200/70 hover:no-underline sm:h-9 sm:w-9">{{ $page }}</a>
            @endif
          @endfor

          @if ($end < $last)
            @if ($end < $last - 1)
              <span class="px-1 text-xs text-kabut-600">...</span>
            @endif
            <a href="{{ $rows->url($last) }}" data-page-link class="num inline-flex h-10 w-10 items-center justify-center rounded-full text-xs font-semibold text-tinta no-underline transition-colors duration-150 hover:bg-kabut-200/70 hover:no-underline sm:h-9 sm:w-9">{{ $last }}</a>
          @endif

          @if ($rows->hasMorePages())
            <a href="{{ $rows->nextPageUrl() }}"
               data-page-link
               aria-label="Halaman berikutnya"
               class="inline-flex h-10 w-10 items-center justify-center rounded-full text-tinta no-underline transition-colors duration-150 hover:bg-kabut-200/70 hover:no-underline sm:h-9 sm:w-9">
              <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            </a>
          @else
            <span class="inline-flex h-10 w-10 items-center justify-center rounded-full text-kabut-400 sm:h-9 sm:w-9" aria-disabled="true" aria-label="Halaman berikutnya">
              <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            </span>
          @endif
        </nav>
      @else
        {{-- Penyeimbang grid 3 kolom di layar lebar ketika navigasi halaman disembunyikan --}}
        <div class="hidden sm:block sm:w-[120px]" aria-hidden="true"></div>
      @endif
    </div>
  @endif
</div>

{{-- Tombol CTA khusus layar kecil agar mudah dijangkau ibu jari --}}
@unless ($staff || $lab)
  <div class="mt-4 sm:hidden">
    <a href="{{ route('permohonan.create') }}"
       class="d-btn d-btn-primary min-h-[44px] w-full items-center justify-center gap-2 rounded-lg border-0 bg-laut-600 px-4 text-sm font-semibold text-white normal-case no-underline shadow-[0_4px_12px_rgba(14,77,100,0.20)] hover:bg-laut-700 hover:no-underline">
      <x-ikon n="tambah" class="h-4 w-4" />
      <span>Ajukan Uji Baru</span>
    </a>
  </div>
@endunless
@if ($staff)
  @can('create', \App\Models\Permohonan::class)
    <div class="mt-4 sm:hidden">
      <a href="{{ route('permohonan.create') }}"
         class="d-btn d-btn-primary min-h-[44px] w-full items-center justify-center gap-2 rounded-lg border-0 bg-laut-600 px-4 text-sm font-semibold text-white normal-case no-underline shadow-[0_4px_12px_rgba(14,77,100,0.20)] hover:bg-laut-700 hover:no-underline">
        <x-ikon n="tambah" class="h-4 w-4" />
        <span>Masukkan Permohonan</span>
      </a>
    </div>
  @endcan
@endif
@endsection
