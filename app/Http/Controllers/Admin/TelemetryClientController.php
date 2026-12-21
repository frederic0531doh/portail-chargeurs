<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Convoy\CreateTelemetryClient;
use App\Actions\Convoy\DeactivateTelemetryClient;
use App\Enums\ApiClientKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreTelemetryClientRequest;
use App\Models\ApiClient;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Clients de télématique autorisés à envoyer des positions. Le jeton est affiché dans la réponse même de la création,
 * une seule fois : il n'est ni mis en session, ni en cache, ni journalisé.
 */
class TelemetryClientController extends Controller
{
    private const PER_PAGE = 25;

    public function index(): View
    {
        return view('admin.convoys.telemetry.index', [
            'clients' => ApiClient::query()->where('kind', ApiClientKind::Telemetry)
                ->orderByDesc('is_active')->orderBy('name')->orderBy('id')->paginate(self::PER_PAGE),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', ApiClient::class);

        return view('admin.convoys.telemetry.create');
    }

    public function store(StoreTelemetryClientRequest $request, CreateTelemetryClient $action): Response
    {
        [$client, $token] = $action->handle($request->validated('name'), $request->user());

        return response()->view('admin.convoys.telemetry.created', ['client' => $client, 'token' => $token])
            ->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }

    public function deactivate(Request $request, string $client, DeactivateTelemetryClient $action): RedirectResponse
    {
        $client = ApiClient::query()->where('kind', ApiClientKind::Telemetry)->findOrFail($client);
        $wasActive = $client->is_active;
        $action->handle($client, $request->user());

        return redirect()->route('admin.convoys.telemetry.index')->with($wasActive ? 'success' : 'info', $wasActive
            ? "Client « {$client->name} » désactivé : son jeton est désormais refusé."
            : "Le client « {$client->name} » était déjà désactivé.");
    }
}
