@extends('layouts.app', ['title' => __('البلاغات').' - '.__('الأدمن')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px;color:#fb7185"><x-icon name="flag" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('البلاغات') }}</h1>
            <p class="text-xs muted">{{ __('البلاغات اللي لسه محتاجة قرار بتيجي الأول.') }}</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="ab">{{ __('لوحة الأدمن') }}</a>
    </div>

    @forelse($reports as $report)
        <article class="glass p-4 space-y-3 {{ $report->reviewed_at ? 'opacity-70' : '' }}" data-report="{{ $report->id }}">
            <div class="flex items-center gap-2 flex-wrap text-sm">
                <a href="{{ route('profile.show', $report->reporter) }}" class="font-bold">{{ $report->reporter->name }}</a>
                <span class="muted">{{ __('بلّغ عن') }}</span>
                <a href="{{ route('profile.show', $report->reported) }}" class="font-bold">{{ $report->reported->name }}</a>
                <span class="text-xs muted" style="margin-inline-start:auto">{{ $report->created_at->diffForHumans() }}</span>
            </div>

            @php $type = $report->targetType(); @endphp
            <div class="flex items-center gap-2 flex-wrap text-xs">
                <span class="ab" style="cursor:default">
                    <x-icon name="{{ $type === 'user' ? 'user' : ($type === 'post' ? 'image' : 'comment') }}" :size="14"/>
                    {{ $type === 'user' ? __('حساب') : ($type === 'post' ? __('بوست') : __('تعليق')) }}
                </span>
                @if($report->categoryLabel())<span class="ab" style="cursor:default;color:#fb7185">{{ $report->categoryLabel() }}</span>@endif
            </div>

            @if($type !== 'user')
                @php
                    $content = $type === 'comment' ? $report->comment : $report->post;
                    $link = $type === 'comment' ? ($report->comment?->post) : $report->post;
                @endphp
                <div class="text-sm" style="border-inline-start:3px solid #fb7185;padding:4px 10px;word-break:break-word">
                    @if($content)
                        {{ \Illuminate\Support\Str::limit($content->body ?: __('(مرفق وسائط أو صوت)'), 200) }}
                        @if($link)<a href="{{ route('posts.show', $link) }}" class="ab mt-2" data-report-target><x-icon name="link" :size="14"/>{{ __('افتح المحتوى') }}</a>@endif
                    @else
                        <span class="muted">{{ __('المحتوى اتمسح.') }}</span>
                        @if($report->snapshot)<div class="mt-1">{{ __('كان مكتوب:') }} {{ $report->snapshot }}</div>@endif
                    @endif
                </div>
            @endif

            @if($report->reason)
                <div class="text-sm" style="background:var(--soft);border-radius:14px;padding:10px 12px;word-break:break-word">{{ $report->reason }}</div>
            @endif

            <div class="flex items-center gap-2 flex-wrap">
                <a href="{{ route('profile.show', $report->reported) }}" class="ab">
                    <x-icon name="user" :size="15"/>{{ __('بروفايل') }}
                </a>
                <form method="POST" action="{{ route('admin.reports.review', $report) }}" data-report-review>
                    @csrf
                    <button class="ab {{ $report->reviewed_at ? '' : 'grad' }}" style="{{ $report->reviewed_at ? '' : 'color:var(--onacc)' }}">
                        @if($report->reviewed_at)
                            <x-icon name="repeat" :size="15"/>{{ __('رجّعه للانتظار') }}
                        @else
                            <x-icon name="check" :size="15"/>{{ __('علّم كمراجَع') }}
                        @endif
                    </button>
                </form>
            </div>
        </article>
    @empty
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="shield" :size="26"/></div>
            <div class="font-bold mb-1">{{ __('مفيش بلاغات.') }}</div>
            <div class="text-sm muted">{{ __('لما حد يبلّغ عن حساب، البلاغ هيظهر هنا.') }}</div>
        </div>
    @endforelse

    {{ $reports->links() }}
</div>
@endsection
