@props(['field', 'label', 'kind' => 'text'])

@if (config('simrs.dictation.enabled'))
<button type="button" @if ($field !== null) data-dictation-field="{{ $field }}" @endif data-dictation-label="{{ $label }}" data-dictation-kind="{{ $kind }}"
    aria-label="Dikte {{ $label }}" aria-haspopup="dialog" title="Dikte {{ $label }}" x-on:click="openDictation($event)"
    {{ $attributes->class('grid size-6 shrink-0 cursor-pointer place-items-center rounded-md text-teal-700 hover:bg-teal-50 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-teal-600 dark:text-teal-300 dark:hover:bg-teal-950') }}>
    <flux:icon.microphone class="size-3.5" />
</button>
@endif
