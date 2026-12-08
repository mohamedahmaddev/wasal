<details id="pollbox">
    <summary class="ib cursor-pointer" style="width:auto;padding:0 10px;gap:6px" title="{{ __('استطلاع') }}"><x-icon name="chart" :size="18"/><span class="text-xs">{{ __('استطلاع') }}</span></summary>
    <div style="display:flex;flex-direction:column;gap:8px;margin-top:8px">
        @for($option = 1; $option <= 4; $option++)
            <input type="text" name="poll_options[]" maxlength="80" placeholder="{{ $option <= 2 ? __('اختيار :n (مطلوب)', ['n' => $option]) : __('اختيار :n (اختياري)', ['n' => $option]) }}" style="border-radius:14px">
        @endfor
        <label class="text-xs muted" style="display:flex;align-items:center;gap:8px">{{ __('الاستطلاع ينتهي') }}
            <input type="datetime-local" name="poll_ends_at" style="border-radius:12px">
        </label>
    </div>
</details>
