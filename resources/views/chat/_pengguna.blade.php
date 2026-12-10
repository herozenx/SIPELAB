{{-- Customer single-column WhatsApp-style chat view --}}
<div class="mt-5">
  <section class="d-card flex h-[74vh] min-h-[460px] flex-col overflow-hidden border border-kabut-300 border-t-[3px] border-t-laut-600 bg-base-100 shadow-[0_6px_18px_rgba(19,35,43,0.10)]"
           data-chat
           data-url-pesan="{{ route('chat.pesan', $thread) }}"
           data-url-kirim="{{ route('chat.kirim', $thread) }}">

    {{-- Card Header with service hours and live officer status --}}
    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-kabut-200 bg-white px-5 py-4">
      <div class="min-w-0">
        <h2 class="text-base font-bold text-tinta">Petugas Balai</h2>
        <p class="mt-0.5 text-xs text-kabut-600">Jam layanan Senin–Jumat, 07.30 - 16.30 WIB</p>
        @php $u = auth()->user(); @endphp
        @if ($wa = wa_link('Halo Balai, saya '.$u->nama.($u->instansi ? ' ('.$u->instansi.')' : '').'. Saya ingin bertanya tentang layanan uji SILANTRO.'))
          <a href="{{ $wa }}" target="_blank" rel="noopener"
             class="mt-1.5 inline-flex items-center gap-1.5 text-xs font-semibold text-laut-700 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600">
            <x-ikon n="chat" class="h-3.5 w-3.5" />Butuh jawaban cepat? Chat WhatsApp Center
          </a>
        @endif
      </div>

      <div data-chat-online-header class="min-w-0 max-w-full">
        @if (count($online) > 0)
          @php
            $tampil = array_slice($online, 0, 3);
            $sisa = array_slice($online, 3);
          @endphp
          <div class="relative flex flex-wrap items-center gap-1.5">
            @foreach ($tampil as $o)
              <span class="inline-flex items-center gap-1.5 rounded-full border border-lamun-200 bg-lamun-50 px-2.5 py-0.5 text-xs font-medium text-tinta"
                    title="{{ $o['nama'] }} · {{ $o['jabatan'] }}">
                <span class="h-2 w-2 shrink-0 rounded-full bg-lamun-500" aria-hidden="true"></span>
                <span class="max-w-[140px] truncate">{{ $o['nama'] }}</span>
              </span>
            @endforeach
            @if (count($sisa) > 0)
              <button type="button"
                      data-online-more-btn
                      aria-haspopup="true"
                      aria-expanded="false"
                      class="inline-flex items-center rounded-full border border-kabut-300 bg-white px-2.5 py-0.5 text-xs font-semibold text-laut-700 transition-colors hover:bg-laut-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600">
                +{{ count($sisa) }} lainnya
              </button>
            @endif
          </div>
        @else
          <div class="flex flex-col items-start gap-1 text-xs sm:items-end">
            <span class="inline-flex items-center gap-1.5 rounded-full border border-kabut-300 bg-kabut-100 px-2.5 py-0.5 font-semibold text-kabut-700">
              <span class="h-2 w-2 rounded-full bg-kabut-400" aria-hidden="true"></span>
              Tidak Ada Admin Online
            </span>
            <span class="text-kabut-600">Pesan tetap tersimpan dan akan dibalas</span>
          </div>
        @endif
      </div>
    </header>

    {{-- Message Timeline Area with Loading, Empty, and Error States --}}
    <div class="flex flex-1 items-center justify-center overflow-y-auto bg-[#F4F7F9] px-4 py-5 sm:px-6"
         data-chat-list
         aria-live="polite"
         aria-label="Isi percakapan">

      {{-- Loading State --}}
      <div class="flex flex-col items-center gap-2.5 text-center text-sm text-kabut-600" data-chat-loading>
        <span class="h-6 w-6 animate-spin rounded-full border-2 border-kabut-300 border-t-laut-600" aria-hidden="true"></span>
        <span>Memuat riwayat percakapan...</span>
      </div>

      {{-- Empty State matching Beranda visual pattern --}}
      <div class="hidden mx-auto max-w-[40ch] px-4 py-8 text-center" data-chat-kosong>
        <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-full border border-kabut-200 bg-kabut-50 text-laut-700" aria-hidden="true">
          <x-ikon n="chat" class="h-5 w-5" />
        </div>
        <h3 class="mt-3 text-base font-bold text-tinta">Belum ada percakapan</h3>
        <p class="mt-1.5 text-sm text-kabut-600">
          Tulis pertanyaan Anda di bawah. Sertakan kode permohonan agar cepat ditangani, dan jangan kirim kata sandi atau data rahasia.
        </p>
      </div>

      {{-- Load Error State --}}
      <div class="hidden mx-auto max-w-[38ch] px-4 py-8 text-center" data-chat-load-error role="alert">
        <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-full border border-karang-200 bg-karang-50 text-karang-600" aria-hidden="true">
          <x-ikon n="peringatan" class="h-5 w-5" />
        </div>
        <h3 class="mt-3 text-base font-bold text-tinta">Gagal memuat percakapan</h3>
        <p class="mt-1 text-sm text-kabut-600">Periksa koneksi Anda lalu coba muat ulang.</p>
        <button type="button"
                data-chat-retry
                class="mt-4 inline-flex min-h-[40px] items-center rounded-lg border border-kabut-300 bg-white px-4 text-xs font-semibold text-tinta transition-colors hover:bg-kabut-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600">
          Coba lagi
        </button>
      </div>

      {{-- Message List Container --}}
      <div class="hidden w-full space-y-3" data-chat-messages></div>
    </div>

    {{-- Composer Footer --}}
    <form class="border-t border-kabut-200 bg-white px-4 py-3 sm:px-5" data-chat-form>
      <div class="mb-2.5 hidden items-center justify-between gap-3 rounded-lg border border-karang-200 bg-karang-50 px-3 py-2 text-xs text-karang-700"
           data-chat-error
           role="alert">
        <span data-chat-error-text class="font-medium"></span>
        <button type="button"
                data-chat-retry-send
                class="hidden shrink-0 rounded-md border border-karang-300 bg-white px-2.5 py-1 text-xs font-semibold text-karang-700 hover:bg-karang-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600">
          Coba lagi
        </button>
      </div>

      <label for="isi-chat" class="sr-only">Tulis pesan</label>
      <div class="flex items-end gap-2.5">
        <textarea id="isi-chat"
                  name="isi"
                  rows="1"
                  maxlength="2000"
                  required
                  placeholder="Tulis pesan..."
                  class="block min-h-[44px] w-full flex-1 resize-none rounded-xl border border-kabut-300 bg-kabut-50/40 px-3.5 py-2.5 text-sm text-tinta placeholder:text-kabut-400 transition-colors focus:border-laut-600 focus:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-laut-600 focus-visible:ring-offset-0"></textarea>

        <button type="submit"
                data-chat-kirim
                aria-label="Kirim pesan"
                class="inline-flex h-[44px] shrink-0 items-center justify-center gap-2 rounded-xl bg-laut-600 px-4 text-sm font-semibold text-white transition-colors hover:bg-laut-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60">
          <span data-icon-send class="inline-flex items-center">
            <x-ikon n="kirim" class="h-4 w-4" />
          </span>
          <span data-icon-spin class="hidden h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" aria-hidden="true"></span>
          <span class="hidden sm:inline">Kirim</span>
        </button>
      </div>
    </form>
  </section>
</div>
