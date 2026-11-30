<?php

use App\Http\Controllers\Api\V1\Admin\ActivityLogController;
use App\Http\Controllers\Api\V1\Admin\AdminUserController;
use App\Http\Controllers\Api\V1\Admin\ClientController as AdminClientController;
use App\Http\Controllers\Api\V1\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\V1\Admin\EnvoiController as AdminEnvoiController;
use App\Http\Controllers\Api\V1\Admin\SecurityController;
use App\Http\Controllers\Api\V1\Admin\StatistiquesController as AdminStatistiquesController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\EnvoiController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\TrackingController;
use Illuminate\Support\Facades\Route;

// Préfixe /api ajouté par Laravel ; /v1 ajouté ici → /api/v1/...
Route::prefix('v1')->group(function () {

    // Public
    Route::get('/meta/tarifs', [MetaController::class, 'tarifs']);
    Route::get('/suivi/{numero}', [TrackingController::class, 'show'])->middleware('throttle:20,1');

    // Authentification
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
        });
    });

    // Espace admin (ADMIN et SUPER_ADMIN). Les routes sont ajoutées aux sous-étapes 2.2 et suivantes ;
    // la gestion des admins et le journal de sécurité seront dans un sous-groupe role:SUPER_ADMIN.
    Route::prefix('admin')->middleware(['auth:sanctum', 'role:ADMIN|SUPER_ADMIN'])->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index']);

        Route::get('/envois', [AdminEnvoiController::class, 'index']);
        Route::get('/envois/{id}', [AdminEnvoiController::class, 'show'])->whereNumber('id')->name('api.v1.admin.envois.show');
        Route::patch('/envois/{id}/statut', [AdminEnvoiController::class, 'updateStatut'])->whereNumber('id');
        Route::patch('/envois/{id}/paiement', [AdminEnvoiController::class, 'updatePaiement'])->whereNumber('id');

        Route::get('/clients', [AdminClientController::class, 'index']);
        Route::get('/clients/{id}', [AdminClientController::class, 'show'])->whereNumber('id');

        Route::get('/statistiques', [AdminStatistiquesController::class, 'index']);

        // Révocation de tokens : ADMIN et SUPER_ADMIN (un ADMIN ne touche pas aux tokens d'un SUPER_ADMIN : 403)
        Route::get('/security/users/{id}/tokens', [SecurityController::class, 'tokens'])->whereNumber('id');
        Route::delete('/security/tokens/{id}', [SecurityController::class, 'revoquer'])->whereNumber('id');
        Route::delete('/security/users/{id}/tokens', [SecurityController::class, 'revoquerTous'])->whereNumber('id');

        // SUPER_ADMIN uniquement
        Route::middleware('role:SUPER_ADMIN')->group(function () {
            Route::get('/admins', [AdminUserController::class, 'index']);
            Route::post('/admins', [AdminUserController::class, 'store']);
            Route::delete('/admins/{id}', [AdminUserController::class, 'destroy'])->whereNumber('id');

            Route::get('/activity-logs', [ActivityLogController::class, 'index']);
            Route::get('/security/alerts', [SecurityController::class, 'alertes']);
        });
    });

    // Espace client
    Route::middleware(['auth:sanctum', 'role:CLIENT'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('api.v1.dashboard');

        Route::get('/envois', [EnvoiController::class, 'index']);
        Route::post('/envois', [EnvoiController::class, 'store']);
        Route::post('/envois/simulation', [EnvoiController::class, 'simulation']);
        Route::get('/envois/{id}', [EnvoiController::class, 'show'])->whereNumber('id')->name('api.v1.envois.show');

        Route::put('/profil', [ProfileController::class, 'update']);
        Route::put('/profil/password', [ProfileController::class, 'updatePassword']);
    });
});
