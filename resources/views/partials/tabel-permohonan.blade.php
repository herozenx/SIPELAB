{{--
  Tabel daftar permohonan responsif.
  - Layar kecil (< 640px): daftar kartu vertikal agar tidak memicu pengguliran horizontal.
  - Layar desktop (>= 640px): tabel ringkas dengan tautan detail hanya pada tombol ikon mata.
  Parameter: $rows, $pemohon (bool).
--}}
@php
  $lab = auth()->user()?->isLab();
@endphp

{{-- Tampilan layar kecil (< 640px) --}}
<ul class="divide-y divide-kabut-200 sm:hidden">
  @foreach ($rows as $r)
    <li class="space-y-3 px-5 py-4">
      <div class="flex items-start justify-between gap-2">
        <div>
          <span class="kode text-sm font-bold text-laut-700">{{ $r->kodeTampil() }}</span>
          @if ($r->kode_sampel)
            <span class="block text-xs text-kabut-600">{{ $r->kode }}</span>
          @endif
        </div>
        @unless ($lab)
          <span class="d-badge d-badge-sm whitespace-nowrap border border-lamun-200 bg-lamun-50 font-medium text-lamun-700">
            {{ $r->jenis_bayar->label() }}
          </span>
        @endunless
      </div>

      <dl class="space-y-1.5 text-xs">
        <div class="flex items-baseline justify-between gap-4">
          <dt class="shrink-0 text-kabut-600">Sampel</dt>
          <dd class="min-w-0 break-words text-right font-medium text-tinta">{{ $r->nama_sampel }} ({{ $r->jumlah_sampel }})</dd>
        </div>
        @if ($pemohon)
          <div class="flex items-baseline justify-between gap-4">
            <dt class="shrink-0 text-kabut-600">Pemohon</dt>
            <dd class="min-w-0 break-words text-right text-tinta">{{ $r->namaPelanggan() }}</dd>
          </div>
        @endif
        <div class="flex items-center justify-between gap-4">
          <dt class="shrink-0 text-kabut-600">Status</dt>
          <dd class="min-w-0"><x-status :p="$r" :solid="true" /></dd>
        </div>
        <div class="flex items-baseline justify-between gap-4">
          <dt class="shrink-0 text-kabut-600">Diajukan Pada</dt>
          <dd class="num shrink-0 text-right text-kabut-600">{{ $r->created_at?->format('d/m/Y') }}</dd>
        </div>
      </dl>

      <a href="{{ route('permohonan.show', $r) }}"
         class="d-btn d-btn-outline d-btn-sm min-h-[44px] w-full gap-1.5 border-kabut-300 text-tinta normal-case no-underline hover:border-laut-600 hover:bg-laut-50 hover:text-laut-700 hover:no-underline">
        <x-ikon n="mata" class="h-4 w-4" />
        Periksa
      </a>
    </li>
  @endforeach
</ul>

{{-- Tampilan desktop (>= 640px) dengan header dan garis pemisah baris yang tegas --}}
<div class="hidden overflow-x-auto sm:block">
  <table class="d-table d-table-sm">
    <thead>
      <tr class="border-b border-kabut-300 bg-kabut-100 text-xs font-semibold text-tinta">
        <th>Kode Permohonan</th>
        <th>Sampel</th>
        @if ($pemohon)<th>Pemohon</th>@endif
        @unless ($lab)<th>Jenis Layanan</th>@endunless
        <th>Status</th>
        <th>Diajukan Pada</th>
        <th class="text-center">Detail</th>
      </tr>
    </thead>
    <tbody class="divide-y divide-kabut-200">
      @foreach ($rows as $r)
        <tr class="bg-white transition-colors duration-150 hover:bg-kabut-50">
          <td class="whitespace-nowrap">
            <span class="kode font-bold text-laut-700">{{ $r->kodeTampil() }}</span>
            @if ($r->kode_sampel)
              <span class="block text-xs text-kabut-600">{{ $r->kode }}</span>
            @endif
          </td>
          <td class="min-w-[180px]">
            <span class="text-sm font-medium text-tinta">{{ $r->nama_sampel }}</span>
            <span class="block text-xs text-kabut-600">{{ $r->jenis_komoditas }}, {{ $r->jumlah_sampel }} sampel</span>
          </td>
          @if ($pemohon)
            <td class="whitespace-nowrap text-sm text-tinta">{{ $r->namaPelanggan() }}</td>
          @endif
          @unless ($lab)
            <td>
              <span class="d-badge d-badge-sm whitespace-nowrap border border-lamun-200 bg-lamun-50 font-medium text-lamun-700">
                {{ $r->jenis_bayar->label() }}
              </span>
            </td>
          @endunless
          <td><x-status :p="$r" :solid="true" /></td>
          <td class="num whitespace-nowrap text-xs text-kabut-600" title="{{ tanggal($r->created_at) }}">
            {{ $r->created_at?->format('d/m/Y') }}
          </td>
          <td class="text-center">
            <a href="{{ route('permohonan.show', $r) }}"
               aria-label="Periksa permohonan {{ $r->kodeTampil() }}"
               title="Periksa permohonan"
               class="d-btn d-btn-ghost d-btn-sm min-h-[44px] w-11 px-0 text-kabut-600 no-underline transition-colors duration-150 hover:bg-laut-50 hover:text-laut-700 hover:no-underline">
              <x-ikon n="mata" class="h-4 w-4" />
            </a>
          </td>
        </tr>
      @endforeach
    </tbody>
  </table>
</div>
