<?php

namespace App\Helpers;

use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketPriority;
use App\Models\TicketStatus;
use App\Models\TicketType;
use Filament\Schemas\Components\Grid;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;

trait KanbanScrumHelper
{

    #[Locked]
    public Project $project;

    public $users = [];
    public $types = [];
    public $priorities = [];
    public $includeNotAffectedTickets = false;

    public bool $ticket = false;

    protected function formSchema(): array
    {
        return [
            Grid::make([
                'default' => 2,
                'md' => 6
            ])
                ->schema([
                    Select::make('users')
                        ->label(__('Owners / Responsibles'))
                        ->multiple()
                        ->options(fn () => $this->project->contributors->pluck('name', 'id')),

                    Select::make('types')
                        ->label(__('Ticket types'))
                        ->multiple()
                        ->options(TicketType::all()->pluck('name', 'id')),

                    Select::make('priorities')
                        ->label(__('Ticket priorities'))
                        ->multiple()
                        ->options(TicketPriority::all()->pluck('name', 'id')),

                    Toggle::make('includeNotAffectedTickets')
                        ->label(__('Show only not affected tickets'))
                        ->columnSpan(2),

                    Placeholder::make('search')
                        ->label(new HtmlString('&nbsp;'))
                        ->content(new HtmlString('
                            <button type="button"
                                    wire:click="filter" wire:loading.attr="disabled"
                                    class="bg-primary-500 px-3 py-2 text-white rounded hover:bg-primary-600
                                    disabled:bg-primary-300">
                                ' . __('Filter') . '
                            </button>
                            <button type="button"
                                    wire:click="resetFilters" wire:loading.attr="disabled"
                                    class="ml-2 bg-gray-800 px-3 py-2 text-white rounded hover:bg-gray-900
                                    disabled:bg-gray-300">
                                ' . __('Reset filters') . '
                            </button>
                        ')),
                ]),
        ];
    }

    protected function authorizeBoard(Project $project): void
    {
        Gate::authorize('view', $project);
    }

    public function hydrateKanbanScrumHelper(): void
    {
        $this->authorizeBoard($this->project);
    }

    protected function boardStatuses(Project $project): Builder
    {
        return TicketStatus::query()->where('project_id', $project->status_type === 'custom' ? $project->id : null);
    }

    protected function boardTickets(Project $project): Builder
    {
        return $project->tickets()->getQuery()
            ->when($project->type === 'scrum', function (Builder $query) use ($project) {
                $sprint = $project->currentSprint;

                return $sprint ? $query->where('sprint_id', $sprint->id) : $query->whereRaw('1 = 0');
            });
    }

    public function canSort(): bool
    {
        return Gate::allows('View ticket') && Gate::allows('Update ticket')
            && ! $this->users && ! $this->types && ! $this->priorities && ! $this->includeNotAffectedTickets;
    }

    public function getStatuses(): Collection
    {
        return $this->boardStatuses($this->project)->orderBy('order')
            ->get()
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'title' => $item->name,
                    'color' => $item->color,
                    'add_ticket' => $item->is_default && auth()->user()->can('Create ticket')
                ];
            });
    }

    public function getRecords(): Collection
    {
        $this->authorizeBoard($this->project);
        if (! auth()->user()->can('View ticket')) {
            return collect();
        }
        $query = $this->boardTickets($this->project)
            ->with(['responsible', 'type', 'priority', 'epic', 'relations.relation']);
        if (sizeof($this->users)) {
            $query->where(function ($query) {
                return $query->whereIn('owner_id', $this->users)
                    ->orWhereIn('responsible_id', $this->users);
            });
        }
        if (sizeof($this->types)) {
            $query->whereIn('type_id', $this->types);
        }
        if (sizeof($this->priorities)) {
            $query->whereIn('priority_id', $this->priorities);
        }
        if ($this->includeNotAffectedTickets) {
            $query->whereNull('responsible_id');
        }
        return $query->orderBy('order')->orderBy('id')->get()
            ->map(fn(Ticket $item) => [
                'id' => $item->id,
                'code' => $item->code,
                'title' => $item->name,
                'type' => $item->type,
                'responsible' => $item->responsible,
                'status' => $item->status_id,
                'priority' => $item->priority,
                'epic' => $item->epic?->project_id === $this->project->id ? $item->epic : null,
                'relations' => $item->relations->filter(fn ($link) => $link->relation?->project_id === $this->project->id),
                'totalLoggedHours' => $item->totalLoggedSeconds ? $item->totalLoggedHours : null
            ]);
    }

    public function recordUpdated(int $record, int $newIndex, int $newStatus): void
    {
        abort_unless($this->canSort(), 403);
        abort_if($newIndex < 0, 422);

        DB::transaction(function () use ($record, $newIndex, $newStatus) {
            // Serialize moves even if the destination column is empty.
            $project = Project::query()->lockForUpdate()->findOrFail($this->project->id);
            $this->authorizeBoard($project);
            $ticket = $this->boardTickets($project)->lockForUpdate()->findOrFail($record);
            Gate::authorize('update', $ticket);
            $source = $ticket->status_id;
            $statuses = $this->boardStatuses($project)->whereKey([$source, $newStatus])->pluck('id');
            abort_unless($statuses->contains($source) && $statuses->contains($newStatus), 404);

            $columns = $this->boardTickets($project)->whereIn('status_id', [$source, $newStatus])
                ->whereKeyNot($record)->orderBy('order')->orderBy('id')->lockForUpdate()->get()->groupBy('status_id');
            $columns->getOrPut($newStatus, fn () => collect())->splice($newIndex, 0, [$ticket]);

            foreach ($columns as $status => $tickets) {
                foreach ($tickets->values() as $position => $item) {
                    $item->fill(['status_id' => $status, 'order' => $position]);
                    if ($item->isDirty()) {
                        $item->save();
                    }
                }
            }
        });

        Notification::make()->success()->title(__('Ticket updated'))->send();
    }

    public function filter(): void
    {
        $this->getRecords();
    }

    public function resetFilters(): void
    {
        $this->form->fill();
        $this->filter();
    }

    public function createTicket(): void
    {
        $this->authorizeBoard($this->project);
        Gate::authorize('create', Ticket::class);
        $this->ticket = true;
    }

    public function closeTicketDialog(bool $refresh): void
    {
        $this->ticket = false;
        if ($refresh) {
            $this->filter();
        }
    }

    protected function kanbanHeading(): string|Htmlable
    {
        $heading = '<div class="w-full flex flex-col gap-1">';
        $heading .= '<a href="' . route('filament.admin.pages.board') . '"
                            class="text-primary-500 text-xs font-medium hover:underline">';
        $heading .= __('Back to board');
        $heading .= '</a>';
        $heading .= '<div class="flex flex-col gap-1">';
        $heading .= '<span>' . __('Kanban');
        if ($this->project) {
            $heading .= ' - ' . e($this->project->name) . '</span>';
        } else {
            $heading .= '</span><span class="text-xs text-gray-400">'
                . __('Only default statuses are listed when no projects selected')
                . '</span>';
        }
        $heading .= '</div>';
        $heading .= '</div>';
        return new HtmlString($heading);
    }

    protected function scrumHeading(): string|Htmlable
    {
        $heading = '<div class="w-full flex flex-col gap-1">';
        $heading .= '<a href="' . route('filament.admin.pages.board') . '"
                            class="text-primary-500 text-xs font-medium hover:underline">';
        $heading .= __('Back to board');
        $heading .= '</a>';
        $heading .= '<div class="flex flex-col gap-1">';
        $heading .= '<span>' . __('Scrum');
        if ($this->project) {
            $heading .= ' - ' . e($this->project->name) . '</span>';
        } else {
            $heading .= '</span><span class="text-xs text-gray-400">'
                . __('Only default statuses are listed when no projects selected')
                . '</span>';
        }
        $heading .= '</div>';
        $heading .= '</div>';
        return new HtmlString($heading);
    }

    protected function scrumSubHeading(): string|Htmlable|null
    {
        if ($this->project?->currentSprint) {
            return new HtmlString(
                '<div class="w-full flex flex-col gap-1">'
                . '<div class="w-full flex items-center gap-2">'
                . '<span class="bg-danger-500 px-2 py-1 rounded text-white text-sm">'
                . e($this->project->currentSprint->name)
                . '</span>'
                . '<span class="text-xs text-gray-400">'
                . __('Started at:') . ' ' . $this->project->currentSprint->started_at->format(__('Y-m-d')) . ' - '
                . __('Ends at:') . ' ' . $this->project->currentSprint->ends_at->format(__('Y-m-d')) . ' - '
                . ($this->project->currentSprint->remaining ?
                    (
                        __('Remaining:') . ' ' . $this->project->currentSprint->remaining . ' ' . __('days'))
                    : ''
                )
                . '</span>'
                . '</div>'
                . ($this->project->nextSprint ? '<span class="text-xs text-primary-500 font-medium">'
                    . __('Next sprint:') . ' ' . e($this->project->nextSprint->name) . ' - '
                    . __('Starts at:') . ' ' . $this->project->nextSprint->starts_at->format(__('Y-m-d'))
                    . ' (' . __('in') . ' ' . $this->project->nextSprint->starts_at->diffForHumans() . ')'
                    . '</span>'
                    . '</span>' : '')
                . '</div>'
            );
        } else {
            return null;
        }
    }

}
