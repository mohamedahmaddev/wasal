@if(session('status'))
    <div class="fade-up glass px-4 py-3 mb-4 flex items-center gap-2"><x-icon name="check" :size="18"/>{{ session('status') }}</div>
@endif
@if($errors->any())
    <div class="fade-up glass px-4 py-3 mb-4 max-w-md mx-auto" style="border-color:rgba(244,63,94,.5)">
        @foreach($errors->all() as $error)<div class="flex items-center gap-2 text-sm" style="color:#fb7185"><x-icon name="ban" :size="16"/>{{ $error }}</div>@endforeach
    </div>
@endif
