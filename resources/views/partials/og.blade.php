{{-- Link previews for WhatsApp and the rest: a shared profile or post should
     show who it is and a picture, not just a bare URL. --}}
<meta property="og:site_name" content="{{ __('وصال') }}">
<meta property="og:type" content="{{ $ogType ?? 'website' }}">
<meta property="og:title" content="{{ $ogTitle }}">
<meta property="og:description" content="{{ \Illuminate\Support\Str::limit(trim(strip_tags($ogDescription ?? '')), 160) }}">
@if(!empty($ogImage))<meta property="og:image" content="{{ $ogImage }}">@endif
<meta property="og:url" content="{{ $ogUrl }}">
<meta name="twitter:card" content="{{ empty($ogImage) ? 'summary' : 'summary_large_image' }}">
