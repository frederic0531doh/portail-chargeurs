<?php

namespace App\Providers;

use App\Actions\Account\AuthenticateUser;
use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Enums\UserType;
use App\Http\Controllers\Portail\ResetPasswordController;
use App\Http\Requests\Auth\TwoFactorChallengeRequest;
use App\Http\Requests\Auth\VerifyEmailLinkRequest;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\PasswordResetLinkResponse;
use App\Http\Responses\PasswordResetResponse;
use App\Models\User;
use App\Rules\CurrentPassword;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\PasswordResetResponse as PasswordResetResponseContract;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\NewPasswordController;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest;
use Laravel\Fortify\Http\Requests\VerifyEmailRequest;

/** Authentification par session (portail web et administration). L'API a ses propres contrôleurs. */
class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(VerifyEmailRequest::class, VerifyEmailLinkRequest::class);
        $this->app->bind(TwoFactorLoginRequest::class, TwoFactorChallengeRequest::class);
        $this->app->bind(NewPasswordController::class, ResetPasswordController::class);
    }

    public function boot(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponse::class, LoginResponse::class);
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
        $this->app->bind(PasswordResetResponseContract::class, PasswordResetResponse::class);

        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);

        // /connexion : chargeurs ; /admin/connexion (portail-admin, même contrôleur Fortify) : agents OIC.
        Fortify::authenticateUsing(fn (Request $request) => app(AuthenticateUser::class)->handle(
            (string) $request->input('email'),
            (string) $request->input('password'),
            $request->is('admin', 'admin/*') ? UserType::Staff : UserType::Shipper,
        ));

        // « Confirmez votre mot de passe », portail et administration : même règle et même compteur qu'au changement de
        // mot de passe. Au-delà de la limite, la règle lève ActionRefused.
        Fortify::confirmPasswordsUsing(fn (User $user, ?string $password) => Validator::make(
            ['password' => $password],
            ['password' => ['bail', 'required', 'string', new CurrentPassword($user)]],
        )->passes());

        Auth::provider('active-eloquent', fn (Application $app, array $config) => (new EloquentUserProvider($app['hash'], $config['model']))
            ->withQuery(fn (Builder $query) => $query->where('is_active', true)));
        // Mêmes conditions que User::isAwaitingActivation(), pour un compte actif.
        Auth::provider('pending-staff-eloquent', fn (Application $app, array $config) => (new EloquentUserProvider($app['hash'], $config['model']))
            ->withQuery(fn (Builder $query) => $query->where(['is_active' => true, 'type' => UserType::Staff])->whereNull('email_verified_at')));
        config(['auth.passwords.staff_activation.expire' => config('portail.auth.staff_activation_ttl_hours') * 60]);

        $perMinute = config('portail.auth.attempts_per_minute');

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute($perMinute)->by($request->ip()),
            Limit::perMinute($perMinute * 2)->by('account:'.hash('sha256', Str::lower((string) $request->input('email')))),
        ]);
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute($perMinute)->by((string) $request->session()->get('login.id')));

        // Inscription, oubli et réinitialisation du mot de passe : Fortify ne les limite pas lui-même.
        RateLimiter::for('fortify', fn (Request $request) => $request->routeIs('register.store', 'password.email', 'password.update')
            ? Limit::perMinute($perMinute)->by($request->route()->getName().'|'.$request->ip())
            : Limit::none());
    }
}
