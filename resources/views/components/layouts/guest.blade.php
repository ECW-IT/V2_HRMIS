<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? config('app.name') }}</title>
    <link rel="icon" href="{{ asset('images/logo-icon.png') }}" type="image/png">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="relative min-h-full bg-[#eff3f4] font-sans antialiased">
    <div
        class="pointer-events-none fixed inset-0 bg-cover bg-center bg-no-repeat"
        style="background-image: url('{{ asset('images/Building.png') }}'); background-attachment: fixed; opacity: 0.5; z-index: 0;"
        aria-hidden="true"
    ></div>
    <div
        class="pointer-events-none fixed inset-0"
        style="background: rgba(31, 110, 201, 0.15); z-index: 1;"
        aria-hidden="true"
    ></div>
    <div class="relative z-10 flex min-h-screen flex-col">
        <main class="flex flex-1 items-center justify-center px-4 py-10">
            {{ $slot }}
        </main>
    </div>
    @livewireScripts
</body>
</html>
