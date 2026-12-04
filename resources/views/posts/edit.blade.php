@extends('layouts.app', ['title' => __('تعديل البوست - وصال')])

@section('content')
<div class="max-w-2xl mx-auto space-y-4">
    <a href="{{ route('posts.show', $post) }}" class="ab"><x-icon name="chev-r" :size="16" style="transform:rotate(180deg)"/>{{ __('رجوع للبوست') }}</a>

    <form method="POST" action="{{ route('posts.update', $post) }}" class="glass p-5 space-y-3">
        @csrf
        @method('PUT')
        <div class="flex items-center gap-3">
            <img src="{{ auth()->user()->avatarUrl() }}" class="w-11 h-11 rounded-full object-cover" alt="">
            <div class="font-bold">{{ __('عدّل البوست') }}</div>
        </div>

        <textarea name="body" rows="5" required data-mentions class="w-full resize-none" style="border-radius:20px">{{ old('body', $post->body) }}</textarea>
        <p class="text-xs muted" style="margin:0">{{ __('اكتب @اسم_المستخدم عشان تذكر حد') }}</p>

        @error('body')
            <p class="text-xs" style="color:#fb7185">{{ $message }}</p>
        @enderror

        <div class="flex items-center gap-2">
            <button class="btn"><x-icon name="check" :size="18"/>{{ __('احفظ التعديل') }}</button>
            <a href="{{ route('posts.show', $post) }}" class="ab">{{ __('إلغاء') }}</a>
        </div>
        <p class="text-xs muted">{{ __('التعديل بيبان على البوست إنه اتعدّل، والتعليقات واللايكات بتفضل زي ما هي.') }}</p>
    </form>
</div>
@endsection
