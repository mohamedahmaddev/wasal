{{-- Link previews for WhatsApp and the rest: a shared page should show what it
     is and a picture, not just a bare URL. Every address here is absolute,
     because the crawlers that read them do not resolve relative paths. --}}
@php
    // A page without a picture of its own still previews with the site card,
    // so a shared text post or a profile with no avatar is not a bare link.
    $ogCard = public_path('og/wasal-og.png');
    $ogFallback = url('og/wasal-og.png').'?v='.(is_file($ogCard) ? substr(md5_file($ogCard), 0, 8) : '1');

    $ogImageAbsolute = empty($ogImage)
        ? $ogFallback
        : (\Illuminate\Support\Str::startsWith($ogImage, ['http://', 'https://']) ? $ogImage : url($ogImage));
    $ogImageWidth = $ogImageWidth ?? (empty($ogImage) ? 1200 : null);
    $ogImageHeight = $ogImageHeight ?? (empty($ogImage) ? 630 : null);
    $ogDescriptionText = \Illuminate\Support\Str::limit(trim(strip_tags($ogDescription ?? '')), 160);
@endphp
<meta property="og:site_name" content="{{ __('وصال') }}">
<meta property="og:type" content="{{ $ogType ?? 'website' }}">
<meta property="og:title" content="{{ $ogTitle }}">
<meta property="og:description" content="{{ $ogDescriptionText }}">
<meta property="og:url" content="{{ $ogUrl }}">
<meta property="og:image" content="{{ $ogImageAbsolute }}">
<meta property="og:image:alt" content="{{ $ogTitle }}">
@if(!empty($ogImageWidth))
<meta property="og:image:width" content="{{ $ogImageWidth }}">
<meta property="og:image:height" content="{{ $ogImageHeight ?? 630 }}">
@endif
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $ogTitle }}">
<meta name="twitter:description" content="{{ $ogDescriptionText }}">
<meta name="twitter:image" content="{{ $ogImageAbsolute }}">
