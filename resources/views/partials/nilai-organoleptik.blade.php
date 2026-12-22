{{-- Nilai organoleptik: satu baris per panelis, kolom sesuai buku agenda. $x = PermohonanParameter, $p = Permohonan --}}
@php
  $O = \App\Support\Organoleptik::class;
  $lembar = old("lk.{$x->id}", $x->lembar_kerja) ?: [];
  $jenisDipilih = $lembar['jenis'] ?? $O::jenisBawaan($p->bentuk, $p->kemasan);
@endphp
<fieldset class="mt-3">
  <legend class="label">Jenis produk</legend>
  <div class="flex flex-wrap gap-2">
    @foreach ($O::JENIS as $j => [$nama])
      <label class="inline-flex min-h-[36px] cursor-pointer items-center gap-2 rounded-lg border border-kabut-300 bg-white px-3 text-sm font-semibold has-[:checked]:border-laut-600 has-[:checked]:bg-laut-50"><input type="radio" name="lk[{{ $x->id }}][jenis]" value="{{ $j }}" data-reveal="organo-{{ $x->id }}-{{ $j }}" @checked($jenisDipilih === $j) class="accent-laut-600"> {{ $nama }}</label>
    @endforeach
  </div>
</fieldset>
@foreach ($O::JENIS as $j => [$nama, $kolom])
  <div class="am-wrap mt-3" data-reveal-target="organo-{{ $x->id }}-{{ $j }}" data-organo @if($jenisDipilih !== $j) hidden @endif>
    <table class="am">
      <thead><tr><th class="am-kode">Panelis</th>@foreach ($kolom as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
      <tbody>
        @foreach ($x->panelis as $pn)
          <tr>
            <td class="am-kode px-2">{{ $pn['nama'] }}</td>
            @foreach ($kolom as $k => $label)
              <td class="am-c"><input name="lk[{{ $x->id }}][skor][{{ $pn['id'] }}][{{ $k }}]" value="{{ $jenisDipilih === $j ? ($lembar['skor'][$pn['id']][$k] ?? '') : '' }}" class="am-in" inputmode="decimal" maxlength="3" data-kolom="{{ $label }}" aria-label="{{ $label }}, {{ $pn['nama'] }}"></td>
            @endforeach
          </tr>
        @endforeach
        <tr class="am-acuan"><td class="px-2">Rata-rata</td>@foreach ($kolom as $label)<td class="num" data-rata="{{ $label }}"></td>@endforeach</tr>
      </tbody>
    </table>
    <p class="mt-2 text-sm">Hasil di LHP: <span class="font-semibold" data-organo-hasil>–</span></p>
  </div>
@endforeach
<p class="hint">Isi hanya kolom yang dinilai, dengan angka 1 sampai 9. Kolom yang kosong tidak dicetak di LHP.</p>
