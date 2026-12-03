@extends('layouts.app', ['title' => __('لوحة الأدمن')])

@section('content')
<div class="space-y-6">
    <h1 class="text-2xl font-bold text-gray-800">🛠 {{ __('لوحة الأدمن') }}</h1>

    <div class="flex gap-3 text-sm">
        <a href="{{ route('admin.dashboard') }}" class="bg-teal-700 text-white rounded-lg px-4 py-2 font-bold">{{ __('الإحصائيات') }}</a>
        <a href="{{ route('admin.users') }}" class="bg-white border rounded-lg px-4 py-2 hover:bg-gray-50">{{ __('المستخدمين') }}</a>
        <a href="{{ route('admin.posts') }}" class="bg-white border rounded-lg px-4 py-2 hover:bg-gray-50">{{ __('البوستات') }}</a>
        <a href="{{ route('admin.reports') }}" class="bg-white border rounded-lg px-4 py-2 hover:bg-gray-50">
            {{ __('البلاغات') }}
            @if($stats['reports_pending'] ?? false)
                <span class="bg-red-500 text-white text-xs rounded-full px-1.5">{{ $stats['reports_pending'] }}</span>
            @endif
        </a>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        @foreach([__('المستخدمين') => $stats['users'], __('البوستات') => $stats['posts'], __('التعليقات') => $stats['comments'], __('اللايكات') => $stats['likes'], __('الستوريات') => $stats['stories'], __('الرسايل') => $stats['messages'], __('بلاغات مستنية') => $stats['reports_pending']] as $label => $value)
            <div class="bg-white rounded-2xl shadow p-5 text-center">
                <div class="text-3xl font-bold text-teal-700">{{ $value }}</div>
                <div class="text-sm text-gray-500 mt-1">{{ $label }}</div>
            </div>
        @endforeach
    </div>

    <div class="bg-white rounded-2xl shadow p-5">
        <h2 class="font-bold text-gray-700 mb-3">{{ __('أحدث المستخدمين') }}</h2>
        <div class="divide-y">
            @foreach($latestUsers as $user)
                <div class="py-2 flex items-center justify-between text-sm">
                    <span>{{ $user->name }} <span class="text-gray-400" dir="ltr">{{ '@'.$user->username }}</span></span>
                    <span class="text-gray-400">{{ $user->created_at->diffForHumans() }}</span>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
