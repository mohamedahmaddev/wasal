<div class="glass p-4">
    <div class="flex gap-4 overflow-x-auto pb-1">
        <div class="flex flex-col items-center gap-1 shrink-0">
            <form method="POST" action="{{ route('stories.store') }}" enctype="multipart/form-data" id="story-form">
                @csrf
                <label class="cursor-pointer block relative">
                    <span class="add-story"><x-icon name="plus" :size="24"/></span>
                    <input type="file" name="image" accept="image/*" class="hidden" onchange="document.getElementById('story-form').submit()">
                </label>
            </form>
            <span class="text-xs muted">{{ __('ضيف ستوري') }}</span>
        </div>

        @foreach($stories as $userStories)
            @if($userStories->first()->user->id !== auth()->id())
                <a href="{{ route('stories.show', $userStories->first()->user) }}" class="flex flex-col items-center gap-1 shrink-0">
                    <span class="ring-story"><img src="{{ $userStories->first()->user->avatarUrl() }}" class="w-14 h-14 rounded-full object-cover" alt=""></span>
                    <span class="text-xs muted truncate" style="max-width:64px">{{ $userStories->first()->user->name }}</span>
                </a>
            @endif
        @endforeach

        @if($stories->has(auth()->id()))
            <a href="{{ route('stories.show', auth()->user()) }}" class="flex flex-col items-center gap-1 shrink-0">
                <span class="ring-story"><img src="{{ auth()->user()->avatarUrl() }}" class="w-14 h-14 rounded-full object-cover" alt=""></span>
                <span class="text-xs muted">{{ __('ستوريتك') }}</span>
            </a>
        @endif
    </div>
</div>
