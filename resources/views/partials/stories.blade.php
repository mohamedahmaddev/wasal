<div class="bg-white rounded-2xl shadow p-4">
    <div class="flex gap-4 overflow-x-auto pb-1">
        <div class="flex flex-col items-center gap-1 shrink-0">
            <form method="POST" action="{{ route('stories.store') }}" enctype="multipart/form-data" id="story-form">
                @csrf
                <label class="cursor-pointer block relative">
                    <img src="{{ auth()->user()->avatarUrl() }}" class="w-16 h-16 rounded-full object-cover border-2 border-dashed border-teal-400" alt="">
                    <span class="absolute bottom-0 end-0 bg-teal-600 text-white rounded-full w-6 h-6 flex items-center justify-center text-lg leading-none">+</span>
                    <input type="file" name="image" accept="image/*" class="hidden" onchange="document.getElementById('story-form').submit()">
                </label>
            </form>
            <span class="text-xs text-gray-500">{{ __('ضيف ستوري') }}</span>
        </div>

        @foreach($stories as $userStories)
            @php($storyUser = $userStories->first()->user)
            @if($storyUser->id !== auth()->id())
                <a href="{{ route('stories.show', $storyUser) }}" class="flex flex-col items-center gap-1 shrink-0">
                    <img src="{{ $storyUser->avatarUrl() }}" class="w-16 h-16 rounded-full object-cover border-4 border-teal-500" alt="">
                    <span class="text-xs text-gray-600 max-w-16 truncate">{{ $storyUser->name }}</span>
                </a>
            @endif
        @endforeach

        @if($stories->has(auth()->id()))
            <a href="{{ route('stories.show', auth()->user()) }}" class="flex flex-col items-center gap-1 shrink-0">
                <img src="{{ auth()->user()->avatarUrl() }}" class="w-16 h-16 rounded-full object-cover border-4 border-teal-500" alt="">
                <span class="text-xs text-gray-600">{{ __('ستوريتك') }}</span>
            </a>
        @endif
    </div>
</div>
