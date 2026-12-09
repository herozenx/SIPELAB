@extends('layouts.app')
@section('title', $u->isPetugasBalai() ? 'Chat Pengguna' : 'Chat Petugas')
@section('tanpa-poll', '1')
@section('content')
@php $balai = $u->isPetugasBalai(); @endphp

<div class="flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-bold tracking-tight text-tinta">{{ $balai ? 'Chat Pengguna Jasa' : 'Chat Petugas' }}</h1>
    <p class="mt-1 text-sm text-kabut-600">
      @if ($balai)
        Pihak Internal Laboratorium dapat melihat setiap chat yang masuk
      @else
        Tanyakan permohonan, pembayaran, atau hasil uji ke petugas Balai.
      @endif
    </p>
  </div>
</div>

@if ($balai)
  @include('chat._petugas')
@else
  @include('chat._pengguna')
@endif
@endsection

@push('scripts')
  <script src="{{ asset('js/chat-widget.js') }}" defer></script>
@endpush
