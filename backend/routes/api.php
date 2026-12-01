<?php

use App\Http\Controllers\Api\Admin\AuditLogController;
use App\Http\Controllers\Api\Admin\RoleController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\EmailActivationController;
use App\Http\Controllers\Api\EmailOtpController;
use App\Http\Controllers\Api\FirstRunSetupController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Models\Permission;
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

Route::get('/setup/status', [FirstRunSetupController::class, 'status']);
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

        return $user;
    });
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::put('/profile/password', [ProfileController::class, 'updatePassword']);
    Route::delete('/profile', [ProfileController::class, 'destroy']);

    Route::prefix('admin')->group(function () {
        Route::get('/users/stats', [UserController::class, 'stats'])->middleware('can:users.view');
        Route::get('/users/transfer-candidates', [UserController::class, 'transferCandidates'])->middleware('can:users.delete');
        Route::get('/users', [UserController::class, 'index'])->middleware('can:users.view');
        Route::post('/users', [UserController::class, 'store'])->middleware('can:users.create');
        Route::put('/users/{user}', [UserController::class, 'update'])->middleware('can:users.edit');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('can:users.delete');

        Route::get('/roles', [RoleController::class, 'index'])->middleware('can:roles.view');
        Route::post('/roles', [RoleController::class, 'store'])->middleware('can:roles.create');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('can:roles.edit');
        Route::get('/permissions', [RoleController::class, 'permissions'])->middleware('can:permissions.view');

        Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('can:audit-logs.view');
    });
});
