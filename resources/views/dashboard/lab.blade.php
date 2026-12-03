@extends('layouts.app')
@section('title', 'Antrean Lab')
@section('content')
@php
  /**
   * Beranda khusus peran laboratorium (Analis dan Penyelia).
   * Menampilkan ringkasan beban lab, daftar LHP menunggu paraf (khusus penyelia),
   * serta antrean sampel aktif tanpa informasi identitas pemohon/tagihan.
   */
  $penyelia = $u->role === \App\Enums\Role::Penyelia;
  $sampelTerisiSebagian = $antrean->filter(fn ($r) => $r->parameter->filter->sudahDiisi()->isNotEmpty())->count();

  // Konfigurasi 3 kartu ringkasan atas agar selaras dengan gaya kartu beranda administrator.
  $ringkasanLab = [
    [
      'nama' => 'Antrean Lab',
      'jumlah' => $antrean->count(),
      'ket' => 'Sampel aktif di laboratorium Anda',
      'aksen' => 'border-t-laut-600',
      'ikon' => '<path d="M9.75 3.104v5.714a2.25 2.25 0 0 1-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 0 1 4.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0 1 12 15a9.065 9.065 0 0 0-6.23-.693L5 14.5" />',
    ],
    [
      'nama' => 'Input Hari Ini',
      'jumlah' => $hariIni,
      'ket' => 'Hasil parameter yang Anda catat',
      'aksen' => 'border-t-lamun-600',
      'ikon' => '<path d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />',
    ],
    $penyelia
      ? [
          'nama' => 'Menunggu Paraf',
          'jumlah' => $paraf->count(),
          'ket' => 'LHP menunggu paraf bidang Anda',
          'aksen' => 'border-t-surya-500',
          'ikon' => '<path d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z" />',
        ]
      : [
          'nama' => 'Dalam Pengerjaan',
          'jumlah' => $sampelTerisiSebagian,
          'ket' => 'Sampel sudah mulai diisi hasilnya',
          'aksen' => 'border-t-surya-500',
          'ikon' => '<path d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />',
        ],
  ];
@endphp

{{-- Header Halaman --}}
<div class="flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-bold tracking-tight text-tinta">{{ $penyelia ? 'Penyelia' : 'Antrean' }} Lab {{ $u->lab?->nama ?? '-' }}</h1>
    <p class="mt-1 text-sm text-kabut-600">
      {{ $penyelia ? 'Surat tugas bidang Anda dan pekerjaan analis. ' : '' }}Batas norma terdekat di urutan teratas.
    </p>
  </div>
  <a href="{{ route('riwayat') }}"
     class="d-btn d-btn-outline hidden min-h-[44px] items-center gap-2 rounded-lg border-kabut-300 bg-white px-4 text-sm font-semibold text-tinta normal-case no-underline shadow-sm transition-colors duration-150 hover:border-laut-600 hover:bg-laut-50 hover:text-laut-700 hover:no-underline sm:inline-flex">
    <x-ikon n="riwayat" class="h-4 w-4" />
    <span>Riwayat Uji</span>
  </a>
</div>

@unless ($u->lab)
  <div class="d-alert mt-6 border border-surya-200 bg-surya-50 text-sm text-surya-700 shadow-sm">
    <x-ikon n="info" class="h-5 w-5 shrink-0" />
    <span>Akun Anda belum ditempatkan di laboratorium mana pun. Hubungi Admin Laboratorium.</span>
  </div>
@endunless

{{-- Baris Kartu Ringkasan Atas --}}
<section class="mt-6" aria-label="Ringkasan beban laboratorium">
  <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
    @foreach ($ringkasanLab as $item)
      <div class="d-card border border-kabut-200 border-t-[3px] {{ $item['aksen'] }} bg-base-100 shadow-[0_4px_14px_rgba(19,35,43,0.08)]">
        <div class="d-card-body justify-between gap-3 p-5">
          <div class="flex items-center justify-between gap-3">
            <span class="text-sm font-semibold text-kabut-600">{{ $item['nama'] }}</span>
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-kabut-200 bg-kabut-50 text-laut-700" aria-hidden="true">
              <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">{!! $item['ikon'] !!}</svg>
            </span>
          </div>
          <div class="num text-3xl font-bold tracking-tight text-tinta">{{ $item['jumlah'] }}</div>
          <p class="text-xs text-kabut-600">{{ $item['ket'] }}</p>
        </div>
      </div>
    @endforeach
  </div>
</section>

{{-- Panel Khusus Penyelia: Daftar LHP Menunggu Paraf --}}
@if ($penyelia)
  <section class="d-card mt-6 border border-kabut-300 bg-base-100 shadow-[0_6px_18px_rgba(19,35,43,0.10)] {{ $paraf->isNotEmpty() ? 'ring-1 ring-laut-500' : '' }}" aria-label="Menunggu Paraf Anda">
    <div class="d-card-body p-0">
      <div class="flex items-center justify-between gap-3 border-b border-kabut-200 px-5 py-4">
        <h2 class="text-base font-bold text-tinta">Menunggu Paraf Anda</h2>
        <span class="d-badge d-badge-sm border border-laut-200 bg-laut-50 font-bold text-laut-700 num">{{ $paraf->count() }}</span>
      </div>
      @if ($paraf->isEmpty())
        <p class="px-5 py-6 text-sm text-kabut-600">Tidak ada LHP yang menunggu paraf bidang Anda.</p>
      @else
        <ul class="divide-y divide-kabut-200">
          @foreach ($paraf as $r)
            <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 transition-colors duration-150 hover:bg-kabut-50">
              <div>
                <span class="kode text-sm font-bold text-laut-700">{{ $r->kodeTampil() }}</span>
                <span class="mt-0.5 block text-sm font-medium text-tinta">{{ $r->nama_sampel }}</span>
              </div>
              <a href="{{ route('permohonan.show', $r) }}"
                 class="d-btn d-btn-primary d-btn-sm min-h-[44px] gap-1.5 border-0 bg-laut-600 px-4 text-xs font-semibold text-white normal-case no-underline hover:bg-laut-700 hover:no-underline">
                <x-ikon n="pena" class="h-4 w-4" />
                <span>Periksa &amp; Paraf</span>
              </a>
            </li>
          @endforeach
        </ul>
      @endif
    </div>
  </section>
@endif

{{-- Kartu Antrean Sampel Laboratorium --}}
<section class="d-card mt-6 border border-kabut-300 bg-base-100 shadow-[0_6px_18px_rgba(19,35,43,0.10)]" aria-label="Antrean sampel laboratorium">
  <div class="d-card-body p-0">
    <div class="flex items-center justify-between gap-3 border-b border-kabut-300 bg-white px-5 py-4">
      <div>
        <h2 class="text-base font-bold text-tinta">Sampel di Lab {{ $penyelia ? 'Bidang Anda' : 'Anda' }}</h2>
        <p class="mt-0.5 text-xs text-kabut-600">Batas tiap sampel mengikuti lama uji parameter terpanjangnya.</p>
      </div>
      <span class="d-badge d-badge-sm shrink-0 border border-kabut-300 bg-kabut-100 font-bold text-tinta num">{{ $antrean->count() }}</span>
    </div>

    @if ($antrean->isEmpty())
      <div class="px-6 py-14 text-center">
        <p class="text-base font-bold text-tinta">Antrean kosong</p>
        <p class="mx-auto mt-1.5 max-w-[46ch] text-sm text-kabut-600">
          Sampel masuk otomatis setelah Operator menerbitkan surat tugas. Halaman ini diperbarui sendiri.
        </p>
      </div>
    @else
      {{-- Tampilan Layar Kecil (< 640px): kartu vertikal tanpa scrollbar horizontal --}}
      <ul class="divide-y divide-kabut-200 sm:hidden">
        @foreach ($antrean as $i => $r)
          @php
            $t = $r->tahap->first();
            $isi = $r->parameter->filter->sudahDiisi()->count();
            $balik = $r->pengembalian->last();
          @endphp
          <li class="space-y-3 px-5 py-4">
            <div class="flex items-start justify-between gap-2">
              <div>
                <span class="kode text-sm font-bold text-laut-700">
                  <span class="num text-kabut-600">{{ $i + 1 }}.</span> {{ $r->kodeTampil() }}
                </span>
                @if ($balik)
                  <span class="d-badge d-badge-sm mt-1 block w-fit border border-surya-200 bg-surya-50 text-surya-700">{{ $balik->label() }}</span>
                @endif
              </div>
              @if ($t)
                @php [$nTeks, $nNada] = $t->norma(); @endphp
                <span class="badge-{{ $nNada }}">{{ $nTeks }}</span>
              @endif
            </div>

            <dl class="space-y-1.5 text-xs">
              <div class="flex items-baseline justify-between gap-4">
                <dt class="shrink-0 text-kabut-600">Sampel</dt>
                <dd class="min-w-0 break-words text-right font-medium text-tinta">{{ $r->nama_sampel }} ({{ $r->jumlah_sampel }})</dd>
              </div>
              <div class="flex items-baseline justify-between gap-4">
                <dt class="shrink-0 text-kabut-600">Parameter</dt>
                <dd class="num text-right font-semibold text-tinta">{{ $isi }}/{{ $r->parameter->count() }} terisi</dd>
              </div>
              @if ($t)
                <div class="flex items-baseline justify-between gap-4">
                  <dt class="shrink-0 text-kabut-600">Batas Norma</dt>
                  <dd class="num text-right text-kabut-600">{{ tanggal($t->batas_at, false) }}</dd>
                </div>
              @endif
              <div class="flex items-baseline justify-between gap-4">
                <dt class="shrink-0 text-kabut-600">Ditangani</dt>
                <dd class="min-w-0 break-words text-right text-tinta">{{ ($t && $t->operator->isNotEmpty()) ? $t->operator->pluck('nama')->join(', ') : 'Belum ada' }}</dd>
              </div>
            </dl>

            <div class="grid grid-cols-2 gap-2.5">
              <a href="{{ route('permohonan.surat-tugas', $r) }}" target="_blank" rel="noopener"
                 class="d-btn d-btn-outline d-btn-sm min-h-[44px] gap-1.5 border-kabut-300 text-tinta normal-case no-underline hover:border-laut-600 hover:bg-laut-50 hover:text-laut-700 hover:no-underline">
                <x-ikon n="berkas" class="h-4 w-4" />
                <span>Surat Tugas</span>
              </a>
              <a href="{{ route('permohonan.show', $r) }}"
                 class="d-btn d-btn-primary d-btn-sm min-h-[44px] gap-1.5 border-0 bg-laut-600 text-white normal-case no-underline hover:bg-laut-700 hover:no-underline">
                <span>Input Hasil</span>
              </a>
            </div>
          </li>
        @endforeach
      </ul>

      {{-- Tampilan Desktop (>= 640px): tabel dengan tautan aksi hanya pada tombol --}}
      <div class="hidden overflow-x-auto sm:block">
        <table class="d-table d-table-sm">
          <thead>
            <tr class="border-b border-kabut-300 bg-kabut-100 text-xs font-semibold text-tinta">
              <th>No.</th>
              <th>Kode Sampel</th>
              <th>Sampel</th>
              <th>Parameter</th>
              <th>Norma Waktu</th>
              <th>Ditangani</th>
              <th class="text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-kabut-200">
            @foreach ($antrean as $i => $r)
              @php
                $t = $r->tahap->first();
                $isi = $r->parameter->filter->sudahDiisi()->count();
                $balik = $r->pengembalian->last();
              @endphp
              <tr class="bg-white transition-colors duration-150 hover:bg-kabut-50">
                <td class="num text-xs text-kabut-600">{{ $i + 1 }}</td>
                <td class="whitespace-nowrap">
                  <span class="kode font-bold text-laut-700">{{ $r->kodeTampil() }}</span>
                  @if ($balik)
                    <span class="d-badge d-badge-sm mt-1 block w-fit border border-surya-200 bg-surya-50 text-surya-700">{{ $balik->label() }}</span>
                  @endif
                </td>
                <td>
                  <span class="text-sm font-medium text-tinta">{{ $r->nama_sampel }}</span>
                  <span class="block text-xs text-kabut-600">{{ $r->jenis_komoditas }} &middot; {{ $r->jumlah_sampel }} sampel</span>
                </td>
                <td class="whitespace-nowrap">
                  <span class="num text-sm font-semibold text-tinta">{{ $isi }}/{{ $r->parameter->count() }}</span>
                  <span class="text-xs text-kabut-600">terisi</span>
                  <span class="block max-w-[200px] truncate text-xs text-kabut-600">{{ $r->parameter->pluck('kode')->filter()->join(', ') }}</span>
                </td>
                <td class="whitespace-nowrap">
                  @if ($t)
                    @php [$nTeks, $nNada] = $t->norma(); @endphp
                    <span class="badge-{{ $nNada }}">{{ $nTeks }}</span>
                    <span class="num mt-1 block text-xs text-kabut-600">Batas {{ tanggal($t->batas_at, false) }}</span>
                  @endif
                </td>
                <td class="min-w-[120px] text-xs text-tinta">
                  @if ($t && $t->operator->isNotEmpty())
                    <span>{{ $t->operator->pluck('nama')->join(', ') }}</span>
                  @else
                    <span class="text-kabut-600">Belum ada</span>
                  @endif
                </td>
                <td class="whitespace-nowrap text-right">
                  <div class="inline-flex items-center justify-end gap-2">
                    <a href="{{ route('permohonan.surat-tugas', $r) }}" target="_blank" rel="noopener"
                       class="d-btn d-btn-outline d-btn-sm min-h-[40px] gap-1.5 border-kabut-300 text-xs font-semibold text-tinta normal-case no-underline hover:border-laut-600 hover:bg-laut-50 hover:text-laut-700 hover:no-underline">
                      <x-ikon n="berkas" class="h-4 w-4" />
                      <span>Surat Tugas</span>
                    </a>
                    <a href="{{ route('permohonan.show', $r) }}"
                       class="d-btn d-btn-primary d-btn-sm min-h-[40px] border-0 bg-laut-600 px-3.5 text-xs font-semibold text-white normal-case no-underline hover:bg-laut-700 hover:no-underline">
                      Input Hasil
                    </a>
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>
</section>

<p class="mt-3 text-xs text-kabut-600">
  Uji dilakukan independen: identitas pemohon, tagihan, dan hasil lab lain tidak ditampilkan kepada petugas lab.
</p>

{{-- Tombol CTA khusus layar kecil agar mudah dijangkau ibu jari --}}
<div class="mt-5 sm:hidden">
  <a href="{{ route('riwayat') }}"
     class="d-btn d-btn-outline min-h-[44px] w-full items-center justify-center gap-2 rounded-lg border-kabut-300 bg-white px-4 text-sm font-semibold text-tinta normal-case no-underline shadow-sm hover:border-laut-600 hover:bg-laut-50 hover:text-laut-700 hover:no-underline">
    <x-ikon n="riwayat" class="h-4 w-4" />
    <span>Riwayat Uji</span>
  </a>
</div>
@endsection
