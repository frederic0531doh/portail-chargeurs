<form method="post" action="{{ route('logout') }}" class="text-center">
    @csrf
    <button class="btn btn-ghost btn-sm">Se déconnecter</button>
</form>
