{{-- Link previews for WhatsApp and the rest: a shared page should show what it
     is and a picture, not just a bare URL. Every address here is absolute,
     because the crawlers that read them do not resolve relative paths. --}}
@php
    $ogImageAbsolute = empty($ogImage)
        ? null
        : (\Illuminate\Support\Str::startsWith($ogImage, ['http://', 'https://']) ? $ogImage : url($ogImage));
    $ogDescriptionText = \Illuminate\Support\Str::limit(trim(strip_tags($ogDescription ?? '')), 160);
@endphp
<meta property="og:site_name" content="{{ __('وصال') }}">
<meta property="og:type" content="{{ $ogType ?? 'website' }}">
<meta property="og:title" content="{{ $ogTitle }}">
<meta property="og:description" content="{{ $ogDescriptionText }}">
<meta property="og:url" content="{{ $ogUrl }}">
@if($ogImageAbsolute)
<meta property="og:image" content="{{ $ogImageAbsolute }}">
<meta property="og:image:alt" content="{{ $ogTitle }}">
@if(!empty($ogImageWidth))
<meta property="og:image:width" content="{{ $ogImageWidth }}">
<meta property="og:image:height" content="{{ $ogImageHeight ?? 630 }}">
@endif
@endif
<meta name="twitter:card" content="{{ $ogImageAbsolute ? 'summary_large_image' : 'summary' }}">
<meta name="twitter:title" content="{{ $ogTitle }}">
<meta name="twitter:description" content="{{ $ogDescriptionText }}">
@if($ogImageAbsolute)<meta name="twitter:image" content="{{ $ogImageAbsolute }}">@endif
