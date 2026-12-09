<x-filament-panels::page>
    @php
        $calendar = $this->getCalendarData();
        $days = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
    @endphp

    <style>
        .mitsuri-calendar {
            --mitsuri-maroon: #70263e;
            --mitsuri-gold: #b58e59;
        }

        .mitsuri-calendar .calendar-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 20px;
        }

        .mitsuri-calendar .month-navigation {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .mitsuri-calendar .month-title {
            font-size: 22px;
            font-weight: 700;
            min-width: 190px;
            text-align: center;
        }

        .mitsuri-calendar .calendar-filters {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 20px;
        }

        .mitsuri-calendar .filter-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .mitsuri-calendar .filter-group label {
            font-size: 13px;
            font-weight: 600;
        }

        .mitsuri-calendar .filter-group select {
            min-width: 180px;
            padding: 9px 12px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            background: white;
            color: #111827;
        }

        .mitsuri-calendar .calendar-scroll {
            overflow-x: auto;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
        }

        .mitsuri-calendar .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            min-width: 840px;
        }

        .mitsuri-calendar .weekday {
            padding: 14px 8px;
            text-align: center;
            font-weight: 700;
            font-size: 13px;
            background: #70263e;
            color: white;
        }

        .mitsuri-calendar .calendar-cell {
            min-height: 130px;
            padding: 9px;
            border-right: 1px solid #e5e7eb;
            border-bottom: 1px solid #e5e7eb;
            background: white;
            color: #111827;
        }

        .mitsuri-calendar .calendar-cell.empty {
            background: #f9fafb;
        }

        .mitsuri-calendar .day-number {
            display: inline-flex;
            width: 30px;
            height: 30px;
            justify-content: center;
            align-items: center;
            border-radius: 50%;
            font-weight: 600;
            font-size: 13px;
            margin-bottom: 8px;
        }

        .mitsuri-calendar .day-number.today {
            background: #70263e;
            color: white;
        }

        .mitsuri-calendar .content-item {
            display: block;
            text-decoration: none;
            background: #f9e8ee;
            color: #70263e;
            padding: 8px;
            border-left: 3px solid #70263e;
            border-radius: 5px;
            margin-bottom: 6px;
            font-size: 12px;
            overflow-wrap: anywhere;
        }

        .mitsuri-calendar .content-item:hover {
            background: #f2d4df;
        }

        .mitsuri-calendar .content-title {
            font-weight: 700;
        }

        .mitsuri-calendar .content-status {
            margin-top: 4px;
            font-size: 11px;
            opacity: 0.8;
        }

        .dark .mitsuri-calendar .calendar-cell {
            background: #18181b;
            color: #f4f4f5;
            border-color: #3f3f46;
        }

        .dark .mitsuri-calendar .calendar-cell.empty {
            background: #27272a;
        }

        .dark .mitsuri-calendar .calendar-scroll {
            border-color: #3f3f46;
        }

        .dark .mitsuri-calendar .filter-group select {
            background: #27272a;
            color: white;
            border-color: #52525b;
        }

        @media (max-width: 640px) {
            .mitsuri-calendar .month-title {
                font-size: 17px;
                min-width: 150px;
            }
        }

        .mitsuri-calendar .calendar-day-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 4px;
            margin-bottom: 8px;
        }

        .mitsuri-calendar .content-count {
            font-size: 10px;
            font-weight: 600;
            color: #70263e;
        }

        .mitsuri-calendar .status-draft {
            background: #f3f4f6;
            border-left-color: #6b7280;
            color: #374151;
        }

        .mitsuri-calendar .status-review {
            background: #fef3c7;
            border-left-color: #d97706;
            color: #92400e;
        }

        .mitsuri-calendar .status-approved {
            background: #dbeafe;
            border-left-color: #2563eb;
            color: #1e40af;
        }

        .mitsuri-calendar .status-scheduled {
            background: #ede9fe;
            border-left-color: #7c3aed;
            color: #5b21b6;
        }

        .mitsuri-calendar .status-published {
            background: #dcfce7;
            border-left-color: #16a34a;
            color: #166534;
        }

        .mitsuri-calendar .unscheduled-section {
            margin-top: 24px;
            padding: 18px;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
        }

        .mitsuri-calendar .unscheduled-item {
            display: block;
            padding: 10px 12px;
            margin-top: 8px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            text-decoration: none;
            color: inherit;
        }

        .mitsuri-calendar .unscheduled-item:hover {
            border-color: #70263e;
        }

        .dark .mitsuri-calendar .content-count {
            color: #f4a7be;
        }

    </style>

    <div class="mitsuri-calendar">

        <div class="calendar-toolbar">
            <div class="month-navigation">
                <x-filament::button
                    color="gray"
                    wire:click="previousMonth"
                >
                    &larr;
                </x-filament::button>

                <h2 class="month-title">
                    {{ $calendar['title'] }}
                </h2>

                <x-filament::button
                    color="gray"
                    wire:click="nextMonth"
                >
                    &rarr;
                </x-filament::button>
            </div>

            <x-filament::button
                color="gray"
                wire:click="currentMonth"
            >
                Bulan Ini
            </x-filament::button>
        </div>

        <div class="calendar-filters">
            <div class="filter-group">
                <label for="calendar-status">Status</label>

                <select
                    id="calendar-status"
                    wire:model.live="statusFilter"
                >
                    <option value="all">Semua Status</option>
                    <option value="draft">Draft</option>
                    <option value="review">Review</option>
                    <option value="approved">Approved</option>
                    <option value="scheduled">Scheduled</option>
                    <option value="published">Published</option>
                </select>
            </div>

            <div class="filter-group">
                <label for="calendar-platform">Platform</label>

                <select
                    id="calendar-platform"
                    wire:model.live="platformFilter"
                >
                    <option value="all">Semua Platform</option>
                    <option value="instagram_feed">Instagram Feed</option>
                    <option value="instagram_story">Instagram Story</option>
                    <option value="instagram_reels">Instagram Reels</option>
                    <option value="threads">Threads</option>
                </select>
            </div>
        </div>

        <div class="calendar-scroll">
            <div class="calendar-grid">

                @foreach ($days as $day)
                    <div class="weekday">
                        {{ $day }}
                    </div>
                @endforeach

                @foreach ($calendar['cells'] as $cell)
                    <div class="calendar-cell {{ $cell ? '' : 'empty' }}">
                        @if ($cell)
                            <div class="calendar-day-header">
                                <button
                                    type="button"
                                    class="day-number {{ $cell['today'] ? 'today' : '' }}"
                                    wire:click="createContentForDate('{{ $cell['date'] }}')"
                                    title="Buat konten tanggal {{ $cell['date'] }}"
                                >
                                    {{ $cell['day'] }}
                                </button>

                                @if ($cell['contents']->count() > 0)
                                    <span class="content-count">
                                        {{ $cell['contents']->count() }} konten
                                    </span>
                                @endif
                            </div>

                            @foreach ($cell['contents'] as $content)
                                <a
                                    class="content-item status-{{ $content->status }}"
                                    href="{{ \App\Filament\Resources\Contents\ContentResource::getUrl('edit', ['record' => $content]) }}"
                                >
                                    <div class="content-title">
                                        {{ $content->title }}
                                    </div>

                                    <div class="content-status">
                                        {{ ucfirst($content->status) }}
                                    </div>
                                </a>
                            @endforeach
                        @endif
                    </div>
                @endforeach

            </div>
        </div>


        <div class="unscheduled-section">
            <h3 style="font-size: 17px; font-weight: 700;">
                Konten Belum Dijadwalkan
            </h3>

            <p style="font-size: 12px; margin-top: 4px; opacity: .7;">
                Maksimal 20 konten terbaru tanpa planned_date.
            </p>

            @forelse ($this->getUnscheduledContents() as $content)
                <a
                    class="unscheduled-item"
                    href="{{ \App\Filament\Resources\Contents\ContentResource::getUrl('edit', ['record' => $content]) }}"
                >
                    <strong>{{ $content->title }}</strong>
                    <span style="font-size: 12px; opacity: .7;">
                        — {{ ucfirst($content->status) }}
                    </span>
                </a>
            @empty
                <p style="margin-top: 12px; font-size: 13px;">
                    Tidak ada konten tanpa jadwal.
                </p>
            @endforelse
        </div>

    </div>
</x-filament-panels::page>
