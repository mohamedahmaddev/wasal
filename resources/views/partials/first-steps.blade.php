@php($fs = $firstSteps ?? null)
@if($fs && ! $fs['hidden'] && ! $fs['complete'])
    <div class="glass p-4" id="first-steps">
        <div class="flex items-center justify-between">
            <h2 class="font-bold flex items-center gap-2"><x-icon name="sparkles" :size="18"/>{{ __('خطواتك الأولى') }}</h2>
            <form method="POST" action="{{ route('first-steps.hide') }}">
                @csrf
                <button class="ib" style="width:32px;height:32px" title="{{ __('إخفاء') }}" aria-label="{{ __('إخفاء') }}"><x-icon name="x" :size="16"/></button>
            </form>
        </div>
        <p class="text-xs muted" style="margin:.2rem 0 .6rem">{{ __('خلصت :done من :total. الباقي دقيقتين.', ['done' => $fs['done'], 'total' => $fs['total']]) }}</p>
        <div class="space-y-1">
            @foreach($fs['steps'] as $step)
                <a href="{{ $step['url'] }}" class="flex items-center gap-3 py-1.5" @if($step['done']) aria-disabled="true" @endif>
                    <span class="w-7 h-7 rounded-full flex items-center justify-center shrink-0" style="background:var(--soft);color:{{ $step['done'] ? 'var(--acc)' : 'var(--muted)' }}">
                        <x-icon :name="$step['done'] ? 'check' : $step['icon']" :size="15"/>
                    </span>
                    <span class="flex-1 text-sm {{ $step['done'] ? 'muted' : '' }}" @if($step['done']) style="text-decoration:line-through" @endif>{{ $step['label'] }}</span>
                    @if(! $step['done'] && filled($step['hint']))<span class="text-xs muted">{{ $step['hint'] }}</span>@endif
                </a>
            @endforeach
        </div>
    </div>
@endif
