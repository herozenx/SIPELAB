{{-- Tanda tangan penyelia di form disposisi, digambar dengan mouse atau jari; dicetak di Lembar Disposisi. --}}
@php $ttdSaya = $p->ttd(\App\Models\TandaTangan::penyelia($u)); @endphp
<div class="mt-4">
  @if ($ttdSaya)
    <p class="label">Tanda tangan Anda di Lembar Disposisi</p>
    <img src="{{ $ttdSaya }}" alt="Tanda tangan {{ $u->nama }}" class="mb-3 h-20 max-w-full rounded border border-kabut-200 bg-white object-contain p-1">
  @endif
  @include('partials.kotak-ttd', ['id' => 'ttd-penyelia', 'label' => $ttdSaya ? 'Ganti tanda tangan' : 'Tanda tangan penyelia', 'hint' => 'Dicetak di Lembar Disposisi.', 'wajib' => false])
</div>
