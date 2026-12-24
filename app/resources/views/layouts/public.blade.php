<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="{{ appProfile()->logo_path ? asset('storage/' . appProfile()->logo_path) : '' }}"
        type="image/png">

    <title>@yield('title', appProfile()->full_region_name)</title>

    @yield('meta')

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet">

    <!-- CSS -->
    <link href="https://cdn.jsdelivr.net/npm/daisyui@4.6.0/dist/full.min.css" rel="stylesheet" type="text/css" />
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Plus Jakarta Sans', 'sans-serif'],
                    },
                }
            }
        }
    </script>

    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
    </style>
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

    @stack('styles')
    @vite(['resources/css/a11y-fast.css', 'resources/js/fast-ui.js'])
</head>

<body class="bg-slate-50 text-slate-900">
    <a href="#main-content" class="a11y-skip-link">Langsung ke Konten Utama</a>

    {{-- Header / Navbar --}}
    @include('layouts.partials.public.navbar')

    {{-- Content Area --}}
    <main id="main-content" tabindex="-1">
        @yield('content')
    </main>

    {{-- Premium Footer Section --}}
    @include('layouts.partials.public.footer')


    @stack('scripts')
</body>

</html>