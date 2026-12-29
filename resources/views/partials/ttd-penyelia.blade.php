{{-- Penanda tangan Lembar Disposisi: bebas dipilih, tidak terikat akun yang login. Gambarnya cukup sekali per penyelia, lalu ikut otomatis. --}}
@php
  $T = \App\Models\TtdPejabat::class;
  $pilihanTtd = $T::pilihanPenyelia($p, $u->lab_id);
  $gambarTtd = $pilihanTtd->mapWithKeys(fn ($x) => [$x->id => $T::penyelia($x)]);
  $penandaTtd = (int) old('penanda', $T::penandaDisposisi([$p->id], $u->lab_id)?->id);
@endphp
<div class="mt-4">
  <label for="penanda-ttd" class="label">Penyelia <span class="text-karang-600" aria-hidden="true">*</span></label>
  <select id="penanda-ttd" name="penanda" class="input max-w-sm" required data-reveal-select>
    <option value="">– Pilih penyelia –</option>
    @foreach ($pilihanTtd as $x)<option value="{{ $x->id }}" @selected($penandaTtd === $x->id)>{{ $x->nama }}</option>@endforeach
  </select>
  @error('penanda')<p class="error">{{ $message }}</p>@enderror
  @foreach ($pilihanTtd as $x)
    <div class="mt-3" data-reveal-when="{{ $x->id }}" @if ($penandaTtd !== $x->id) hidden @endif>
      @if ($gambarTtd[$x->id])
        <img src="{{ $gambarTtd[$x->id] }}" alt="Tanda tangan {{ $x->nama }}" class="h-20 max-w-full rounded border border-kabut-200 bg-white object-contain p-1">
        <p class="hint">Otomatis dicetak di Lembar Disposisi.</p>
      @else
        <p class="hint">Tanda tangan {{ $x->nama }} belum ada. Gambar atau unggah di bawah, cukup sekali.</p>
      @endif
    </div>
  @endforeach
  <details class="mt-2" @if (empty($gambarTtd[$penandaTtd]) || $errors->hasAny(['paraf', 'gambar'])) open @endif>
    <summary class="cursor-pointer text-sm font-semibold text-laut-700">Gambar atau unggah tanda tangan</summary>
    <div class="mt-3 space-y-3">
      @include('partials.kotak-ttd', ['id' => 'ttd-penyelia', 'label' => 'Gambar di sini', 'hint' => 'Tersimpan untuk penyelia yang dipilih.', 'wajib' => false])
      <div>
        <label for="ttd-berkas" class="label">Atau unggah gambar</label>
        <input id="ttd-berkas" type="file" name="gambar" accept="image/png,image/jpeg" class="w-full min-w-0 text-sm">
        @error('gambar')<p class="error">{{ $message }}</p>@enderror
      </div>
    </div>
  </details>
</div>
