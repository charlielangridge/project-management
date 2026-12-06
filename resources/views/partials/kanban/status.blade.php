@php
    $column = $records->get($status['id'], collect());
    $canSort = $this->canSort();
@endphp
<div class="kanban-statuses" wire:key="column-{{ $status['id'] }}-{{ (int) $canSort }}">
    <div class="status-header"
         style="border-color: {{ $status['color'] }}66;">
        <span>{{ $status['title'] }}</span>
        @if($column->isNotEmpty())
            {{ $column->count() }} {{ __($column->count() > 1 ? 'tickets' : 'ticket') }}
        @endif
    </div>
    <div class="status-container"
         data-status="{{ $status['id'] }}"
         id="status-records-{{ $status['id'] }}"
         @if($canSort)
             wire:sort="recordUpdated"
             wire:sort:group="board"
             wire:sort:group-id="{{ $status['id'] }}"
         @endif
         style="border-color: {{ $status['color'] }}66;">
        @foreach($column as $record)
            @include('partials.kanban.record')
        @endforeach

        @if($status['add_ticket'])
            <a class="create-record hover:cursor-pointer"
               wire:click="createTicket"
               target="_blank">
                <x-heroicon-o-plus class="w-4 h-4" /> {{ __('Create ticket') }}
            </a>

            @if($ticket)
                <!-- Epic modal -->
                <div class="dialog-container">
                    <div class="dialog dialog-xl">
                        <div class="dialog-header">
                            {{ __('Create ticket') }}
                        </div>
                        <div class="dialog-content">
                            @livewire('road-map.issue-form', ['project' => $this->project])
                        </div>
                    </div>
                </div>
            @endif
        @endif
    </div>
</div>
