{{-- Staff two-column inbox and conversation view with pagination and mobile master-detail --}}
@php
  $filterAktif = ($filter ?? 'semua') === 'belum' ? 'belum' : 'semua';
  $dipilih = (bool) ($threadDipilih ?? false);
  $jmlBelumThread = $belumPer->count();
  $baseQuery = array_filter([
    'cari' => ($cari ?? '') !== '' ? $cari : null,
    'filter' => $filterAktif === 'belum' ? 'belum' : null,
    'page' => $threads->currentPage() > 1 ? $threads->currentPage() : null,
  ]);
@endphp

<div class="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-[320px_minmax(0,1fr)]">
  <aside class="{{ $dipilih ? 'hidden lg:flex' : 'flex' }} d-card max-h-[75vh] flex-col overflow-hidden border border-kabut-300 bg-base-100 shadow-[0_6px_18px_rgba(19,35,43,0.10)]" data-chat-inbox>
    {{-- Search & Filter Header --}}
    <div class="border-b border-kabut-200 bg-white p-3">
      <form method="get" data-chat-search-form>
        @if ($filterAktif === 'belum')
          <input type="hidden" name="filter" value="belum">
        @endif
        <label for="cari-chat" class="sr-only">Cari percakapan</label>
        <div class="relative flex items-center">
          <input id="cari-chat"
                 name="cari"
                 value="{{ $cari ?? '' }}"
                 data-chat-search
                 data-initial="{{ $cari ?? '' }}"
                 class="input pr-9 text-sm"
                 placeholder="Cari nama atau instansi">
          <button type="button"
                  data-chat-search-clear
                  aria-label="Hapus pencarian"
                  title="Hapus pencarian"
                  class="{{ isset($cari) && $cari !== '' ? 'inline-flex' : 'hidden' }} absolute right-2 h-7 w-7 items-center justify-center rounded-md text-kabut-500 transition-colors hover:bg-kabut-100 hover:text-tinta focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
          </button>
        </div>
      </form>

      <div class="mt-2.5 flex items-center gap-1.5" role="tablist" aria-label="Filter percakapan">
        <a href="{{ route('chat', array_filter(['cari' => ($cari ?? '') !== '' ? $cari : null])) }}"
           class="inline-flex min-h-[34px] flex-1 items-center justify-center rounded-lg px-2.5 text-xs font-semibold no-underline transition-colors hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600 {{ $filterAktif === 'semua' ? 'bg-laut-600 text-white' : 'bg-kabut-100 text-kabut-700 hover:bg-kabut-200' }}">
          Semua
        </a>
        <a href="{{ route('chat', array_filter(['cari' => ($cari ?? '') !== '' ? $cari : null, 'filter' => 'belum'])) }}"
           class="inline-flex min-h-[34px] flex-1 items-center justify-center gap-1.5 rounded-lg px-2.5 text-xs font-semibold no-underline transition-colors hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600 {{ $filterAktif === 'belum' ? 'bg-laut-600 text-white' : 'bg-kabut-100 text-kabut-700 hover:bg-kabut-200' }}">
          <span>Belum dibaca</span>
          @if ($jmlBelumThread > 0)
            <span class="num rounded-full px-1.5 py-0.5 text-[10px] font-bold leading-none {{ $filterAktif === 'belum' ? 'bg-white/20 text-white' : 'bg-karang-600 text-white' }}">{{ $jmlBelumThread }}</span>
          @endif
        </a>
      </div>
    </div>

    {{-- Thread List --}}
    <ul class="flex-1 divide-y divide-kabut-100 overflow-y-auto">
      @forelse ($threads as $t)
        @php $n = (int) ($belumPer[$t->id] ?? 0); $aktif = $thread && $thread->id === $t->id; @endphp
        <li>
          <a href="{{ route('chat', ['t' => $t->id] + $baseQuery) }}"
             class="block px-4 py-3 text-tinta no-underline transition-colors hover:bg-kabut-50 hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-laut-600 {{ $aktif ? 'bg-laut-50' : '' }}"
             @if($aktif) aria-current="true" @endif>
            <span class="flex items-center justify-between gap-2">
              <span class="flex min-w-0 items-center gap-2">
                <span class="h-2 w-2 shrink-0 rounded-full {{ $t->pengguna?->online() ? 'bg-lamun-500' : 'bg-kabut-300' }}"></span>
                <span class="truncate text-sm font-semibold">{{ $t->pengguna?->nama }}</span>
              </span>
              @if ($n)<span class="num shrink-0 rounded-full bg-karang-600 px-2 py-0.5 text-2xs font-bold text-white">{{ $n }}</span>@endif
            </span>
            <span class="block truncate text-xs text-kabut-500">{{ $t->pengguna?->instansi }}</span>
            <span class="mt-0.5 block truncate text-xs {{ $n ? 'font-semibold text-tinta' : 'text-kabut-500' }}">{{ $t->pesanTerakhir?->body }}</span>
          </a>
        </li>
      @empty
        <li class="px-4 py-10 text-center text-sm text-kabut-500">
          @if ($filterAktif === 'belum')
            Tidak ada pesan yang belum dibaca.
          @else
            Belum ada percakapan{{ isset($cari) && $cari !== '' ? ' yang cocok' : '' }}.
          @endif
        </li>
      @endforelse
    </ul>

    {{-- Compact Sidebar Pagination --}}
    @if ($threads->hasPages())
      <nav class="flex items-center justify-between gap-2 border-t border-kabut-200 bg-white px-3 py-2.5" aria-label="Navigasi halaman percakapan">
        <span class="num text-xs text-kabut-600">
          Hal. <strong class="text-tinta">{{ $threads->currentPage() }}</strong> / {{ $threads->lastPage() }}
          <span class="text-kabut-400">·</span> {{ $threads->total() }}
        </span>
        <div class="flex items-center gap-1.5">
          @if ($threads->onFirstPage())
            <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-kabut-200 bg-kabut-50 text-kabut-300" aria-disabled="true">
              <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
            </span>
          @else
            <a href="{{ $threads->previousPageUrl() }}"
               aria-label="Halaman sebelumnya"
               class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-kabut-300 bg-white text-tinta no-underline transition-colors hover:bg-kabut-50 hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600">
              <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
            </a>
          @endif

          @if ($threads->hasMorePages())
            <a href="{{ $threads->nextPageUrl() }}"
               aria-label="Halaman berikutnya"
               class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-kabut-300 bg-white text-tinta no-underline transition-colors hover:bg-kabut-50 hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600">
              <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            </a>
          @else
            <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-kabut-200 bg-kabut-50 text-kabut-300" aria-disabled="true">
              <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            </span>
          @endif
        </div>
      </nav>
    @endif
  </aside>

  @if ($thread)
    @php
      $penggunaOnline = (bool) $thread->pengguna?->online();
      $namaDepan = explode(' ', trim((string) $thread->pengguna?->nama))[0] ?: 'Pengguna';
    @endphp
    <section class="{{ $dipilih ? 'flex' : 'hidden lg:flex' }} d-card h-[75vh] min-h-[440px] flex-col overflow-hidden border border-kabut-300 border-t-[3px] border-t-laut-600 bg-base-100 shadow-[0_6px_18px_rgba(19,35,43,0.10)]" data-chat
             data-url-pesan="{{ route('chat.pesan', $thread) }}" data-url-kirim="{{ route('chat.kirim', $thread) }}">
      <header class="flex flex-wrap items-center justify-between gap-3 border-b border-kabut-200 bg-white px-4 py-3.5 sm:px-5">
        <div class="flex min-w-0 flex-1 items-center gap-2.5">
          <a href="{{ route('chat', $baseQuery) }}"
             aria-label="Kembali ke daftar percakapan"
             class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-kabut-200 bg-kabut-50 text-tinta no-underline hover:bg-kabut-100 hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600 lg:hidden">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
          </a>
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <h2 class="truncate text-base font-bold text-tinta">{{ $thread->pengguna?->nama }}</h2>
              <span data-chat-pengguna-online
                    class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs {{ $penggunaOnline ? 'border-lamun-200 bg-lamun-50 font-medium text-tinta' : 'border-kabut-300 bg-kabut-100 font-semibold text-kabut-700' }}">
                <span data-online-dot class="h-2 w-2 shrink-0 rounded-full {{ $penggunaOnline ? 'bg-lamun-500' : 'bg-kabut-400' }}" aria-hidden="true"></span>
                <span data-online-label>{{ $penggunaOnline ? 'Online' : 'Offline' }}</span>
              </span>
            </div>
            @if ($thread->pengguna?->instansi)
              <p class="mt-0.5 truncate text-xs text-kabut-600">{{ $thread->pengguna->instansi }}</p>
            @endif
          </div>
        </div>
        @if ($u->isStaff())
          <a href="{{ route('permohonan.index', ['cari' => $thread->pengguna?->instansi ?: $thread->pengguna?->nama]) }}"
             title="Buka daftar permohonan milik {{ $thread->pengguna?->nama }}"
             class="inline-flex min-h-[40px] shrink-0 items-center rounded-lg px-2 text-xs font-bold text-kabut-700 no-underline transition-colors duration-150 hover:text-laut-700 hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600">
            Lihat Permohonan ({{ $namaDepan }})
          </a>
        @endif
      </header>

      <div class="flex flex-1 items-center justify-center overflow-y-auto bg-kabut-50 px-4 py-4" data-chat-list aria-live="polite" aria-label="Isi percakapan">
        <p class="py-10 text-center text-sm text-kabut-500" data-chat-loading>Memuat percakapan...</p>
        <p class="hidden py-10 text-center text-sm text-kabut-500" data-chat-kosong>Belum ada pesan. Tulis pesan di bawah.</p>
        <div class="hidden py-10 text-center text-sm text-karang-700" data-chat-load-error>
          <p>Gagal memuat percakapan.</p>
          <button type="button" data-chat-retry class="btn-ghost btn-sm mt-2">Coba lagi</button>
        </div>
        <div class="hidden w-full space-y-3" data-chat-messages></div>
      </div>

      <form class="border-t border-kabut-200 bg-white p-3" data-chat-form>
        <div class="mb-2 hidden items-center justify-between gap-2 rounded-lg border border-karang-200 bg-karang-50 px-3 py-2 text-xs text-karang-700" data-chat-error role="alert">
          <span data-chat-error-text></span>
          <button type="button" data-chat-retry-send class="hidden shrink-0 font-semibold underline">Coba lagi</button>
        </div>
        <label for="isi-chat" class="sr-only">Tulis pesan</label>
        <div class="flex items-end gap-2">
          <textarea id="isi-chat" name="isi" rows="1" maxlength="2000" class="block min-h-[44px] w-full flex-1 resize-none rounded-lg border border-kabut-300 bg-white px-3.5 py-2.5 text-sm text-tinta placeholder:text-kabut-400 focus:border-laut-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-laut-600 focus-visible:ring-offset-0" placeholder="Tulis pesan..." required></textarea>
          <button class="btn-primary shrink-0 py-3" data-chat-kirim>
            <span data-icon-send class="inline-flex items-center"><x-ikon n="kirim" class="h-4 w-4" /></span>
            <span data-icon-spin class="hidden h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" aria-hidden="true"></span>
            <span class="hidden sm:inline">Kirim</span>
          </button>
        </div>
      </form>
    </section>
  @else
    <section class="{{ $dipilih ? 'flex' : 'hidden lg:flex' }} d-card min-h-[320px] items-center justify-center border border-kabut-300 bg-base-100 px-6 py-20 text-center shadow-[0_6px_18px_rgba(19,35,43,0.10)]">
      <div><p class="font-semibold text-tinta">Belum ada percakapan</p><p class="mt-1 text-sm text-kabut-500">Pesan dari pengguna jasa akan muncul di sini.</p></div>
    </section>
  @endif
</div>

<section class="panel mt-6">
  <div class="panel-head"><h2>Rekan yang sedang online</h2><span class="text-xs text-kabut-500">Diperbarui otomatis</span></div>
  <ul class="panel-body flex flex-wrap gap-2" data-chat-online data-chat-online-chip>
    @forelse ($online as $o)
      <li class="inline-flex items-center gap-2 rounded-full bg-kabut-100 py-1 pl-1 pr-3 text-xs">
        <span class="grid h-6 w-6 place-items-center rounded-full bg-laut-600 text-2xs font-bold text-white">{{ $o['inisial'] }}</span>
        <span><span class="font-semibold">{{ $o['nama'] }}</span> · {{ $o['jabatan'] }}</span>
      </li>
    @empty
      <li class="text-sm text-kabut-500">Tidak ada.</li>
    @endforelse
  </ul>
</section>
