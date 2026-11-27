{{-- The people of a vault drawn around its owner, by the place their names give. --}}
{{-- @var \App\ViewModels\Vaults\ContactGraphViewModel $viewModel --}}
@php
  $vault = $viewModel->vault();
@endphp
<x-shell :title="__('Graph')" wide>
  <x-slot:breadcrumb>
    <x-breadcrumb.vault :vault="$vault" :items="[['label' => __('Graph')]]" />
  </x-slot:breadcrumb>

  <x-slot:sidebar>
    <x-vault.sidebar :user="$viewModel->user()" :vault="$vault" current="contact-graph" />
  </x-slot:sidebar>

  <x-page-header :title="__('Graph')" :description="__('Everybody in this vault around you: first the place their name gives, then the company, school or area, then the people.')" />

  <div
    x-data="contactGraph(@js($viewModel->graph()), @js(['noMatch' => __('No match'), 'position' => __(':current of :total'), 'open' => __('Select to open'), 'contacts' => __('contacts')]))"
    class="flex flex-col gap-3"
  >
    <div class="flex flex-wrap items-center gap-2">
      <label for="contact-graph-search" class="sr-only">{{ __('Find a contact') }}</label>
      <input
        id="contact-graph-search"
        type="search"
        x-model="query"
        @input.debounce.250ms="search()"
        @keydown.enter.prevent="next()"
        @keydown.escape="query = ''; search()"
        placeholder="{{ __('Find a contact') }}"
        class="h-8 w-56 rounded-md border border-hairline bg-input px-2.5 text-sm text-ink focus-ring-field"
      >
      <span class="min-w-24 text-xs text-muted" x-text="status" aria-live="polite"></span>
      <span class="flex-1"></span>
      <x-button.secondary size="small" type="button" @click="expandAll()">{{ __('Expand all') }}</x-button.secondary>
      <x-button.secondary size="small" type="button" @click="collapseAll()">{{ __('Collapse all') }}</x-button.secondary>
      <x-button.secondary size="small" type="button" @click="resetView()">{{ __('Reset view') }}</x-button.secondary>
    </div>

    <p class="text-xs text-muted">
      {{ __('Select a place or a group to open it, and a person to see their page. Scroll to zoom and drag to move.') }}
    </p>

    <div class="relative h-[calc(100vh-15rem)] min-h-96 overflow-hidden rounded-lg border border-hairline bg-card">
      <svg
        x-ref="canvas"
        class="block size-full cursor-grab touch-none select-none active:cursor-grabbing"
        role="group"
        aria-label="{{ __('Graph of the people in this vault') }}"
        @wheel.prevent="zoomAt($event)"
        @pointerdown="startPan($event)"
        @pointermove="pan($event)"
        @pointerup="endPan($event)"
        @pointercancel="endPan($event)"
      >
        <g x-ref="scene"></g>
      </svg>
    </div>
  </div>
</x-shell>
