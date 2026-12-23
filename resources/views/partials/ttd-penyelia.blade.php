{{-- Tanda tangan penyelia di form disposisi: digambar atau diunggah sekali, lalu ikut otomatis di semua Lembar Disposisi. --}}
@php
  $pemilikTtd = \App\Models\TtdPejabat::pemilik($p, $u);
  $ttdSaya = \App\Models\TtdPejabat::penyelia($pemilikTtd);
  $namaSurat = $p->suratTugas->where('lab_id', $u->lab_id)->last()?->penyelia?->nama;
@endphp
<div class="mt-4">
  <p class="label">Tanda tangan {{ $pemilikTtd->nama }}</p>
  @if ($namaSurat && $namaSurat !== $pemilikTtd->nama)<p class="hint">Surat Tugas sampel ini atas nama {{ $namaSurat }}, jadi tanda tangan {{ $namaSurat }} yang dicetak.</p>@endif
  @if ($ttdSaya)
    <img src="{{ $ttdSaya }}" alt="Tanda tangan {{ $pemilikTtd->nama }}" class="h-20 max-w-full rounded border border-kabut-200 bg-white object-contain p-1">
    <p class="hint">Otomatis dicetak di Lembar Disposisi.</p>
  @endif
  <details class="mt-2" @if (! $ttdSaya || $errors->hasAny(['paraf', 'gambar'])) open @endif>
    <summary class="cursor-pointer text-sm font-semibold text-laut-700">{{ $ttdSaya ? 'Ganti tanda tangan' : 'Tambah tanda tangan' }}</summary>
    <div class="mt-3 space-y-3">
      @include('partials.kotak-ttd', ['id' => 'ttd-penyelia', 'label' => 'Gambar di sini', 'hint' => 'Cukup sekali, berikutnya otomatis.', 'wajib' => false])
      <div>
        <label for="ttd-berkas" class="label">Atau unggah gambar</label>
        <input id="ttd-berkas" type="file" name="gambar" accept="image/png,image/jpeg" class="w-full min-w-0 text-sm">
        @error('gambar')<p class="error">{{ $message }}</p>@enderror
      </div>
    </div>
  </details>
</div>
