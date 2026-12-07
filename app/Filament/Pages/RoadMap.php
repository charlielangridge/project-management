<?php

namespace App\Filament\Pages;
use BackedEnum;

use App\Models\Epic;
use App\Models\Project;
use Carbon\Carbon;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

class RoadMap extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-calendar';

    protected string $view = 'filament.pages.road-map';

    protected static ?string $slug = 'road-map';

    protected static ?int $navigationSort = 5;

    #[Locked]
    public ?Project $project = null;

    #[Locked]
    public Epic|null $epic = null;

    #[Locked]
    public bool $ticket = false;

    #[Locked]
    public bool $creatingEpic = false;

    protected $listeners = [
        'closeEpicDialog' => 'closeDialog',
        'closeTicketDialog' => 'closeDialog',
        'updateEpic'
    ];

    public static function canAccess(): bool
    {
        return auth()->user()->can('View project');
    }

    public array $data = [];

    protected function getFormStatePath(): string
    {
        return 'data';
    }

    public static function getNavigationLabel(): string
    {
        return __('Road Map');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Management');
    }

    public function mount()
    {
        $p = request()->get('p');
        if ($p && $project = $this->projectQuery()->where('id', $p)->first()) {
            $this->project = $project;
        } else {
            $this->project = $this->projectQuery()->first();
        }
        if ($this->project) {
            $this->form->fill([
                'selectedProject' => $this->project->id
            ]);
        } else {
            $this->form->fill();
        }
    }

    public function getFormSchema(): array
    {
        return [
            Select::make('selectedProject')
                ->placeholder(__('Project'))
                ->disableLabel()
                ->searchable()
                ->extraAttributes([
                    'class' => 'min-w-[16rem]'
                ])
                ->disablePlaceholderSelection()
                ->required()
                ->options(function () {
                    return $this->projectQuery()
                        ->get()
                        ->pluck('name', 'id')
                        ->toArray();
                })
        ];
    }

    public function filter(): void
    {
        if (! $this->project && blank(data_get($this->data, 'selectedProject'))) {
            return;
        }
        $data = $this->form->getState();
        $this->project = $this->projectQuery()->findOrFail($data['selectedProject']);
        $this->dispatch('projectChanged',
            url: route('road-map.data', $this->project),
            start_date: Carbon::parse($this->project->epicsFirstDate)->subYear()->format('Y-m-d'),
            end_date: Carbon::parse($this->project->epicsLastDate)->addYear()->format('Y-m-d'),
            scroll_to: Carbon::parse($this->project->epicsFirstDate)->subDays(5)->format('Y-m-d')
        );
    }

    public function createTicket(): void
    {
        abort_unless($this->project, 404);
        Gate::authorize('view', $this->project);
        Gate::authorize('create', \App\Models\Ticket::class);
        $this->ticket = true;
    }

    public function createEpic(): void
    {
        abort_unless($this->project, 404);
        Gate::authorize('update', $this->project);
        $this->creatingEpic = true;
    }

    public function updateEpic(int $epicId): void
    {
        abort_unless($this->project, 404);
        Gate::authorize('update', $this->project);
        $this->epic = $this->project->epics()->findOrFail($epicId);
    }

    public function closeDialog(bool $refresh): void
    {
        $this->epic = null;
        $this->creatingEpic = false;
        $this->ticket = false;
        if ($refresh) {
            $this->filter();
        }
    }

    private function projectQuery(): Builder
    {
        return Project::forMember(auth()->user());
    }
}
