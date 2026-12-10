@props([
  'id',
  'name',
  'label',
  'optional' => false,
  'required' => false,
  'multiple' => false,
  'maxFiles' => 1,
  'maxSize' => 5242880,
  'accept' => '.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png',
  'allowedExt' => 'pdf,jpg,jpeg,png',
  'cta' => 'Pilih berkas',
  'hint' => 'PDF, JPG, atau PNG (maks. 5 MB)',
])

{{-- Reusable cloud drag-and-drop file uploader component --}}
<div data-file-upload>
  <label for="{{ $id }}" class="label">
    {{ $label }}
    @if ($optional)
      <span class="font-normal text-kabut-600">(opsional)</span>
    @endif
  </label>

  <div class="space-y-3 rounded-xl border border-kabut-200 bg-white p-4">
    <div class="hidden items-center justify-between border-b border-kabut-100 pb-2.5 text-xs" data-file-summary>
      <span class="font-bold text-tinta" data-file-count>0 / {{ $maxFiles }} berkas</span>
      <span class="num text-kabut-600" data-file-total>0 KB (maks. 5 MB/berkas)</span>
    </div>

    <ul class="hidden space-y-2.5" data-file-list aria-live="polite"></ul>

    <div class="hidden items-start gap-2.5 rounded-xl border border-karang-200 bg-karang-50 px-3.5 py-3 text-xs font-semibold text-karang-700" data-file-error role="alert">
      <x-ikon n="peringatan" class="mt-0.5 h-4 w-4 shrink-0 text-karang-600" />
      <span data-file-error-text></span>
    </div>

    <label for="{{ $id }}"
           data-dropzone
           tabindex="-1"
           class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-laut-300/80 bg-laut-50/40 px-5 py-6 text-center transition-colors duration-150 hover:border-laut-500 hover:bg-laut-50/80 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600">
      <svg class="h-10 w-10 text-laut-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M12 16V10m0 0-2.5 2.5M12 10l2.5 2.5" />
        <path d="M20 16.58A5 5 0 0 0 18 7h-1.26A8 8 0 1 0 4 15.25" />
      </svg>
      <span class="mt-2 text-sm font-semibold text-laut-700 underline underline-offset-2">{{ $cta }}</span>
      <span class="mt-0.5 text-xs text-kabut-600">atau seret dan lepas di sini</span>
      <span class="mt-1.5 text-[11px] text-kabut-600">{{ $hint }}</span>
    </label>

    <input id="{{ $id }}"
           name="{{ $name }}"
           type="file"
           @if($multiple) multiple @endif
           accept="{{ $accept }}"
           class="sr-only"
           data-max-files="{{ $maxFiles }}"
           data-max-size="{{ $maxSize }}"
           data-allowed-ext="{{ $allowedExt }}"
           @if($required) data-file-required @endif>
  </div>
</div>
