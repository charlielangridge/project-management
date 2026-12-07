<?php

namespace App\Filament\Widgets;

use App\Models\User;
use Filament\Widgets\ChartWidget;

class UserTimeLogged extends ChartWidget
{
    protected ?string $heading = 'Chart';
    protected static ?int $sort = 5;
    protected ?string $maxHeight = '300px';
    protected int|string|array $columnSpan = [
        'sm' => 1,
        'md' => 6,
        'lg' => 3
    ];

    public static function canView(): bool
    {
        return auth()->user()->can('List tickets');
    }

    public function getHeading(): string
    {
        return __('Time logged by users');
    }

    public function getType(): string
    {
        return 'bar';
    }

    public function getData(): array
    {
        $visibleHours = fn ($hours) => $hours->whereHas('ticket', fn ($tickets) => $tickets->visibleTo(auth()->user()));
        $users = User::whereHas('hours', $visibleHours)
            ->withSum(['hours' => $visibleHours], 'value')->limit(10)->get();
        return [
            'datasets' => [
                [
                    'label' => __('Total time logged (hours)'),
                    'data' => $users->pluck('hours_sum_value')->toArray(),
                    'backgroundColor' => [
                        'rgba(54, 162, 235, .6)'
                    ],
                    'borderColor' => [
                        'rgba(54, 162, 235, .8)'
                    ],
                ],
            ],
            'labels' => $users->pluck('name')->toArray(),
        ];
    }
}
