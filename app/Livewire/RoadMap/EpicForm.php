<?php

namespace App\Livewire\RoadMap;

use App\Models\Epic;
use App\Models\Project;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Grid;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class EpicForm extends Component implements HasForms
{
    use InteractsWithForms;

    #[Locked]
    public Project $project;

    #[Locked]
    public ?Epic $epic = null;

    public array $data = [];

    public function mount(Project $project, ?Epic $epic = null): void
    {
        $this->project = $project;
        $this->epic = $epic;
        $this->hydrate();
        $this->form->fill(['project_id' => $project->id, ...($epic?->attributesToArray() ?? [])]);
    }

    public function hydrate(): void
    {
        Gate::authorize('update', $this->project);
        abort_if($this->epic && $this->epic->project_id !== $this->project->id, 404);
    }

    protected function getFormStatePath(): string
    {
        return 'data';
    }

    public function render()
    {
        return view('livewire.road-map.epic-form');
    }

    protected function getFormSchema(): array
    {
        return [
            Grid::make()
                ->schema([
                    Select::make('project_id')
                        ->label(__('Project'))
                        ->disabled()
                        ->options([$this->project->id => $this->project->name]),

                    Select::make('parent_id')
                        ->label(__('Parent epic'))
                        ->searchable()
                        ->options(fn () => $this->project->epics()
                            ->when($this->epic, fn ($query) => $query->whereKeyNot($this->epic->id))->pluck('name', 'id')),
                ]),

            TextInput::make('name')
                ->label(__('Epic name'))
                ->required()
                ->maxLength(255),

            Grid::make()
                ->schema([
                    DatePicker::make('starts_at')
                        ->label(__('Starts at'))
                        ->required(),

                    DatePicker::make('ends_at')
                        ->label(__('Ends at'))
                        ->required(),
                ]),
        ];
    }

    public function submit(): void
    {
        $data = $this->form->getState();
        unset($data['project_id']);
        if ($this->epic) {
            $this->epic->update($data);
        } else {
            $this->project->epics()->create($data);
        }
        Notification::make()
            ->success()
            ->title(__('Epic successfully saved'))
            ->send();
        $this->cancel(true);
    }

    public function cancel($refresh = false): void
    {
        $this->dispatch('closeEpicDialog', refresh: $refresh);
    }

    public function delete(): void
    {
        abort_unless($this->epic, 404);
        $this->epic->tickets()->where('project_id', $this->project->id)->update(['epic_id' => null]);
        $this->epic->delete();
        $this->dispatch('closeEpicDialog', refresh: true);
    }
}
