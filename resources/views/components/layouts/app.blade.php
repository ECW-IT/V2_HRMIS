@props(['showNav' => true, 'lightNav' => false, 'showSidebar' => true])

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
<body class="h-full bg-white font-sans antialiased">
@php
    $withSidebar = $showSidebar && auth()->check();
@endphp

<div class="{{ $withSidebar ? 'dash-shell' : 'flex h-full flex-col' }}">
    @if ($withSidebar)
        <x-app-sidebar />
    @endif

    <div class="{{ $withSidebar ? 'dash-main' : 'flex min-h-0 flex-1 flex-col' }}">
        @if ($showNav)
            <header class="dash-topnav flex h-[var(--spacing-navbar)] shrink-0 items-center gap-2 px-3 text-white shadow-sm" style="--shell-bg-image: url('{{ asset('images/shell2.jpg') }}')">
                @unless ($withSidebar)
                    <a href="{{ route('home') }}" class="flex shrink-0 items-center gap-2 rounded px-2 py-1 text-sm font-bold tracking-tight text-white hover:bg-white/15">
                        <img src="{{ asset('images/logo-icon.png') }}" alt="" class="h-5 w-5 rounded-sm object-contain">
                        ECW HRMIS
                    </a>
                @endunless

                <div class="relative" x-data="{ open: false }">
                    <button
                        @click="open = !open"
                        @click.outside="open = false"
                        class="rounded p-1.5 hover:bg-white/15"
                        title="Modules"
                    >
                        <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M5 3a2 2 0 00-2 2v2a2 2 0 002 2h2a2 2 0 002-2V5a2 2 0 00-2-2H5zM5 11a2 2 0 00-2 2v2a2 2 0 002 2h2a2 2 0 002-2v-2a2 2 0 00-2-2H5zM11 5a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V5zM11 13a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/>
                        </svg>
                    </button>
                    <div
                        x-show="open"
                        x-transition
                        class="absolute left-0 top-full z-50 mt-1 w-72 popup border bg-white p-3 shadow-xl"
                        style="display: none;"
                    >
                        <p class="mb-2 px-1 text-[11px] font-semibold uppercase tracking-wide text-gray-400">Modules</p>
                        <div @click="open = false">
                            <x-module-launcher compact />
                        </div>
                    </div>
                </div>

                @isset($title)
                    @unless (isset($moduleMenu))
                        <span class="truncate text-sm font-semibold text-white">{{ $title }}</span>
                    @endunless
                @endisset

                @isset($moduleMenu)
                    <div class="mx-1 h-4 w-px bg-white/25"></div>
                    {{ $moduleMenu }}
                @endisset

                <div class="flex-1"></div>

                <div
                    class="mr-2 rounded-lg bg-white/15 px-2.5 py-1 text-xs font-semibold tabular-nums text-white"
                    x-data="{
                        now: '',
                        tick() {
                            this.now = new Date().toLocaleString('en-GB', {
                                timeZone: @js(config('app.timezone')),
                                day: '2-digit',
                                month: 'short',
                                year: 'numeric',
                                hour: '2-digit',
                                minute: '2-digit',
                                second: '2-digit',
                                hour12: true,
                            });
                        }
                    }"
                    x-init="tick(); setInterval(() => tick(), 1000)"
                    x-text="now"
                >{{ now()->timezone(config('app.timezone'))->format('d M Y, h:i:s A') }}</div>

                @auth
                    <livewire:company-selector :light-nav="false" />
                @endauth

                <div class="relative" x-data="{ open: false }">
                    <button
                        @click="open = !open"
                        @click.outside="open = false"
                        class="flex h-7 w-7 items-center justify-center rounded-full bg-[var(--color-erp-accent)] text-xs font-semibold text-white hover:bg-[var(--color-erp-cyan)]"
                    >
                        {{ auth()->check() ? auth()->user()->initials() : 'U' }}
                    </button>
                    <div
                        x-show="open"
                        x-transition
                        class="absolute right-0 top-full z-50 mt-1 w-44 popup border bg-white py-1 text-sm text-gray-700 shadow-lg"
                        style="display: none;"
                    >
                        @auth
                            <div class="border-b px-3 py-2">
                                <p class="truncate text-xs font-medium text-gray-800">{{ auth()->user()->name }}</p>
                                <p class="truncate text-[11px] text-gray-400">{{ auth()->user()->email }}</p>
                            </div>
                        @endauth
                        <a href="#" class="block px-3 py-1.5 hover:bg-gray-50">Profile</a>
                        <a href="#" class="block px-3 py-1.5 hover:bg-gray-50">Settings</a>
                        <div class="border-t"></div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full px-3 py-1.5 text-left text-xs text-red-600 hover:bg-red-50">
                                Sign out
                            </button>
                        </form>
                    </div>
                </div>
            </header>
        @endif

        <div class="{{ $withSidebar ? 'dash-main-scroll' : 'min-h-0 flex-1 relative' }}">
            <div class="relative z-[1] min-h-full bg-white">
                {{ $slot }}
            </div>
        </div>
    </div>
</div>

<x-confirm-dialog />
@livewireScripts
</body>
</html>
