@extends('layouts.app', ['title' => __('أهلاً بيك - وصال')])

@section('content')
<div class="space-y-5" style="max-width:620px;margin:0 auto">
    <div class="glass p-5">
        <h1 class="font-bold" style="font-size:1.3rem;margin:0 0 .25rem">{{ __('أهلاً بيك يا :name 👋', ['name' => $user->name]) }}</h1>
        <p class="muted text-sm" style="margin:0 0 1rem">{{ __('ظبّط صورتك ونبذة قصيرة، واختار ناس تتابعهم عشان الفيد يبقى فيه حاجة.') }}</p>

        <form method="POST" action="{{ route('welcome.store') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf

            <div class="flex items-center gap-4">
                <img id="avatar-preview" src="{{ $user->avatarUrl() }}" class="rounded-full object-cover" style="width:72px;height:72px" alt="">
                <div>
                    <label class="ib cursor-pointer grad" title="{{ __('صورة البروفايل') }}">
                        <x-icon name="image" :size="18"/>
                        <input type="file" name="avatar" accept="image/*" class="hidden">
                    </label>
                    <p class="text-xs muted" style="margin:.35rem 0 0">{{ __('صورة بسيطة بتخلي الناس تعرفك') }}</p>
                    @error('avatar') <p class="text-xs" style="color:#f87171;margin:.25rem 0 0">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label class="text-sm font-semibold" for="bio">{{ __('نبذة عنك') }}</label>
                <textarea id="bio" name="bio" rows="3" maxlength="160" class="w-full resize-none" style="border-radius:20px" placeholder="{{ __('مثال: مهندس سوفت ويير، بحب القهوة والقراية') }}">{{ old('bio', $user->bio) }}</textarea>
                @error('bio') <p class="text-xs" style="color:#f87171;margin:0">{{ $message }}</p> @enderror
            </div>

            @if($suggestions->count())
                <div>
                    <p class="text-sm font-semibold" style="margin:0 0 .5rem">{{ __('ناس ممكن تعرفهم') }}</p>
                    <div class="space-y-2">
                        @foreach($suggestions as $s)
                            <label class="flex items-center gap-3 cursor-pointer">
                                <input type="checkbox" name="follow[]" value="{{ $s->id }}" checked>
                                <img src="{{ $s->avatarUrl() }}" class="rounded-full object-cover" style="width:40px;height:40px" alt="">
                                <span class="min-w-0">
                                    <span class="text-sm font-semibold" style="display:block">{{ $s->name }}</span>
                                    <span class="text-xs muted" dir="ltr" style="display:block">{{ '@'.$s->username }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="flex items-center gap-3">
                <button class="btn" style="padding:.7rem 1.4rem"><x-icon name="check" :size="18"/>{{ __('يلا نبدأ') }}</button>
                <a href="{{ route('people') }}" class="text-sm font-semibold" style="color:var(--acc)">{{ __('شوف كل الناس') }}</a>
            </div>
        </form>

        <form method="POST" action="{{ route('welcome.skip') }}" style="margin-top:.9rem">
            @csrf
            <button class="text-xs muted" style="background:none;border:0;cursor:pointer;padding:0">{{ __('بعدين، ودّيني للفيد') }}</button>
        </form>
    </div>
</div>

<script>
document.querySelector('input[name="avatar"]').addEventListener('change', function () {
    var file = this.files && this.files[0];
    if (file) document.getElementById('avatar-preview').src = URL.createObjectURL(file);
});
</script>
@endsection
