<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Staff\CreateStaffMember;
use App\Actions\Staff\DeactivateStaffMember;
use App\Actions\Staff\ReactivateStaffMember;
use App\Actions\Staff\ResetStaffTwoFactor;
use App\Actions\Staff\SendStaffActivationLink;
use App\Actions\Staff\SendStaffPasswordReset;
use App\Actions\Staff\UpdateStaffMember;
use App\Enums\StaffRole;
use App\Enums\UserType;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Middleware\Admin\ReturnToAgentAfterPassword;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\StoreStaffRequest;
use App\Http\Requests\Admin\UpdateStaffRequest;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Admin\AccountState;
use App\Support\Admin\AdminModule;
use App\Support\Admin\RecordAction;
use App\Support\Admin\StaffAccessEvent;
use App\Support\Admin\TableSort;
use App\Support\Admin\TwoFactorState;
use App\Support\Staff\AssignedFiles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/** Comptes des agents de l'OIC. Chaque écriture appelle l'action métier (App\Actions\Staff). Un compte chargeur y est introuvable. */
class StaffController extends Controller
{
    private const PER_PAGE = 25;

    private const REASON_HINT = 'inscrit au journal, non communiqué à l’agent';

    public function index(Request $request): View
    {
        $sort = TableSort::from($request, ['name', 'email', 'last_login_at'], 'name');
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $term = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filter('q')); // « _ » est courant dans une adresse
        $role = StaffRole::tryFrom($filter('role'));
        $twoFactor = TwoFactorState::tryFrom($filter('double'));
        $account = AccountState::tryFrom($filter('compte'));

        $agents = $this->agents()->with('staffRoles')
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereRaw("name like ? escape '!'", ["%{$term}%"])
                ->orWhereRaw("email like ? escape '!'", ["%{$term}%"])))
            ->when($role, fn (Builder $query) => $query->whereHas('staffRoles', fn (Builder $query) => $query->where('role', $role)))
            ->when($twoFactor, fn (Builder $query) => $twoFactor->filter($query))
            ->when($account, fn (Builder $query) => $account->filter($query));

        return view('admin.staff.index', [
            'agents' => $sort->apply($agents)->paginate(self::PER_PAGE),
            'sort' => $sort,
            'filters' => ['role' => $role?->value, 'double' => $twoFactor?->value, 'compte' => $account?->value],
        ]);
    }

    public function show(string $agent): View
    {
        $agent = $this->find($agent);
        $files = AssignedFiles::count($agent);

        return view('admin.staff.show', [
            'agent' => $agent,
            'files' => $files,
            'account' => $this->panel($agent, $this->accountActions($agent, $files)),
            'access' => $this->panel($agent, $this->accessActions($agent)),
            'activationTtl' => $this->activationTtl(),
            'events' => ActivityLog::query()->with('user')->whereMorphedTo('subject', $agent)
                ->whereIn('action', StaffAccessEvent::cases())->latest('id')->paginate(self::PER_PAGE),
        ]);
    }

    public function create(Request $request): View
    {
        ReturnToAgentAfterPassword::restore($request);

        return view('admin.staff.create', ['roles' => $this->roleOptions(), 'activationTtl' => $this->activationTtl()]);
    }

    public function store(StoreStaffRequest $request, CreateStaffMember $action): RedirectResponse
    {
        try {
            $agent = $action->handle($request->user(), $request->validated());
        } catch (AuthorizationException $e) {
            return redirect()->route('admin.staff.create')->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.staff.show', $agent)
            ->with('success', "Compte créé. Un lien d’activation, valable {$this->activationTtl()}, est envoyé à {$agent->email}.");
    }

    public function edit(Request $request, string $agent): View
    {
        $agent = $this->find($agent);
        ReturnToAgentAfterPassword::restore($request);

        return view('admin.staff.edit', [
            'agent' => $agent,
            'roles' => $this->roleOptions(),
            // Annonce du refus de UpdateStaffMember, qui reste seul à en décider.
            'locked' => $request->user()->is($agent) ? [StaffRole::SuperAdmin->value => __('domain.staff_own_super_admin')] : [],
        ]);
    }

    public function update(UpdateStaffRequest $request, string $agent, UpdateStaffMember $action): RedirectResponse
    {
        $agent = $this->find($agent);
        $response = redirect()->route('admin.staff.show', $agent);

        try {
            $changed = $action->handle($agent, $request->user(), $request->validated(), $request->validated('fingerprint'));
        } catch (ActionRefused $e) {
            return redirect()->route('admin.staff.edit', $agent)->with('error', $e->getMessage()); // sans la saisie : la fiche à jour s'affiche
        } catch (AuthorizationException $e) {
            return $response->with('error', $e->getMessage());
        }

        return $changed
            ? $response->with('success', 'Modifications enregistrées.')
            : $response->with('info', 'Aucun changement : les informations étaient déjà à jour.');
    }

    public function sendActivationLink(Request $request, string $agent, SendStaffActivationLink $action): RedirectResponse
    {
        $agent = $this->find($agent);

        return $this->run($agent, fn () => $action->handle($agent, $request->user()),
            "Un nouveau lien d’activation, valable {$this->activationTtl()}, est envoyé à {$agent->email}. Le lien précédent ne fonctionne plus.");
    }

    public function deactivate(ReasonRequest $request, string $agent, DeactivateStaffMember $action): RedirectResponse
    {
        $agent = $this->find($agent);

        return $this->run($agent, fn () => $action->handle($agent, $request->user(), $request->reason()),
            "Compte de {$agent->name} désactivé. Tous ses accès sont coupés.");
    }

    public function reactivate(ReasonRequest $request, string $agent, ReactivateStaffMember $action): RedirectResponse
    {
        $agent = $this->find($agent);

        return $this->run($agent, fn () => $action->handle($agent, $request->user(), $request->reason()),
            "Compte de {$agent->name} réactivé. Aucun e-mail ne lui est envoyé : ".($agent->isAwaitingActivation()
                ? 'renvoyez-lui maintenant son lien d’activation.' : 'prévenez l’agent vous-même.'));
    }

    public function sendPasswordReset(ReasonRequest $request, string $agent, SendStaffPasswordReset $action): RedirectResponse
    {
        $agent = $this->find($agent);

        return $this->run($agent, fn () => $action->handle($agent, $request->user(), $request->reason()),
            "Un lien pour choisir un nouveau mot de passe est envoyé à {$agent->email}. Les sessions de l’agent sont fermées.");
    }

    public function resetTwoFactor(ReasonRequest $request, string $agent, ResetStaffTwoFactor $action): RedirectResponse
    {
        $agent = $this->find($agent);

        return $this->run($agent, fn () => $action->handle($agent, $request->user(), $request->reason()),
            "Double authentification retirée pour {$agent->name}. Les sessions de l’agent sont fermées.");
    }

    /** Un refus de la policy (action déjà faite dans un autre onglet…) ramène à la fiche avec son message. */
    private function run(User $agent, callable $action, string $success): RedirectResponse
    {
        $response = redirect()->route('admin.staff.show', $agent);

        try {
            $action();
        } catch (AuthorizationException $e) {
            return $response->with('error', $e->getMessage());
        }

        return $response->with('success', $success);
    }

    private function find(string $uuid): User
    {
        return $this->agents()->with('staffRoles')->where('uuid', $uuid)->firstOrFail();
    }

    /** @return Builder<User> */
    private function agents(): Builder
    {
        return User::query()->where('type', UserType::Staff);
    }

    /** @return array<string, array{label: string, hint: string}> */
    private function roleOptions(): array
    {
        return collect(StaffRole::cases())
            ->mapWithKeys(fn (StaffRole $role) => [$role->value => ['label' => $role->label(), 'hint' => AdminModule::summaryFor($role)]])->all();
    }

    private function activationTtl(): string
    {
        $hours = (int) config('portail.auth.staff_activation_ttl_hours');

        return $hours.($hours > 1 ? ' heures' : ' heure');
    }

    /**
     * Actions proposées selon l'état du compte, et motif de refus de la policy pour celles qui manquent.
     *
     * @param  array<string, RecordAction>  $actions  capacité => action
     * @return array{actions: list<RecordAction>, refusals: Collection<int, string>}
     */
    private function panel(User $agent, array $actions): array
    {
        return [
            'actions' => array_values($actions),
            'refusals' => collect(array_keys($actions))
                ->map(fn (string $ability) => Gate::inspect($ability, $agent)->message())->filter()->unique()->values(),
        ];
    }

    /**
     * @param  array{bsc: int, field: int, tickets: int}  $files
     * @return array<string, RecordAction>
     */
    private function accountActions(User $agent, array $files): array
    {
        if (! $agent->is_active) {
            return ['reactivate' => RecordAction::permitted('reactivate', 'Réactiver le compte', route('admin.staff.reactivate', $agent), $agent, 'reactivate', 'primary', reason: true,
                confirm: $agent->isAwaitingActivation()
                    ? "{$agent->name} n’a pas encore choisi son mot de passe, et son ancien lien ne fonctionne plus : renvoyez-lui ensuite son lien d’activation. Aucun e-mail n’est envoyé à la réactivation."
                    : "{$agent->name} retrouve son mot de passe, sa double authentification et ses rôles, et devra se reconnecter. Aucun e-mail n’est envoyé : prévenez l’agent vous-même.",
                reasonHint: self::REASON_HINT)];
        }

        $open = array_sum($files);
        $warning = match (true) {
            $open === 0 => "Aucun dossier ouvert n’est confié à {$agent->name}.",
            default => ($open === 1 ? '1 dossier ouvert est confié' : "{$open} dossiers ouverts sont confiés")
                ." à {$agent->name} (BSC : {$files['bsc']}, demandes de terrain : {$files['field']}, tickets d’assistance : {$files['tickets']})."
                .' Rien n’y est modifié : ils restent à son nom et les agents du même rôle peuvent les traiter.',
        };

        return ['deactivate' => RecordAction::permitted('deactivate', 'Désactiver le compte', route('admin.staff.deactivate', $agent), $agent, 'deactivate', 'error', reason: true,
            confirm: "{$warning} L’agent perd aussitôt tous ses accès et en est prévenu par e-mail, sans le motif. Le compte n’est pas supprimé et peut être réactivé.",
            reasonHint: self::REASON_HINT)];
    }

    /** @return array<string, RecordAction> */
    private function accessActions(User $agent): array
    {
        $minutes = config('auth.passwords.'.config('fortify.passwords').'.expire');

        return [
            ...$agent->isAwaitingActivation() ? [
                'sendActivationLink' => RecordAction::permitted('activation-link', 'Renvoyer le lien d’activation', route('admin.staff.activation-link', $agent), $agent, 'sendActivationLink', 'primary',
                    confirm: "{$agent->name} reçoit à l’adresse {$agent->email} un nouveau lien pour choisir son mot de passe, valable {$this->activationTtl()} et utilisable une seule fois. Le lien précédent ne fonctionne plus."),
            ] : [
                'sendPasswordReset' => RecordAction::permitted('password-reset', 'Envoyer un lien de mot de passe', route('admin.staff.password-reset', $agent), $agent, 'sendPasswordReset', 'primary', reason: true,
                    confirm: "{$agent->name} reçoit à l’adresse {$agent->email} un lien, valable {$minutes} minutes, pour choisir un nouveau mot de passe. Toutes ses sessions sont fermées. L’ancien mot de passe reste valable jusqu’au choix du nouveau.",
                    reasonHint: self::REASON_HINT),
            ],
            'resetTwoFactor' => RecordAction::permitted('two-factor-reset', 'Réinitialiser la double authentification', route('admin.staff.two-factor-reset', $agent), $agent, 'resetTwoFactor', 'error', reason: true,
                confirm: "{$agent->name} perd sa clé et ses codes de secours, et toutes ses sessions sont fermées. Son mot de passe ne change pas : il suffira pour la prochaine connexion, où l’agent devra activer une nouvelle double authentification.",
                reasonHint: self::REASON_HINT),
        ];
    }
}
