<?php

namespace App\Filament\Pages;

use App\Models\Content;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

class ContentCalendar extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Content Calendar';

    protected static ?string $title = 'Content Calendar';

    protected string $view = 'filament.pages.content-calendar';

    public string $month = '';

    public string $statusFilter = 'all';

    public string $platformFilter = 'all';

    public function mount(): void
    {
        $this->month = now('Asia/Jakarta')->format('Y-m');
    }

    public function previousMonth(): void
    {
        $this->month = CarbonImmutable::createFromFormat(
            '!Y-m',
            $this->month
        )->subMonth()->format('Y-m');
    }

    public function nextMonth(): void
    {
        $this->month = CarbonImmutable::createFromFormat(
            '!Y-m',
            $this->month
        )->addMonth()->format('Y-m');
    }

    public function currentMonth(): void
    {
        $this->month = now('Asia/Jakarta')->format('Y-m');
    }

    public function getCalendarData(): array
    {
        $start = CarbonImmutable::createFromFormat(
            '!Y-m',
            $this->month
        )->startOfMonth();

        $end = $start->endOfMonth();

        $query = Content::query()
            ->whereBetween('planned_date', [
                $start->toDateString(),
                $end->toDateString(),
            ])
            ->orderBy('planned_date')
            ->orderBy('id');

        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        if ($this->platformFilter !== 'all') {
            $query->whereJsonContains(
                'target_platforms',
                $this->platformFilter
            );
        }

        $contents = $query->get()->groupBy(
            fn (Content $content) => $content->planned_date->format('Y-m-d')
        );

        $firstWeekday = $start->dayOfWeekIso;
        $totalDays = $start->daysInMonth;

        $cells = [];

        for ($i = 1; $i < $firstWeekday; $i++) {
            $cells[] = null;
        }

        for ($day = 1; $day <= $totalDays; $day++) {
            $date = $start->setDay($day);

            $cells[] = [
                'date' => $date->toDateString(),
                'day' => $day,
                'today' => $date->isToday(),
                'contents' => $contents->get(
                    $date->toDateString(),
                    collect()
                ),
            ];
        }

        while (count($cells) % 7 !== 0) {
            $cells[] = null;
        }

        return [
            'title' => $start->locale('id')->translatedFormat('F Y'),
            'cells' => $cells,
        ];
    }

    public function createContentForDate(string $date): void
    {
        $parsed = \Carbon\CarbonImmutable::createFromFormat(
            '!Y-m-d',
            $date
        );

        if (! $parsed || $parsed->format('Y-m-d') !== $date) {
            return;
        }

        $this->redirect(
            \App\Filament\Resources\Contents\ContentResource::getUrl(
                'create',
                ['planned_date' => $date]
            ),
            navigate: true
        );
    }


    public function getUnscheduledContents(): \Illuminate\Database\Eloquent\Collection
    {
        $query = \App\Models\Content::query()
            ->whereNull('planned_date')
            ->orderByDesc('created_at')
            ->limit(20);

        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        if ($this->platformFilter !== 'all') {
            $query->whereJsonContains(
                'target_platforms',
                $this->platformFilter
            );
        }

        return $query->get();
    }

}
