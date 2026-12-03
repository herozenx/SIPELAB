{{--
  Komponen lencana status permohonan.
  Parameter:
  - $p: model Permohonan yang memiliki relasi opsional lhu.
  - $solid: jika bernilai true, menampilkan pil penuh berwarna solid dengan teks putih kapital.
--}}
@props(['p', 'solid' => false])
@php
  $S = \App\Enums\Status::class;
  // Pengguna jasa hanya melihat ringkasan status umum tanpa detail tahapan internal lab.
  $penggunaJasa = auth()->user()?->role === \App\Enums\Role::PenggunaJasa;
  $pelunasan = $p->status->tahapBayar() && $p->relationLoaded('lhu') && $p->lhu?->nomor;
  $teks = $penggunaJasa ? $p->status->labelPengguna() : $p->status->label();
  if ($pelunasan) {
      $teks = 'LHP selesai · '.mb_strtolower($teks);
  }
  $nada = $penggunaJasa && $p->status->tahapLhp() ? 'lab' : $p->status->tone();

  // Pemetaan warna solid kontras tinggi (memenuhi rasio kontras teks putih minimal 4.5:1).
  $kelasSolid = match ($nada) {
      'ok' => 'bg-lamun-700 text-white',
      'info' => 'bg-laut-600 text-white',
      'lab' => 'bg-laut-500 text-white',
      'wait' => 'bg-surya-700 text-white',
      'bad' => 'bg-karang-600 text-white',
      default => 'bg-kabut-600 text-white',
  };
@endphp
@if ($solid)
  <span {{ $attributes->merge(['class' => 'inline-flex items-center whitespace-nowrap rounded-full px-3 py-1 text-[11px] font-bold uppercase tracking-wide '.$kelasSolid]) }}>
    {{ $teks }}
  </span>
@else
  <span {{ $attributes->merge(['class' => 'badge-'.$nada]) }}>{{ $teks }}</span>
@endif
