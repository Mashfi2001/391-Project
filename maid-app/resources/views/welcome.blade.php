<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['title' => __('Welcome')])
    </head>
    <body class="min-h-screen bg-white text-zinc-800 dark:bg-zinc-900 dark:text-zinc-100">
        <div class="mx-auto flex min-h-screen max-w-5xl flex-col px-6">
            {{-- Top bar --}}
            <header class="flex items-center justify-between py-6">
                <a href="{{ route('home') }}" class="flex items-center gap-2">
                    <img src="{{ asset('images/maid-app logo 1.png') }}" alt="{{ config('app.name') }}" class="h-9 w-9 rounded-md object-cover">
                    <span class="text-lg font-semibold">{{ config('app.name') }}</span>
                </a>

                <nav class="flex items-center gap-2">
                    @auth
                        <a href="{{ route('dashboard') }}" class="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700">
                            {{ __('Go to Dashboard') }}
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="rounded-md px-4 py-2 text-sm font-medium hover:bg-zinc-100 dark:hover:bg-zinc-800">
                            {{ __('Log in') }}
                        </a>
                        @if (Route::has('register'))
                            <a href="{{ route('register') }}" class="rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700">
                                {{ __('Register') }}
                            </a>
                        @endif
                    @endauth
                </nav>
            </header>

            <main class="flex flex-1 flex-col justify-center gap-12 py-10">
                {{-- Welcome message --}}
                <section class="text-center">
                    <h1 class="text-3xl font-bold sm:text-5xl">{{ __('Everyday chores, done by trusted hands.') }}</h1>
                    <p class="mx-auto mt-4 max-w-2xl text-zinc-600 dark:text-zinc-400">
                        {{ __('Floors, kitchen, laundry, dishes and more. Customers post the chores they need help with and name a price; verified maids pick the jobs that suit them. Agree on the price together and pay when the work is done.') }}
                    </p>
                </section>

                {{-- One card for each type of user --}}
                <section class="grid gap-6 md:grid-cols-2">
                    <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700">
                        <div class="text-3xl">🏠</div>
                        <h2 class="text-xl font-semibold">{{ __('Need a hand at home?') }}</h2>
                        <ul class="list-disc space-y-1 ps-5 text-sm text-zinc-600 dark:text-zinc-400">
                            <li>{{ __('Choose your chores and make a price offer') }}</li>
                            <li>{{ __('Chat with your maid and agree on a fair price') }}</li>
                            <li>{{ __('Confirm arrival and completion with a one-time code') }}</li>
                            <li>{{ __('Pay by cash or online, then leave a review') }}</li>
                        </ul>
                        @guest
                            <a href="{{ route('register', ['role' => 'customer']) }}" class="mt-auto rounded-md bg-emerald-600 px-4 py-2 text-center text-sm font-medium text-white hover:bg-emerald-700">
                                {{ __('Join as a Customer') }}
                            </a>
                        @endguest
                    </div>

                    <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700">
                        <div class="text-3xl">🧹</div>
                        <h2 class="text-xl font-semibold">{{ __('Looking for work?') }}</h2>
                        <ul class="list-disc space-y-1 ps-5 text-sm text-zinc-600 dark:text-zinc-400">
                            <li>{{ __('Browse offers by area, price and time') }}</li>
                            <li>{{ __('Accept an offer or counter with your own price') }}</li>
                            <li>{{ __('See the exact address only after you accept') }}</li>
                            <li>{{ __('Build your rating with every completed job') }}</li>
                        </ul>
                        @guest
                            <a href="{{ route('register', ['role' => 'maid']) }}" class="mt-auto rounded-md border border-emerald-600 px-4 py-2 text-center text-sm font-medium text-emerald-700 hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-950/40">
                                {{ __('Join as a Maid') }}
                            </a>
                        @endguest
                    </div>
                </section>

                {{-- Trust points --}}
                <section class="grid gap-4 text-center text-sm sm:grid-cols-3">
                    <div>
                        <div class="font-semibold">✅ {{ __('Verified maids') }}</div>
                        <div class="text-zinc-500">{{ __('Every maid is checked by our admin team') }}</div>
                    </div>
                    <div>
                        <div class="font-semibold">🔒 {{ __('Private addresses') }}</div>
                        <div class="text-zinc-500">{{ __('Your location stays hidden until a job is accepted') }}</div>
                    </div>
                    <div>
                        <div class="font-semibold">🛡️ {{ __('Fair disputes') }}</div>
                        <div class="text-zinc-500">{{ __('Report a problem and an admin reviews both sides') }}</div>
                    </div>
                </section>
            </main>

            <footer class="py-6 text-center text-xs text-zinc-500">
                &copy; {{ date('Y') }} {{ config('app.name') }}
            </footer>
        </div>
    </body>
</html>
