<?php

use App\Http\Controllers\Api\Admin\AuditLogController;
use App\Http\Controllers\Api\Admin\MenuController;
use App\Http\Controllers\Api\Admin\RoleController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\EmailActivationController;
use App\Http\Controllers\Api\EmailOtpController;
use App\Http\Controllers\Api\FirstRunSetupController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\User;
use App\Support\ActivationStatusToken;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    try {
        DB::connection()->select('SELECT 1');
    } catch (QueryException $exception) {
        report($exception);

        return response()->json(['status' => 'database_unavailable'], 503);
    }

    return response()->json(['status' => 'ok']);
});

Route::get('/csrf-token', fn () => response()->json(['csrf_token' => csrf_token()]));

Route::get('/setup/status', [FirstRunSetupController::class, 'status']);
Route::get('/activation/status/{user}', function (Request $request, User $user) {
    $token = $request->query('token');
    abort_unless(is_string($token) && hash_equals(ActivationStatusToken::for($user), $token), 404);

    return response()->json(['verified' => $user->hasVerifiedEmail()]);
})->middleware('throttle:60,1');
Route::post('/setup', [FirstRunSetupController::class, 'store'])->middleware('throttle:5,1');
Route::post('/activation/resend', [EmailActivationController::class, 'resend'])->middleware('throttle:3,1');
Route::get('/verify-email/{id}/{hash}', [EmailActivationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');
Route::post('/verify-email/{id}/{hash}', [EmailActivationController::class, 'complete'])
    ->middleware(['signed', 'throttle:6,1']);

Route::middleware('guest')->group(function () {
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:5,1');
    Route::post('/login/verify-otp', [EmailOtpController::class, 'verify'])->middleware('throttle:10,1');
    Route::post('/login/resend-otp', [EmailOtpController::class, 'resend'])->middleware('throttle:5,1');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:5,1');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:5,1');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth:sanctum');

Route::middleware(['auth:sanctum', 'active-user', 'verified'])->group(function () {
    Route::get('/user', function (Request $request) {
        $user = $request->user()->load('roles:id,name,slug');
        $permissions = $user->hasRole('super-administrator')
            ? Permission::query()->pluck('slug')
            : $user->roles()
                ->with('permissions:id,slug')
                ->get()
                ->flatMap(fn ($role) => $role->permissions->pluck('slug'))
                ->merge($user->directPermissions()->pluck('slug'))
                ->unique()
                ->values();
        $user->setAttribute('permissions', $permissions);
        $isSuperAdministrator = $user->hasRole('super-administrator');
        $accessibleMenus = Menu::query()
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->get(['id', 'name', 'slug', 'is_system', 'is_active', 'sort_order'])
            ->filter(function (Menu $menu) use ($isSuperAdministrator, $permissions): bool {
                if ($menu->slug === 'dashboard') {
                    return true;
                }

                if (in_array($menu->slug, ['users', 'menus'], true)) {
                    return $isSuperAdministrator;
                }

                if (! $menu->is_active) {
                    return false;
                }

                if ($isSuperAdministrator) {
                    return true;
                }

                foreach (['view', 'create', 'edit', 'delete'] as $action) {
                    if ($permissions->contains("{$menu->slug}.{$action}")) {
                        return true;
                    }
                }

                return false;
            })
            ->values();
        $user->setAttribute('menus', $accessibleMenus);

        return $user;
    });
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::put('/profile/password', [ProfileController::class, 'updatePassword']);
    Route::delete('/profile', [ProfileController::class, 'destroy']);

    Route::prefix('admin')->group(function () {
        Route::middleware('can:super-administrator')->group(function () {
            Route::get('/users/stats', [UserController::class, 'stats']);
            Route::get('/users/transfer-candidates', [UserController::class, 'transferCandidates']);
            Route::get('/users', [UserController::class, 'index']);
            Route::post('/users', [UserController::class, 'store']);
            Route::put('/users/{user}', [UserController::class, 'update']);
            Route::delete('/users/{user}', [UserController::class, 'destroy']);

            Route::get('/menus', [MenuController::class, 'index']);
            Route::post('/menus', [MenuController::class, 'store']);
            Route::put('/menus/{menu}', [MenuController::class, 'update']);
            Route::delete('/menus/{menu}', [MenuController::class, 'destroy']);
        });

        Route::get('/roles', [RoleController::class, 'index'])->middleware('can:roles.view');
        Route::post('/roles', [RoleController::class, 'store'])->middleware('can:roles.create');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('can:roles.edit');
        Route::get('/permissions', [RoleController::class, 'permissions'])->middleware('can:permissions.view');
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('can:audit-logs.view');
    });
});
