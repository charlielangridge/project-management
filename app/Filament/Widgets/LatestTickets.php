<?php

namespace App\Filament\Widgets;

use App\Models\Ticket;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class LatestTickets extends BaseWidget
{
    protected static ?int $sort = 6;
    protected int|string|array $columnSpan = [
        'sm' => 1,
        'md' => 6,
        'lg' => 3
    ];

    public function mount(): void
    {
        self::$heading = __('Latest tickets');
    }

    public static function canView(): bool
    {
        return auth()->user()->can('List tickets');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Ticket::query()
                    ->limit(5)
                    ->visibleTo(auth()->user())
                    ->latest()
            )
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('Ticket'))
                    ->formatStateUsing(fn($record) => new HtmlString('
                        <div class="flex flex-col gap-1">
                            <span class="text-gray-400 font-medium text-xs">
                                ' . e($record->project->name) . '
                            </span>
                            <span>
                                <a href="' . e(route('filament.admin.resources.tickets.share', $record->code))
                        . '" target="_blank" class="text-primary-500 text-sm hover:underline">'
                        . e($record->code)
                        . '</a>
                                <span class="text-sm text-gray-400">|</span> '
                        . e($record->name) . '
                            </span>
                            ' . ($record->responsible ? '
                            <div class="flex items-center gap-3">
                                <div class="flex items-center gap-1 text-xs text-gray-400">'
                            . view('components.user-avatar', ['user' => $record->responsible])
                            . '<span>' . e($record->responsible?->name) . '</span>'
                            . '</div>
                            </div>' : '') . '
                        </div>
                    ')),

                Tables\Columns\TextColumn::make('status.name')
                    ->label(__('Status'))
                    ->formatStateUsing(fn($record) => new HtmlString('
                                <div class="flex items-center gap-2 mt-1">
                                    <span class="filament-tables-color-column relative flex h-6 w-6 rounded-md"
                                        style="background-color: ' . e($record->status->color) . '"
                                        title="' . e($record->status->name) . '"></span>
                                </div>
                            ')),

                Tables\Columns\TextColumn::make('type.name')
                    ->label(__('Type'))
                    ->formatStateUsing(fn($record) => view('components.ticket-type', ['type' => $record->type])),

                Tables\Columns\TextColumn::make('priority.name')
                    ->label(__('Priority'))
                    ->formatStateUsing(fn($record) => new HtmlString('
                                <div class="flex items-center gap-2 mt-1">
                                    <span class="filament-tables-color-column relative flex h-6 w-6 rounded-md"
                                        style="background-color: ' . e($record->priority->color) . '"
                                        title="' . e($record->priority->name) . '"></span>
                                </div>
                            ')),
            ]);
    }
}
