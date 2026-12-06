<x-filament::page>

    <div class="mx-auto w-full" wire:ignore>
        <details class="w-full bg-white open:bg-gray-200 duration-300">
            <summary
                class="relative w-full bg-inherit px-5 py-3 text-base cursor-pointer text-gray-500">
                {{ __('Filters') }}
            </summary>
            <div class="bg-white px-5 py-3">
                <form>
                    {{ $this->form }}
                </form>
                <p class="mt-2 text-sm text-gray-500">{{ __('Clear filters to move tickets.') }}</p>
            </div>
        </details>
    </div>

    <div class="kanban-container">
        @php($records = $this->getRecords()->groupBy('status'))

        @foreach($this->getStatuses() as $status)
            @include('partials.kanban.status')
        @endforeach

    </div>

</x-filament::page>
