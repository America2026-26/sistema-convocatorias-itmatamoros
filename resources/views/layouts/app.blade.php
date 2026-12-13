<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Sistema de Convocatorias ITM')</title>
    <script>
        (function () {
            const savedTheme = localStorage.getItem('itm-color-mode');
            const theme = savedTheme === 'dark' || savedTheme === 'light' ? savedTheme : 'light';
            document.documentElement.dataset.theme = theme;
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="flex min-h-screen flex-col bg-gray-50 font-sans text-gray-800 antialiased">
    @include('components.navbar.navbar')

    <div class="app-workspace flex min-w-0 flex-1 flex-col @auth xl:ml-72 @endauth">
        <main class="app-content min-w-0 flex-1">
            @yield('content')
        </main>

        <div data-async-page-feedback role="status" aria-live="polite" aria-atomic="true"
            class="pointer-events-none fixed inset-x-4 bottom-4 z-[100] mx-auto hidden max-w-lg rounded-xl border px-4 py-3 text-sm font-medium shadow-lg"></div>

        @include('components.footer.footer')
    </div>
</body>

</html>