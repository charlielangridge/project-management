<?php

namespace App\Filament\Resources\TicketResource\Pages;

use App\Exports\TicketHoursExport;
use App\Filament\Resources\TicketResource;
use App\Models\Activity;
use App\Models\TicketComment;
use App\Models\TicketHour;
use App\Models\TicketSubscriber;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Maatwebsite\Excel\Facades\Excel;

class ViewTicket extends ViewRecord
{

    protected static string $resource = TicketResource::class;

    protected string $view = 'filament.resources.tickets.view';

    public string $tab = 'comments';

    protected $listeners = ['doDeleteComment'];

    #[Locked]
    public ?int $selectedCommentId = null;

    public array $commentData = [];

    public function mount($record): void
    {
        parent::mount($record);
        $this->form->fill();
    }

    public function getHeaderActions(): array
    {
        return [
            Actions\Action::make('toggleSubscribe')
                ->label(
                    fn() => $this->record->subscribers()->where('users.id', auth()->user()->id)->count() ?
                        __('Unsubscribe')
                        : __('Subscribe')
                )
                ->color(
                    fn() => $this->record->subscribers()->where('users.id', auth()->user()->id)->count() ?
                        'danger'
                        : 'success'
                )
                ->icon('heroicon-o-bell')
                ->button()
                ->action(function () {
                    if (
                        $sub = TicketSubscriber::where('user_id', auth()->user()->id)
                            ->where('ticket_id', $this->record->id)
                            ->first()
                    ) {
                        $sub->delete();
                        Notification::make()
                            ->success()
                            ->title(__('You unsubscribed from the ticket'))
                            ->send();
                    } else {
                        TicketSubscriber::create([
                            'user_id' => auth()->user()->id,
                            'ticket_id' => $this->record->id
                        ]);
                        Notification::make()
                            ->success()
                            ->title(__('You subscribed to the ticket'))
                            ->send();
                    }
                    $this->record->refresh();
                }),
            Actions\Action::make('share')
                ->label(__('Share'))
                ->color('gray')
                ->button()
                ->icon('heroicon-o-share')
                ->action(fn() => $this->dispatchBrowserEvent('shareTicket', [
                    'url' => route('filament.admin.resources.tickets.share', $this->record->code)
                ])),
            Actions\EditAction::make(),
            Actions\Action::make('logHours')
                ->label(__('Log time'))
                ->icon('heroicon-o-clock')
                ->color('warning')
                ->modalWidth('sm')
                ->modalHeading(__('Log worked time'))
                ->modalSubheading(__('Use the following form to add your worked time in this ticket.'))
                ->modalButton(__('Log'))
                ->visible(fn() => in_array(
                    auth()->user()->id,
                    [$this->record->owner_id, $this->record->responsible_id]
                ))
                ->form([
                    TextInput::make('time')
                        ->label(__('Time to log'))
                        ->numeric()
                        ->required(),
                    Select::make('activity_id')
                        ->label(__('Activity'))
                        ->searchable()
                        ->live()
                        ->options(function (\Filament\Forms\Get $get, \Filament\Forms\Set $set) {
                            return Activity::all()->pluck('name', 'id')->toArray();
                        }),
                    Textarea::make('comment')
                        ->label(__('Comment'))
                        ->rows(3),
                ])
                ->action(function (Collection $records, array $data): void {
                    $value = $data['time'];
                    $comment = $data['comment'];
                    TicketHour::create([
                        'ticket_id' => $this->record->id,
                        'activity_id' => $data['activity_id'],
                        'user_id' => auth()->user()->id,
                        'value' => $value,
                        'comment' => $comment
                    ]);
                    $this->record->refresh();
                    Notification::make()
                        ->success()
                        ->title(__('Time logged into ticket'))
                        ->send();
                }),
            Actions\ActionGroup::make([
                Actions\Action::make('exportLogHours')
                    ->label(__('Export time logged'))
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('warning')
                    ->visible(
                        fn() => $this->record->watchers->where('id', auth()->user()->id)->count()
                            && $this->record->hours()->count()
                    )
                    ->action(fn() => Excel::download(
                        new TicketHoursExport($this->record),
                        'time_' . str_replace('-', '_', $this->record->code) . '.csv',
                        \Maatwebsite\Excel\Excel::CSV,
                        ['Content-Type' => 'text/csv']
                    )),
            ])
                ->visible(fn() => (in_array(
                        auth()->user()->id,
                        [$this->record->owner_id, $this->record->responsible_id]
                    )) || (
                        $this->record->watchers->where('id', auth()->user()->id)->count()
                        && $this->record->hours()->count()
                    ))
                ->color('gray'),
        ];
    }

    public function selectTab(string $tab): void
    {
        $this->tab = $tab;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->disabled(false)->statePath('commentData')->components([
            RichEditor::make('comment')
                ->fileAttachments(false)
                ->hiddenLabel()
                ->placeholder(__('Type a new comment'))
                ->required()
        ]);
    }

    public function submitComment(): void
    {
        Gate::authorize('view', $this->record);
        $content = Str::sanitizeHtml($this->form->getState()['comment']);
        if ($this->selectedCommentId) {
            $this->editableComment($this->selectedCommentId)->update(['content' => $content]);
        } else {
            $this->record->comments()->create([
                'user_id' => auth()->user()->id,
                'content' => $content,
            ]);
        }
        $this->record->refresh();
        $this->cancelEditComment();
        Notification::make()
            ->success()
            ->title(__('Comment saved'))
            ->send();
    }

    public function canManageComment(TicketComment $comment): bool
    {
        return $comment->user_id === auth()->id()
            || $this->record->project->users()->whereKey(auth()->id())
                ->wherePivot('role', config('system.projects.affectations.roles.can_manage'))->exists();
    }

    private function editableComment(int $id): TicketComment
    {
        Gate::authorize('view', $this->record);
        $comment = $this->record->comments()->findOrFail($id);
        abort_unless($this->canManageComment($comment), 403);

        return $comment;
    }

    public function editComment(int $commentId): void
    {
        $this->form->fill([
            'comment' => Str::sanitizeHtml($this->editableComment($commentId)->content),
        ]);
        $this->selectedCommentId = $commentId;
    }

    public function deleteComment(int $commentId): void
    {
        $this->editableComment($commentId);
        Notification::make()
            ->warning()
            ->title(__('Delete confirmation'))
            ->body(__('Are you sure you want to delete this comment?'))
            ->actions([
                Action::make('confirm')
                    ->label(__('Confirm'))
                    ->color('danger')
                    ->button()
                    ->close()
                    ->dispatch('doDeleteComment', compact('commentId')),
                Action::make('cancel')
                    ->label(__('Cancel'))
                    ->close()
            ])
            ->persistent()
            ->send();
    }

    public function doDeleteComment(int $commentId): void
    {
        $this->editableComment($commentId)->delete();
        $this->record->refresh();
        Notification::make()
            ->success()
            ->title(__('Comment deleted'))
            ->send();
    }

    public function cancelEditComment(): void
    {
        $this->form->fill();
        $this->selectedCommentId = null;
    }
}
