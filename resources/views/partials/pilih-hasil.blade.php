{{-- Hasil Negatif/Positif sebagai pilihan. $name, $nilai, $pilihan, $id (opsional) --}}
<span class="inline-flex flex-wrap gap-1.5" role="radiogroup" aria-label="Hasil" @if(! empty($id)) id="{{ $id }}" @endif>
  @foreach ($pilihan as $o)
    <label class="inline-flex cursor-pointer items-center gap-1.5 whitespace-nowrap rounded-md border border-kabut-300 bg-white px-2 py-1 text-xs font-semibold has-[:checked]:border-laut-600 has-[:checked]:bg-laut-50"><input type="radio" name="{{ $name }}" value="{{ $o }}" @checked(in_array($nilai, [$o, strstr($o, '/', true)], true)) class="accent-laut-600"> {{ $o }}</label>
  @endforeach
</span>
