{{-- Cek data pengguna jasa oleh Admin Lab (Zoom 16 Des): semua isian bisa dibetulkan bila ada salah ketik. --}}
@php
  $isian = [
      'pelanggan' => ['Nama pelanggan', $p->namaPelanggan(), 150, 'Dicetak di LHP'],
      'alamat' => ['Alamat', $p->alamat ?: (string) $p->pemohon?->alamat, 300, 'Dicetak di LHP'],
      'kontak_nama' => ['Personel yang dihubungi', $p->namaKontak(), 100, 'Dicetak di FPPCU dan Bukti Terima'],
      'pelanggan_telepon' => ['Telepon', $p->teleponKontak(), 30, null],
  ];
  $salahData = $errors->hasAny(['pelanggan', 'alamat', 'kontak_nama', 'pelanggan_telepon', 'produk.*', 'keterangan']);
@endphp
<details id="cek-data" class="panel scroll-mt-6" @if(! $p->data_dicek_at || $salahData) open @endif>
  <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-2 px-5 py-4">
    <span class="font-bold">Cek data pengguna jasa</span>
    @if ($p->data_dicek_at)
      <span class="badge-ok">Sudah dicek {{ $p->pengecekData?->nama }}, {{ tanggal($p->data_dicek_at) }}</span>
    @else
      <span class="badge-wait">Belum dicek</span>
    @endif
  </summary>
  <form method="post" action="{{ route('permohonan.cek-data', $p) }}" class="space-y-5 border-t border-kabut-200 px-5 py-5" novalidate data-guard>
    @csrf
    <p class="text-sm text-kabut-600">Periksa semua isian. Betulkan langsung di kotaknya bila ada salah ketik, lalu simpan.</p>
    <div class="grid gap-4 sm:grid-cols-2">
      @foreach ($isian as $k => [$label, $nilai, $maks, $ket])
        <div>
          <label for="cek-{{ $k }}" class="label">{{ $label }}</label>
          <input id="cek-{{ $k }}" name="{{ $k }}" value="{{ old($k, $nilai) }}" maxlength="{{ $maks }}" class="input" @error($k) aria-invalid="true" @enderror>
          @if ($ket)<p class="hint">{{ $ket }}</p>@endif
          @error($k)<p class="error">{{ $message }}</p>@enderror
        </div>
      @endforeach
    </div>
    @foreach ($p->produk as $pr)
      <fieldset class="rounded-lg border border-kabut-200 p-4">
        <legend class="px-1 text-sm font-bold">Sampel{{ $p->produk->count() > 1 ? ' '.$pr->urut : '' }}</legend>
        <div class="grid gap-4 sm:grid-cols-2">
          @foreach (['nama' => ['Nama sampel', 120, 'text'], 'komoditas' => ['Jenis komoditas', 80, 'text'], 'jumlah' => ['Jumlah sampel', 3, 'number'], 'berat' => ['Berat', 30, 'text']] as $k => [$label, $maks, $tipe])
            <div>
              <label for="cek-{{ $pr->id }}-{{ $k }}" class="label">{{ $label }}</label>
              <input id="cek-{{ $pr->id }}-{{ $k }}" type="{{ $tipe }}" name="produk[{{ $pr->id }}][{{ $k }}]" value="{{ old("produk.{$pr->id}.{$k}", $pr->{$k}) }}" maxlength="{{ $maks }}" class="input">
              @error("produk.{$pr->id}.{$k}")<p class="error">{{ $message }}</p>@enderror
            </div>
          @endforeach
        </div>
        <p class="mt-3 text-xs text-kabut-500">Parameter: {!! $p->parameter->where('produk_id', $pr->id)->map(fn ($x) => ilmiah($x->nama).' ×'.$x->jumlah)->join(', ') !!}@if($pr->titikUji()). Titik uji: {{ implode(', ', $pr->titikUji()) }}@endif</p>
      </fieldset>
    @endforeach
    <div>
      <label for="cek-keterangan" class="label">Catatan tambahan dari pengguna jasa</label>
      <textarea id="cek-keterangan" name="keterangan" rows="2" maxlength="1000" class="input">{{ old('keterangan', $p->keterangan) }}</textarea>
    </div>
    @unless ($p->diinputPetugas())
      <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="ke_akun" value="1" @checked(old('ke_akun')) class="mt-0.5 h-4 w-4 accent-laut-600"><span>Betulkan juga di akun pengguna jasa, supaya permohonan berikutnya tidak salah lagi</span></label>
    @endunless
    <button class="btn-primary"><x-ikon n="cek" class="h-4 w-4" />Simpan, data sudah dicek</button>
  </form>
</details>
