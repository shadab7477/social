<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ?? 'Authentication' }} — SocialHubPost</title>

    <!-- Google Fonts (Inter) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.scss', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="auth-canvas d-flex align-items-center justify-content-center py-4 px-2" style="min-height: 100dvh;">
    <div class="container px-2 px-sm-3" style="max-width: 420px;">
        <!-- Logo -->
        <div class="text-center mb-3">
            <a href="{{ route('home') }}" class="d-inline-flex align-items-center gap-2 text-decoration-none">
                <span class="d-inline-flex align-items-center justify-content-center rounded-3" style="width: 38px; height: 38px; font-size: 1.05rem; background: linear-gradient(135deg, #064e3b, #047857); color: #d9f94b; box-shadow: 0 6px 18px rgba(6, 78, 59, 0.45);">
                    <i class="bi bi-layers-half" aria-hidden="true"></i>
                </span>
                <span class="fs-5 fw-bold text-white" style="letter-spacing: -0.03em;">SocialHub<span style="color: #d9f94b;">Post</span></span>
            </a>
        </div>

        <!-- Auth Card -->
        <div class="card shadow-lg border-0" style="border-radius: 16px;">
            <div class="card-body p-3 p-sm-4">
                {{ $slot ?? '' }}
                @yield('content')
            </div>
        </div>

        <!-- Footer -->
        <div class="text-center mt-3 text-white-50 small">
            &copy; {{ date('Y') }} SocialHubPost &bull; Official OAuth 2.0 Security
        </div>
    </div>

    @livewireScripts
</body>
</html>

