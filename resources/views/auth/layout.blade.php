<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — GENIC</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v={{ filemtime(public_path('favicon.png')) }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/storefront.css').'?v='.filemtime(public_path('css/storefront.css')) }}">
</head>
<body>
    <div class="announcement">GOOD CLOTHES. GOOD ENERGY. <span>✳</span> EVERYDAY MENSWEAR</div>
    <header class="site-header">
        <a class="wordmark" href="{{ route('home') }}" aria-label="GENIC home">genic<span>®</span></a>
        <a class="auth-back" href="{{ route('home') }}">BACK TO THE STORE <span aria-hidden="true">↗</span></a>
    </header>
    <main class="auth-page">
        <div class="auth-panel">
            <div class="eyebrow"><span class="dot"></span> THE GENIC COMMUNITY</div>
            <h1>@yield('heading')</h1>
            <p class="auth-intro">@yield('intro')</p>
            @yield('form')
        </div>
    </main>
</body>
</html>
