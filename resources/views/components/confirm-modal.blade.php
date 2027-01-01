{{-- Global DaisyUI confirmation modal shared across authenticated views --}}
<dialog id="sipelab-confirm-modal"
        class="d-modal d-modal-bottom sm:d-modal-middle"
        aria-labelledby="sipelab-confirm-title"
        aria-describedby="sipelab-confirm-body"
        data-confirm-modal>
  <div class="d-modal-box max-w-md rounded-2xl border border-kabut-200 bg-white p-6 shadow-xl">
    <div class="flex items-start gap-4">
      <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-laut-600 text-white"
           data-confirm-icon-wrap
           aria-hidden="true">
        <span data-confirm-icon="primary"><x-ikon n="cek" class="h-5 w-5" /></span>
        <span data-confirm-icon="danger" class="hidden"><x-ikon n="peringatan" class="h-5 w-5" /></span>
        <span data-confirm-icon="ok" class="hidden"><x-ikon n="perisai" class="h-5 w-5" /></span>
      </div>
      <div class="min-w-0 flex-1">
        <h3 id="sipelab-confirm-title" class="text-base font-bold leading-snug text-tinta" data-confirm-title>
          Konfirmasi Tindakan
        </h3>
        <p id="sipelab-confirm-body" class="mt-2 text-sm leading-relaxed text-kabut-600" data-confirm-body></p>
      </div>
    </div>

    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
      <button type="button"
              data-confirm-cancel
              class="d-btn d-btn-ghost h-11 min-h-0 rounded-lg border border-kabut-300 bg-white px-4 text-sm font-semibold text-tinta normal-case hover:border-kabut-400 hover:bg-kabut-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600">
        Batal
      </button>
      <button type="button"
              data-confirm-ok
              class="d-btn h-11 min-h-0 rounded-lg border-0 bg-laut-600 px-4 text-sm font-semibold text-white normal-case hover:bg-laut-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600">
        Lanjutkan
      </button>
    </div>
  </div>

  <form method="dialog" class="d-modal-backdrop bg-tinta/45 backdrop-blur-[1px]">
    <button aria-label="Tutup dialog">tutup</button>
  </form>
</dialog>
