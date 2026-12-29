{{-- Single product block in the submission form ($i index or "__i__" template) --}}
@php
  $nilai = $nilai ?? [];
  $dipilih = collect($nilai['parameter'] ?? [])->map(fn ($v) => (int) $v);
  $jumlah = $nilai['jumlah'] ?? 1;
  $id = "produk-{$i}";
@endphp
<section class="d-card op-card border border-kabut-300 bg-base-100 shadow-[0_6px_18px_rgba(19,35,43,0.10)]" data-produk>
  <div class="d-card-body p-0">
    <div class="flex items-center justify-between gap-3 border-b border-kabut-200 bg-white px-5 py-4">
      <h2 class="text-base font-bold text-tinta">Produk <span data-produk-no>{{ is_int($i) ? $i + 1 : '' }}</span></h2>
      {{-- Minimalist ghost button with muted gray default --}}
      <button type="button"
              class="inline-flex min-h-[38px] items-center gap-1.5 rounded-lg px-2.5 text-xs font-semibold text-kabut-600 transition-colors duration-150 hover:bg-karang-50 hover:text-karang-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600 @if(is_int($i) && $i === 0) hidden @endif"
              data-produk-hapus>
        <x-ikon n="hapus" class="h-3.5 w-3.5" />
        <span>Hapus Produk</span>
      </button>
    </div>

    <div class="space-y-5 p-5">
      {{-- Product metadata grid --}}
      <div class="grid gap-4 sm:grid-cols-2">
        <div>
          <label for="{{ $id }}-komoditas" class="label">Jenis Komoditas</label>
          <input id="{{ $id }}-komoditas"
                 name="produk[{{ $i }}][komoditas]"
                 value="{{ $nilai['komoditas'] ?? '' }}"
                 class="input min-h-[46px]"
                 placeholder="Krustasea"
                 required
                 maxlength="80"
                 list="daftar-komoditas"
                 @if(is_int($i) && $errors->has("produk.{$i}.komoditas")) aria-invalid="true" @endif>
          @if (is_int($i))@error("produk.{$i}.komoditas")<p class="error">{{ $message }}</p>@enderror @endif
        </div>
        <div>
          <label for="{{ $id }}-nama" class="label">Nama / Jenis Sampel</label>
          <input id="{{ $id }}-nama"
                 name="produk[{{ $i }}][nama]"
                 value="{{ $nilai['nama'] ?? '' }}"
                 class="input min-h-[46px]"
                 placeholder="Udang beku"
                 required
                 maxlength="120"
                 @if(is_int($i) && $errors->has("produk.{$i}.nama")) aria-invalid="true" @endif>
          @if (is_int($i))@error("produk.{$i}.nama")<p class="error">{{ $message }}</p>@enderror @endif
        </div>
        <div>
          <label for="{{ $id }}-jumlah" class="label">Jumlah Sampel <span class="font-normal text-kabut-600">(kemasan/unit)</span></label>
          <input id="{{ $id }}-jumlah"
                 name="produk[{{ $i }}][jumlah]"
                 type="number"
                 min="1"
                 max="500"
                 value="{{ $jumlah }}"
                 class="input num min-h-[46px]"
                 required
                 data-jumlah>
          @if (is_int($i))@error("produk.{$i}.jumlah")<p class="error">{{ $message }}</p>@enderror @endif
        </div>
        <div>
          <label for="{{ $id }}-berat" class="label">Berat Sampel</label>
          <input id="{{ $id }}-berat"
                 name="produk[{{ $i }}][berat]"
                 value="{{ $nilai['berat'] ?? '' }}"
                 class="input num min-h-[46px]"
                 placeholder="500 g atau 1 kg"
                 required
                 maxlength="30"
                 @if(is_int($i) && $errors->has("produk.{$i}.berat")) aria-invalid="true" @endif>
          @if (is_int($i))@error("produk.{$i}.berat")<p class="error">{{ $message }}</p>@enderror @endif
        </div>
      </div>

      {{-- Titik Uji / Sampling Point seperti di FPPCU (FL/OK/SUB II/8.5.2.a) --}}
      @php $titik = collect($nilai['titik_uji'] ?? [])->map(fn ($v) => (string) $v); @endphp
      <fieldset>
        <legend class="label">Titik Uji <span class="font-normal text-kabut-600">(Sampling Point)</span></legend>
        <div class="flex flex-wrap gap-2">
          @foreach (\App\Models\PermohonanProduk::TITIK_UJI as $t)
            <label class="inline-flex min-h-[40px] cursor-pointer items-center gap-2 rounded-lg border border-kabut-300 bg-white px-3 text-sm font-semibold text-tinta has-[:checked]:border-laut-600 has-[:checked]:bg-laut-50">
              <input type="checkbox" name="produk[{{ $i }}][titik_uji][]" value="{{ $t }}" @checked($titik->contains($t)) class="h-4 w-4 accent-laut-600">
              <span class="num">{{ $t }}</span>
            </label>
          @endforeach
        </div>
        @if (is_int($i))@error("produk.{$i}.titik_uji.*")<p class="error">{{ $message }}</p>@enderror @endif
      </fieldset>

      {{-- Collapsible parameter groups to reduce cognitive load while keeping all inputs in DOM --}}
      <div class="space-y-3 border-t border-kabut-100 pt-5" data-param-group>
        <div>
          <p class="label mb-0">Parameter Uji</p>
          <p class="mt-0.5 text-xs text-kabut-600">Pilih parameter pengujian beserta jumlah pengulangannya.</p>
        </div>
        @if (is_int($i))@error("produk.{$i}.parameter")<p class="error">{{ $message }}</p>@enderror @endif

        @forelse ($parameter as $bidang => $list)
          @php $bukaAwal = $loop->first || $list->contains(fn ($x) => $dipilih->contains($x->id)); @endphp
          <details class="d-collapse d-collapse-arrow rounded-xl border border-kabut-200 bg-kabut-50/40" @if($bukaAwal) open @endif>
            <summary class="d-collapse-title min-h-[44px] px-4 py-3 text-sm font-bold text-tinta">
              <span>{{ $bidang }}</span>
              <span class="ml-2 text-xs font-medium text-kabut-600">({{ $list->count() }} parameter)</span>
            </summary>
            <div class="d-collapse-content px-0 pb-0">
              <ul class="divide-y divide-kabut-200 border-t border-kabut-200 bg-white">
                @foreach ($list as $x)
                  <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 transition-colors duration-150 hover:bg-kabut-50 has-[:checked]:bg-laut-50/60">
                    <label class="flex min-w-0 flex-1 cursor-pointer items-start gap-3">
                      <input type="checkbox"
                             name="produk[{{ $i }}][parameter][]"
                             value="{{ $x->id }}"
                             data-param
                             data-tarif="{{ $x->tarif }}"
                             class="mt-1 h-4 w-4 shrink-0 rounded border-kabut-300 accent-laut-600"
                             @checked($dipilih->contains($x->id))>
                      <span class="min-w-0">
                        <span class="block text-sm font-semibold text-tinta">
                          {{ ilmiah($x->nama) }}@unless($x->akreditasi)<span class="text-kabut-600" title="Belum terakreditasi"> *</span>@endunless
                        </span>
                        <span class="mt-0.5 block text-xs text-kabut-600">
                          {{ $x->kode }} &middot; {{ $x->metode }}{{ $x->lama_uji_hari ? ' · '.$x->lama_uji_hari.' hari kerja' : '' }}
                        </span>
                      </span>
                    </label>
                    <div class="flex w-full items-center justify-between gap-3 pl-7 sm:w-auto sm:justify-end sm:pl-0">
                      <span class="num text-xs font-semibold text-kabut-600">{{ $x->tarif ? rupiah($x->tarif).'/uji' : 'Tarif menyusul' }}</span>
                      <label class="sr-only" for="{{ $id }}-uji-{{ $x->id }}">Jumlah pengujian {{ ilmiah($x->nama) }}</label>
                      <input id="{{ $id }}-uji-{{ $x->id }}"
                             name="produk[{{ $i }}][jumlah_uji][{{ $x->id }}]"
                             type="number"
                             min="1"
                             max="500"
                             value="{{ $nilai['jumlah_uji'][$x->id] ?? 1 }}"
                             class="input num min-h-[40px] w-20 py-1.5 text-center text-sm"
                             data-param-jumlah
                             title="Jumlah pengujian">
                    </div>
                  </li>
                @endforeach
              </ul>
            </div>
          </details>
        @empty
          <p class="text-sm text-kabut-600">Belum ada parameter uji yang aktif. Hubungi petugas Balai.</p>
        @endforelse
      </div>
    </div>
  </div>
</section>
