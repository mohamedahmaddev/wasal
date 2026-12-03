@extends('layouts.app', ['title' => __('البلاغات').' - '.__('الأدمن')])

@section('content')
<div class="space-y-4">
    <h1 class="text-2xl font-bold text-gray-800">{{ __('البلاغات') }}</h1>

    @forelse($reports as $report)
        <div class="bg-white rounded-2xl shadow p-4 {{ $report->reviewed_at ? 'opacity-60' : '' }}">
            <div class="text-sm text-gray-800">
                <a href="{{ route('profile.show', $report->reporter) }}" class="font-bold">{{ $report->reporter->name }}</a>
                {{ __('بلّغ عن') }}
                <a href="{{ route('profile.show', $report->reported) }}" class="font-bold">{{ $report->reported->name }}</a>
            </div>
            @if($report->reason)
                <div class="text-sm text-gray-600 mt-1 bg-gray-50 rounded-lg p-2">{{ $report->reason }}</div>
            @endif
            <div class="flex items-center justify-between mt-2">
                <span class="text-xs text-gray-400">{{ $report->created_at->diffForHumans() }}</span>
                @if($report->reviewed_at)
                    <span class="text-xs text-teal-700">✓ {{ __('اتراجع') }}</span>
                @else
                    <form method="POST" action="{{ route('admin.reports.review', $report) }}">
                        @csrf
                        <button class="text-xs bg-teal-50 text-teal-700 rounded-lg px-3 py-1.5">{{ __('علّم كمراجَع') }}</button>
                    </form>
                @endif
            </div>
        </div>
    @empty
        <div class="bg-white rounded-2xl shadow p-8 text-center text-gray-500">{{ __('مفيش بلاغات.') }}</div>
    @endforelse

    {{ $reports->links() }}
</div>
@endsection
