{{-- Flash status and dismissible validation error summary --}}
@foreach (['success' => 'cek', 'error' => 'silang', 'warning' => 'info'] as $jenis => $ikon)
  @if (session($jenis) && ! ($jenis === 'success' && ($sembunyikanSuccess ?? false)))
    <div class="alert-{{ $jenis }} mb-5 flex items-start justify-between gap-3" role="{{ $jenis === 'error' ? 'alert' : 'status' }}" data-dismissible-alert>
      <div class="flex min-w-0 items-start gap-2.5">
        <x-ikon :n="$ikon" class="mt-0.5 h-4 w-4 shrink-0" />
        <div class="min-w-0 [overflow-wrap:anywhere]">{{ ilmiah(session($jenis)) }}</div>
      </div>
      <button type="button"
              data-alert-close
              aria-label="Tutup pemberitahuan"
              class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg opacity-75 transition-opacity duration-150 hover:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600">
        <x-ikon n="silang" class="h-4 w-4" />
      </button>
    </div>
  @endif
@endforeach

@if ($errors->any() && ! ($sembunyikanError ?? false))
  <div class="alert-error mb-5 flex items-start justify-between gap-3" role="alert" data-dismissible-alert>
    <div class="flex min-w-0 items-start gap-2.5">
      <x-ikon n="silang" class="mt-0.5 h-4 w-4 shrink-0" />
      <div>
        @if ($errors->count() === 1)
          {{ ilmiah($errors->first()) }}
        @else
          Terdapat <span class="num font-bold">{{ $errors->count() }}</span> isian yang perlu diperbaiki. Periksa kolom bertanda merah di bawah.
        @endif
      </div>
    </div>
    <button type="button"
            data-alert-close
            aria-label="Tutup ringkasan kesalahan"
            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-karang-700 opacity-80 transition-opacity duration-150 hover:bg-karang-100 hover:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-karang-600">
      <x-ikon n="silang" class="h-4 w-4" />
    </button>
  </div>
@endif
