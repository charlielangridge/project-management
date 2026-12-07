<?php

namespace App\Livewire\RoadMap;

use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketPriority;
use App\Models\TicketStatus;
use App\Models\TicketType;
use Filament\Forms;
use Filament\Schemas;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class IssueForm extends Component implements HasForms
{
    use InteractsWithForms;

    #[Locked]
    public Project $project;

    public array $data = [];

    public function mount(Project $project)
    {
        $this->project = $project;
        $this->authorizeIssueForm();
        $this->form->fill([
            'project_id' => $project->id,
            'owner_id' => auth()->user()->id,
            'status_id' => $this->statuses()->where('is_default', true)->value('id'),
            'type_id' => TicketType::where('is_default', true)->first()?->id,
            'priority_id' => TicketPriority::where('is_default', true)->first()?->id
        ]);
    }

    public function render()
    {
        return view('livewire.road-map.issue-form');
    }

    public function hydrate(): void
    {
        $this->authorizeIssueForm();
    }

    private function authorizeIssueForm(): void
    {
        Gate::authorize('view', $this->project);
        Gate::authorize('create', Ticket::class);
    }

    private function statuses(): Builder
    {
        return TicketStatus::query()->where('project_id', $this->project->status_type === 'custom' ? $this->project->id : null);
    }

    public function form(Schemas\Schema $schema): Schemas\Schema
    {
        return $schema->statePath('data')->components($this->getFormSchema());
    }

    protected function getFormSchema(): array
    {
        return [
            Schemas\Components\Grid::make()
                ->schema([
                    Schemas\Components\Grid::make(4)
                        ->schema([
                            Forms\Components\Select::make('project_id')
                                ->label(__('Project'))
                                ->disabled()
                                ->columnSpan(2)
                                ->options(fn () => [$this->project->id => $this->project->name]),

                            Forms\Components\Select::make('sprint_id')
                                ->label(__('Sprint'))
                                ->searchable()
                                ->live()
                                ->visible(fn () => $this->project->type === 'scrum')
                                ->columnSpan(2)
                                ->options(fn () => $this->project->sprints()->pluck('name', 'id')),

                            Forms\Components\Select::make('epic_id')
                                ->label(__('Epic'))
                                ->searchable()
                                ->live()
                                ->columnSpan(2)
                                ->required()
                                ->visible(fn () => $this->project->type !== 'scrum')
                                ->options(fn () => $this->project->epics()->pluck('name', 'id')),

                            Forms\Components\TextInput::make('name')
                                ->label(__('Ticket name'))
                                ->required()
                                ->columnSpan(4)
                                ->maxLength(255),
                        ]),

                    Forms\Components\Select::make('owner_id')
                        ->label(__('Ticket owner'))
                        ->searchable()
                        ->options(fn () => $this->project->contributors->pluck('name', 'id'))
                        ->required(),

                    Forms\Components\Select::make('responsible_id')
                        ->label(__('Ticket responsible'))
                        ->searchable()
                        ->options(fn () => $this->project->contributors->pluck('name', 'id')),

                    Schemas\Components\Grid::make()
                        ->columns(3)
                        ->columnSpan(2)
                        ->schema([
                            Forms\Components\Select::make('status_id')
                                ->label(__('Ticket status'))
                                ->searchable()
                                ->options(fn () => $this->statuses()->pluck('name', 'id'))
                                ->required(),

                            Forms\Components\Select::make('type_id')
                                ->label(__('Ticket type'))
                                ->searchable()
                                ->options(fn() => TicketType::all()->pluck('name', 'id')->toArray())
                                ->required(),

                            Forms\Components\Select::make('priority_id')
                                ->label(__('Ticket priority'))
                                ->searchable()
                                ->options(fn() => TicketPriority::all()->pluck('name', 'id')->toArray())
                                ->required(),
                        ]),
                ]),

            Forms\Components\RichEditor::make('content')
                ->fileAttachments(false)
                ->label(__('Ticket content'))
                ->required()
                ->columnSpan(2),

            Schemas\Components\Grid::make()
                ->columnSpan(2)
                ->columns(12)
                ->schema([
                    Forms\Components\TextInput::make('estimation')
                        ->label(__('Estimation time'))
                        ->numeric()
                        ->columnSpan(4),
                ]),
        ];
    }

    public function submit(): void
    {
        $data = $this->form->getState();
        $this->project->tickets()->create($data);
        Notification::make()
            ->success()
            ->title(__('Ticket successfully saved'))
            ->send();
        $this->cancel(true);
    }

    public function cancel($refresh = false): void
    {
        $this->dispatch('closeTicketDialog', refresh: $refresh);
    }
}
