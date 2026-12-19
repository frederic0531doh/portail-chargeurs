{{--
    Administration. Utilisation : @extends('layouts.admin', ['title' => …, 'breadcrumbs' => [['label' => …, 'url' => …], …]])
    puis @section('content'). Variables communes : App\View\Composers\Admin\ShellComposer.
--}}
<!DOCTYPE html>
<html lang="fr" data-theme="oic">
<head>
    @include('admin.partials.head')
    @stack('styles')
</head>
<body class="bg-base-200 font-sans text-base-content">
    <a href="#contenu" class="btn btn-primary absolute top-2 left-2 z-50 -translate-y-20 focus:translate-y-0">Aller au contenu</a>
    <div class="drawer lg:drawer-open">
        <input id="admin-drawer" type="checkbox" class="drawer-toggle" tabindex="-1" aria-hidden="true">
        <div class="drawer-content flex min-h-screen min-w-0 flex-col">
            @include('admin.partials.topbar')
            <main id="contenu" tabindex="-1" class="flex w-full max-w-[100rem] flex-1 flex-col gap-6 p-4 outline-none sm:p-6">
                @yield('content')
            </main>
        </div>
        @include('admin.partials.sidebar')
    </div>
    <x-admin.flash />
    @stack('scripts')
</body>
</html>
