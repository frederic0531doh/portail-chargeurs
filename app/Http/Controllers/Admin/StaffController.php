<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Staff\ResetStaffTwoFactor;
use App\Actions\Staff\SendStaffPasswordReset;
use App\Enums\StaffRole;
use App\Enums\UserType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Admin\RecordAction;
use App\Support\Admin\StaffAccessEvent;
use App\Support\Admin\TableSort;
use App\Support\Admin\TwoFactorState;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Agents de l'OIC : consultation et réinitialisation des accès. Un compte chargeur y est introuvable. */
class StaffController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $sort = TableSort::from($request, ['name', 'email', 'last_login_at'], 'name');
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $term = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filter('q')); // « _ » est courant dans une adresse
        $role = StaffRole::tryFrom($filter('role'));
        $twoFactor = TwoFactorState::tryFrom($filter('double'));
        $account = $filter('compte');

        $agents = $this->agents()->with('staffRoles')
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereRaw("name like ? escape '!'", ["%{$term}%"])
                ->orWhereRaw("email like ? escape '!'", ["%{$term}%"])))
            ->when($role, fn (Builder $query) => $query->whereHas('staffRoles', fn (Builder $query) => $query->where('role', $role)))
            ->when($twoFactor, fn (Builder $query) => $twoFactor->filter($query))
            ->when(in_array($account, ['actif', 'inactif'], true), fn (Builder $query) => $query->where('is_active', $account === 'actif'));

        return view('admin.staff.index', [
            'agents' => $sort->apply($agents)->paginate(self::PER_PAGE),
            'sort' => $sort,
            'filters' => ['role' => $role?->value, 'double' => $twoFactor?->value, 'compte' => $account],
        ]);
    }

    public function show(string $agent): View
    {
        $agent = $this->find($agent);

        return view('admin.staff.show', [
            'agent' => $agent,
            'actions' => $this->actions($agent),
            // Pourquoi une action manque : message de la policy.
            'refusals' => collect(['sendPasswordReset', 'resetTwoFactor'])
                ->map(fn (string $ability) => Gate::inspect($ability, $agent)->message())->filter()->unique(),
            'events' => ActivityLog::query()->with('user')->whereMorphedTo('subject', $agent)
                ->whereIn('action', StaffAccessEvent::cases())->latest('id')->paginate(self::PER_PAGE),
        ]);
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

    /** @return list<RecordAction> */
    private function actions(User $agent): array
    {
        $minutes = config('auth.passwords.'.config('fortify.passwords').'.expire');

        return [
            RecordAction::permitted('password-reset', 'Envoyer un lien de mot de passe', route('admin.staff.password-reset', $agent), $agent, 'sendPasswordReset', 'primary', reason: true,
                confirm: "{$agent->name} reçoit à l’adresse {$agent->email} un lien, valable {$minutes} minutes, pour choisir un nouveau mot de passe. Toutes ses sessions sont fermées. L’ancien mot de passe reste valable jusqu’au choix du nouveau.",
                reasonHint: 'inscrit au journal, non communiqué à l’agent'),
            RecordAction::permitted('two-factor-reset', 'Réinitialiser la double authentification', route('admin.staff.two-factor-reset', $agent), $agent, 'resetTwoFactor', 'error', reason: true,
                confirm: "{$agent->name} perd sa clé et ses codes de secours, et toutes ses sessions sont fermées. Son mot de passe ne change pas : il suffira pour la prochaine connexion, où l’agent devra activer une nouvelle double authentification.",
                reasonHint: 'inscrit au journal, non communiqué à l’agent'),
        ];
    }
}
