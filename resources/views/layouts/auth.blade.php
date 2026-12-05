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
<body class="bg-light d-flex align-items-center justify-content-center py-4 px-2" style="min-height: 100dvh; background-color: #f6f8fb !important;">
    <div class="container px-2 px-sm-3" style="max-width: 410px;">
        <!-- Logo -->
        <div class="text-center mb-3">
            <a href="{{ route('home') }}" class="d-inline-flex align-items-center gap-2 text-decoration-none">
                <span class="d-inline-flex align-items-center justify-content-center bg-dark text-white rounded-3" style="width: 34px; height: 34px; font-size: 0.95rem;">
                    <i class="bi bi-send-fill" aria-hidden="true"></i>
                </span>
                <span class="fs-5 fw-bold text-dark" style="letter-spacing: -0.03em;">SocialHub<span class="text-primary">Post</span></span>
            </a>
        </div>

        <!-- Auth Card -->
        <div class="card shadow-sm border" style="border-radius: 14px;">
            <div class="card-body p-3 p-sm-4">
                {{ $slot ?? '' }}
                @yield('content')
            </div>
        </div>

        <!-- Footer -->
        <div class="text-center mt-4 text-muted small">
            &copy; {{ date('Y') }} SocialHubPost. All rights reserved.
        </div>
    </div>

    @livewireScripts
</body>
</html>

