@extends('admin.auth.layout', [
    'title' => 'Double authentification',
    'text' => $confirmed ? null : 'Elle est obligatoire pour accéder à l’administration.',
])

@section('form')
    @if ($recoveryCodes)
        <div class="alert alert-warning" role="status"><span>Notez ces codes maintenant : ils ne seront plus affichés. Chacun permet une connexion sans votre téléphone, une seule fois.</span></div>
        <ul class="grid gap-2 rounded-box bg-base-200 p-4 font-mono text-sm sm:grid-cols-2" aria-label="Codes de secours">
            @foreach ($recoveryCodes as $code)<li class="break-all">{{ $code }}</li>@endforeach
        </ul>
        <a class="btn btn-accent" href="{{ route('admin.dashboard') }}">J’ai noté mes codes, continuer</a>
    @elseif ($confirmed)
        <p class="flex items-center gap-2"><x-admin.icon name="check" class="text-success" />La double authentification est active sur votre compte.</p>
        <p class="text-base-content/80">Vous n’avez plus vos codes de secours ? Générez-en de nouveaux : les anciens ne fonctionneront plus.</p>
        <form method="post" action="{{ route('two-factor.regenerate-recovery-codes') }}" data-once>
            @csrf
            <button class="btn btn-outline btn-primary w-full">Générer de nouveaux codes de secours</button>
        </form>
        <a class="btn btn-ghost" href="{{ route('admin.dashboard') }}">Retour à l’administration</a>
    @elseif ($qrCode)
        <ol class="list-decimal space-y-4 pl-5">
            <li>
                Scannez ce QR code avec une application d’authentification.
                <div class="mt-3 w-fit rounded-box border border-base-300 bg-white p-3" role="img" aria-label="QR code d’activation">{!! $qrCode !!}</div>
                <details class="mt-3"><summary class="cursor-pointer">Saisir la clé à la main</summary><code class="mt-2 block rounded-box bg-base-200 p-3 break-all">{{ $secretKey }}</code></details>
            </li>
            <li>Saisissez le code à 6 chiffres affiché par l’application.</li>
        </ol>
        <form method="post" action="{{ route('two-factor.confirm') }}" class="flex flex-col gap-4" data-once>
            @csrf
            <x-admin.form-field name="code" label="Code de vérification" bag="confirmTwoFactorAuthentication" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus />
            <button class="btn btn-accent">Activer</button>
        </form>
    @else
        <p>Vous aurez besoin d’une application d’authentification sur votre téléphone. Elle affiche un code à saisir à chaque connexion.</p>
        <form method="post" action="{{ route('two-factor.enable') }}" data-once>
            @csrf
            <button class="btn btn-accent w-full">Commencer</button>
        </form>
    @endif
    @unless ($confirmed)
        @include('admin.auth.logout')
    @endunless
@endsection
