{{-- Kotak tanda tangan yang digambar dengan mouse atau jari (public/js/app.js, data-paraf). $id, $label, $hint; $wajib = false bila boleh dikosongkan; $ulang = false bila ada beberapa kotak di satu halaman --}}
<div data-paraf>
  <label class="label" for="{{ $id }}">{{ $label }}@if ($wajib ?? true) <span class="text-karang-600" aria-hidden="true">*</span>@endif</label>
  <canvas id="{{ $id }}" width="480" height="160" class="block w-full max-w-sm touch-none rounded-lg border-2 border-dashed border-kabut-300 bg-white" aria-label="Kotak tanda tangan: gambar dengan mouse atau jari"></canvas>
  <input type="hidden" name="paraf" value="{{ ($ulang ?? true) ? old('paraf', $awal ?? '') : '' }}">
  <div class="mt-2 flex items-center gap-3"><button type="button" class="btn-ghost btn-sm" data-paraf-hapus>Hapus</button><span class="hint !mt-0">{{ $hint }}</span></div>
  @if ($ulang ?? true)
    @error('paraf')<p class="error">{{ $message }}</p>@enderror
  @endif
</div>
