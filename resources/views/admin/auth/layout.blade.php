{{-- Pages de connexion et de sécurité, sans menu. Variables : title, text. --}}
<!DOCTYPE html>
<html lang="fr" data-theme="oic">
<head>@include('admin.partials.head')</head>
<body class="flex min-h-screen flex-col items-center justify-center gap-6 bg-[#061A33] p-4 font-sans text-base-content">
    <img src="{{ asset('images/portail/logo-oic-blanc.png') }}" alt="Office Ivoirien des Chargeurs" width="122" height="64" class="h-16 w-auto">
    <main class="card w-full max-w-lg bg-base-100 shadow-xl">
        <div class="card-body gap-5 p-6 sm:p-8">
            <header>
                <p class="admin-eyebrow">Administration du portail</p>
                <h1 class="admin-title">{{ $title }}</h1>
                @isset($text)<p class="mt-2 text-base-content/80">{{ $text }}</p>@endisset
            </header>
            <x-admin.flash inline />
            @yield('form')
        </div>
    </main>
    <p class="text-sm text-white">@yield('links')</p>
</body>
</html>
