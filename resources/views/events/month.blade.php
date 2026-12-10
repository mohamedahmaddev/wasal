@extends('layouts.app', ['title' => __('تقويم المناسبات - وصال')])

@section('content')
@php
    $prev = $start->copy()->subMonth();
    $next = $start->copy()->addMonth();
    $today = now()->toDateString();
    $monthName = $start->copy()->translatedFormat('F Y');
    $weekdays = [__('سبت'), __('حد'), __('اتنين'), __('تلات'), __('أربع'), __('خميس'), __('جمعة')];
@endphp

<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="clock" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('تقويم المناسبات') }}</h1>
            <p class="text-xs muted">{{ $monthName }}</p>
        </div>
        <a href="{{ route('events.index') }}" class="glass px-3 py-2 text-xs flex items-center gap-1">
            <x-icon name="flag" :size="14"/>{{ __('الليستة') }}
        </a>
    </div>

    <div class="glass p-4">
        <div class="flex items-center justify-between mb-3">
            <a href="{{ route('events.month', ['month' => $prev->format('Y-m')]) }}" class="ib" style="width:34px;height:34px" title="{{ __('الشهر اللي فات') }}" aria-label="{{ __('الشهر اللي فات') }}">
                <x-icon name="chev-r" :size="16"/>
            </a>
            <div class="font-bold text-sm">{{ $monthName }}</div>
            <a href="{{ route('events.month', ['month' => $next->format('Y-m')]) }}" class="ib" style="width:34px;height:34px" title="{{ __('الشهر الجاي') }}" aria-label="{{ __('الشهر الجاي') }}">
                <x-icon name="chev-l" :size="16"/>
            </a>
        </div>

        <div class="grid grid-cols-7 gap-1 text-center" style="font-size:.7rem;color:var(--muted)">
            @foreach($weekdays as $label)
                <div class="py-1">{{ $label }}</div>
            @endforeach
        </div>

        <div class="grid grid-cols-7 gap-1" data-month-grid>
            @for($cursor = $gridStart->copy(); $cursor->lte($gridEnd); $cursor->addDay())
                @php
                    $key = $cursor->toDateString();
                    $count = ($byDay[$key] ?? collect())->count();
                    $inMonth = $cursor->month === $start->month;
                    $isToday = $key === $today;
                    $isPicked = $day === $key;
                @endphp
                @php
                    $cellStyle = 'border-radius:12px;position:relative;'.($inMonth ? '' : 'opacity:.35;')
                        .($isPicked ? 'background:var(--soft);outline:1px solid var(--acc);' : '')
                        .($isToday ? 'box-shadow:inset 0 0 0 1px var(--acc);' : '');
                @endphp
                @if($count)
                    <a href="{{ route('events.month', ['month' => $start->format('Y-m'), 'day' => $key]) }}"
                       class="block text-center py-2"
                       data-day="{{ $key }}"
                       style="{{ $cellStyle }}">
                        <div style="font-size:.8rem;{{ $isToday ? 'color:var(--acc);font-weight:800' : '' }}">{{ $cursor->day }}</div>
                        <div style="font-size:.62rem;color:var(--acc);font-weight:700">{{ $count }}</div>
                    </a>
                @else
                    <div class="block text-center py-2" data-day="{{ $key }}" style="{{ $cellStyle }}">
                        <div style="font-size:.8rem;{{ $isToday ? 'color:var(--acc);font-weight:800' : '' }}">{{ $cursor->day }}</div>
                        <div style="font-size:.62rem">&nbsp;</div>
                    </div>
                @endif
            @endfor
        </div>
    </div>

    @php
        $shown = $day !== '' && $byDay->has($day) ? collect([$day => $byDay[$day]]) : $byDay;
    @endphp

    @forelse($shown as $date => $dayEvents)
        <div class="glass p-4">
            <div class="flex items-center justify-between mb-2">
                <div class="font-bold text-sm">{{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('l j F') }}</div>
                @if($day !== '')
                    <div class="flex items-center gap-3">
                        <a href="{{ route('events.create', ['date' => $day]) }}" class="text-xs flex items-center gap-1" style="color:var(--acc)">
                            <x-icon name="plus" :size="12"/>{{ __('اعمل مناسبة') }}
                        </a>
                        <a href="{{ route('events.month', ['month' => $start->format('Y-m')]) }}" class="text-xs" style="color:var(--muted)">{{ __('كل الشهر') }}</a>
                    </div>
                @endif
            </div>
            <div class="space-y-2">
                @foreach($dayEvents as $event)
                    <a href="{{ route('events.show', $event) }}" class="flex items-center gap-3 p-2 rounded-2xl glass-hover">
                        @if($event->cover)
                            <img src="{{ $event->coverUrl() }}" class="w-12 h-12 rounded-xl object-cover shrink-0" alt="">
                        @else
                            <span class="ib shrink-0" style="width:44px;height:44px"><x-icon name="clock" :size="20"/></span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <div class="font-semibold truncate">{{ $event->title }}</div>
                            <div class="text-xs muted">
                                {{ $event->starts_at->translatedFormat('g:i A') }}
                                @if($event->place) · {{ $event->place }} @endif
                                @if($event->going_count) · {{ __('جاي: :count', ['count' => $event->going_count]) }} @endif
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    @empty
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="clock" :size="26"/></div>
            <div class="font-bold mb-1">{{ __('مفيش مناسبات في الشهر ده.') }}</div>
            <div class="text-sm muted mb-5">{{ __('جرّب الشهر اللي بعده، أو اعمل مناسبة بنفسك.') }}</div>
            <a href="{{ route('events.create') }}" class="btn"><x-icon name="plus" :size="18"/>{{ __('اعمل مناسبة') }}</a>
        </div>
    @endforelse
</div>
@endsection
