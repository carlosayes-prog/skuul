@extends('layouts.print')

@section('title', __('Teacher schedule'))

@section('back_url', route('reports.index'))

@section('content')
    @forelse ($sheets as $sheet)
        @php
            $slots = collect($sheet['days'])
                ->flatMap(fn (array $day): array => array_map(fn (array $lesson): string => $lesson['start'].' – '.$lesson['stop'], $day['lessons']))
                ->unique()
                ->sort()
                ->values();
        @endphp
        <section class="sheet">
            <h1 class="school-name">{{ current_school()->name }}</h1>
            <h2 class="teacher-name">{{ $sheet['teacher']->name }}</h2>
            <p class="sheet-title">{{ __('Weekly schedule') }}</p>

            @if ($sheet['days'] === [])
                <p>{{ __('No lesson in a published timetable') }}</p>
            @else
                <table class="sheet-grid">
                    <thead>
                        <tr>
                            <th>{{ __('Time') }}</th>
                            @foreach ($sheet['days'] as $day)
                                <th>{{ $day['weekday'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($slots as $slot)
                            <tr>
                                <th>{{ $slot }}</th>
                                @foreach ($sheet['days'] as $day)
                                    <td>
                                        @foreach ($day['lessons'] as $lesson)
                                            @if ($lesson['start'].' – '.$lesson['stop'] === $slot)
                                                <strong>{{ $lesson['name'] }}</strong><br>
                                                <span class="muted">{{ $lesson['timetable'] }}</span>
                                            @endif
                                        @endforeach
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @empty
        <p>{{ __('No teacher has a running assignment.') }}</p>
    @endforelse
@endsection

@section('style')
    <style>
        .school-name { font-size: 1.4rem; margin: 0; }
        .teacher-name { font-size: 1.2rem; margin: 0.25rem 0 0; }
        .sheet-title { margin: 0 0 0.75rem; color: #52525b; }
        .sheet { break-after: page; padding-bottom: 1rem; }
        .sheet:last-child { break-after: auto; }
        .sheet-grid { width: 100%; border-collapse: collapse; }
        .sheet-grid th, .sheet-grid td { border: 1px solid #d4d4d8; padding: 0.4rem 0.5rem; text-align: left; vertical-align: top; }
        .sheet-grid thead th { background: #f4f4f5; }
        .muted { color: #52525b; font-size: 0.85em; }
        @page { size: landscape; }
        header { display: none; }
    </style>
@endsection
