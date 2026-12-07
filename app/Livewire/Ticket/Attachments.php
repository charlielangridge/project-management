<?php

namespace App\Livewire\Ticket;

use App\Models\Ticket;
use Filament\Forms\Components\FileUpload;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Actions\DeleteAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class Attachments extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions, InteractsWithForms, InteractsWithTable;

    #[Locked]
    public Ticket $ticket;

    public array $data = [];

    public function mount(): void
    {
        Gate::authorize('view', $this->ticket);
        $this->form->fill();
    }

    public function hydrate(): void
    {
        Gate::authorize('view', $this->ticket);
    }

    public function render()
    {
        return view('livewire.ticket.attachments');
    }

    protected function getFormStatePath(): string
    {
        return 'data';
    }

    protected function getFormSchema(): array
    {
        return [
            FileUpload::make('attachments')
                ->label(__('Attachments'))
                ->helperText(__('Here you can attach all files needed for this ticket'))
                ->storeFiles(false)
                ->required()
                ->multiple()
                ->previewable(false)
        ];
    }

    public function perform(): void
    {
        Gate::authorize('update', $this->ticket);
        $disk = Ticket::attachmentDisk();
        foreach ($this->form->getState()['attachments'] as $file) {
            abort_unless($file instanceof TemporaryUploadedFile, 422);

            $attachment = $this->ticket->addMediaFromStream($file->readStream())
                ->addCustomHeaders(['visibility' => 'private'])
                ->usingName($file->getClientOriginalName())
                ->usingFileName($file->getClientOriginalName())
                ->toMediaCollection('default', $disk);

            // Media Library only passes custom write options to remote disks.
            if (config("filesystems.disks.{$disk}.driver") === 'local') {
                Storage::disk($disk)->setVisibility($attachment->getPathRelativeToRoot(), 'private');
            }
        }
        $this->form->fill();
        $this->ticket->refresh();
        Notification::make()
            ->success()
            ->title(__('Ticket attachments saved'))
            ->send();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->ticket->media()->where('disk', Ticket::attachmentDisk())->getQuery())
            ->columns([
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->url(fn ($record) => route('tickets.attachments.download', [$this->ticket, $record->uuid]))
                    ->sortable()
                    ->searchable(),

                TextColumn::make('human_readable_size')
                    ->label(__('Size'))
                    ->sortable()
                    ->searchable(),

                TextColumn::make('mime_type')
                    ->label(__('Mime type'))
                    ->sortable()
                    ->searchable(),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->authorize(fn () => Gate::allows('update', $this->ticket))
                    ->action(function ($record) {
                        Gate::authorize('update', $this->ticket);
                        $record->delete();
                        Notification::make()
                            ->success()
                            ->title(__('Ticket attachment deleted'))
                            ->send();
                    })
            ]);
    }
}
