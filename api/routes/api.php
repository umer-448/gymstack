<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FeeController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\OpsController;
use App\Http\Controllers\Api\PlatformController;
use App\Http\Controllers\Api\PublicController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login']);

    Route::get('public/join/{code}', [PublicController::class, 'join']);
    Route::post('public/join/{code}', [PublicController::class, 'submitJoin']);
    Route::get('public/pay/{token}', [PublicController::class, 'pay']);
    Route::post('public/pay/{token}', [PublicController::class, 'submitPay']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::patch('auth/profile', [AuthController::class, 'updateProfile']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::middleware('platform')->prefix('platform')->group(function () {
            Route::get('overview', [PlatformController::class, 'overview']);
            Route::get('plans', [PlatformController::class, 'plans']);
            Route::post('plans', [PlatformController::class, 'savePlan']);
            Route::get('gyms', [PlatformController::class, 'gyms']);
            Route::post('gyms', [PlatformController::class, 'storeGym']);
            Route::get('gyms/{gym}', [PlatformController::class, 'showGym']);
            Route::match(['post', 'patch'], 'gyms/{gym}', [PlatformController::class, 'updateGym']);
            Route::delete('gyms/{gym}', [PlatformController::class, 'destroyGym']);
            Route::post('gyms/{gym}/branches', [PlatformController::class, 'storeBranch']);
            Route::patch('gyms/{gym}/branches/{branch}', [PlatformController::class, 'updateBranch']);
            Route::delete('gyms/{gym}/branches/{branch}', [PlatformController::class, 'destroyBranch']);
            Route::delete('plans/{plan}', [PlatformController::class, 'destroyPlan']);
        });

        Route::middleware('gym.license')->group(function () {
            Route::get('dashboard', [OpsController::class, 'dashboard'])->middleware('permission:dashboard.view');
            Route::get('reports/{report}', [OpsController::class, 'report'])->middleware('permission:reports.view');

            Route::get('members', [MemberController::class, 'index'])->middleware('permission:members.view');
            Route::post('members', [MemberController::class, 'store'])->middleware('permission:members.manage');
            Route::get('members/{member}', [MemberController::class, 'show'])->middleware('permission:members.view');
            Route::match(['post', 'patch'], 'members/{member}', [MemberController::class, 'update'])->middleware('permission:members.manage');
            Route::delete('members/{member}', [MemberController::class, 'destroy'])->middleware('permission:members.manage');
            Route::post('members/{member}/activate', [MemberController::class, 'activate'])->middleware('permission:members.manage');
            Route::post('members/{member}/deactivate', [MemberController::class, 'deactivate'])->middleware('permission:members.manage');
            Route::post('members/{member}/freeze', [MemberController::class, 'freeze'])->middleware('permission:members.manage');
            Route::post('members/{member}/unfreeze', [MemberController::class, 'unfreeze'])->middleware('permission:members.manage');

            Route::get('fees', [FeeController::class, 'index'])->middleware('permission:fees.view');
            Route::post('fees', [FeeController::class, 'store'])->middleware('permission:fees.manage');
            Route::delete('fees/{fee}', [FeeController::class, 'destroy'])->middleware('permission:fees.manage');

            Route::get('packages', [OpsController::class, 'packages'])->middleware('permission:packages.view');
            Route::post('packages', [OpsController::class, 'savePackage'])->middleware('permission:packages.manage');
            Route::delete('packages/{package}', [OpsController::class, 'destroyPackage'])->middleware('permission:packages.manage');
            Route::get('visitors', [OpsController::class, 'visitors'])->middleware('permission:visitors.view');
            Route::post('visitors', [OpsController::class, 'saveVisitor'])->middleware('permission:visitors.manage');
            Route::delete('visitors/{visitor}', [OpsController::class, 'destroyVisitor'])->middleware('permission:visitors.manage');
            Route::get('enquiries', [OpsController::class, 'enquiries'])->middleware('permission:enquiries.view');
            Route::post('enquiries', [OpsController::class, 'saveEnquiry'])->middleware('permission:enquiries.manage');
            Route::delete('enquiries/{enquiry}', [OpsController::class, 'destroyEnquiry'])->middleware('permission:enquiries.manage');
            Route::get('requests', [OpsController::class, 'requests'])->middleware('permission:requests.view');
            Route::post('requests/{memberRequest}/review', [OpsController::class, 'reviewRequest'])->middleware('permission:requests.manage');
            Route::get('services', [OpsController::class, 'services'])->middleware('permission:services.view');
            Route::post('services', [OpsController::class, 'saveService'])->middleware('permission:services.manage');
            Route::delete('services/{service}', [OpsController::class, 'destroyService'])->middleware('permission:services.manage');
            Route::get('sessions', [OpsController::class, 'sessions'])->middleware('permission:sessions.view');
            Route::post('sessions', [OpsController::class, 'saveSession'])->middleware('permission:sessions.manage');
            Route::delete('sessions/{trainingSession}', [OpsController::class, 'destroySession'])->middleware('permission:sessions.manage');
            Route::get('users', [OpsController::class, 'users'])->middleware('permission:users.view');
            Route::post('users', [OpsController::class, 'saveUser'])->middleware('permission:users.manage');
            Route::delete('users/{staff}', [OpsController::class, 'destroyUser'])->middleware('permission:users.manage');
            Route::get('roles', [OpsController::class, 'roles'])->middleware('permission:roles.manage');
            Route::post('roles', [OpsController::class, 'saveRole'])->middleware('permission:roles.manage');
            Route::delete('roles/{role}', [OpsController::class, 'destroyRole'])->middleware('permission:roles.manage');
            Route::get('petty', [OpsController::class, 'petty'])->middleware('permission:petty.view');
            Route::post('petty', [OpsController::class, 'savePetty'])->middleware('permission:petty.manage');
            Route::delete('petty/{petty}', [OpsController::class, 'destroyPetty'])->middleware('permission:petty.manage');
            Route::get('banks', [OpsController::class, 'banks'])->middleware('permission:settings.manage');
            Route::post('banks', [OpsController::class, 'saveBank'])->middleware('permission:settings.manage');
            Route::delete('banks/{bank}', [OpsController::class, 'destroyBank'])->middleware('permission:settings.manage');
            Route::get('devices', [OpsController::class, 'devices'])->middleware('permission:devices.manage');
            Route::post('devices', [OpsController::class, 'saveDevice'])->middleware('permission:devices.manage');
            Route::delete('devices/{device}', [OpsController::class, 'destroyDevice'])->middleware('permission:devices.manage');
            Route::get('attendance', [OpsController::class, 'attendance'])->middleware('permission:attendance.view');
            Route::post('attendance', [OpsController::class, 'markAttendance'])->middleware('permission:attendance.manage');
            Route::delete('attendance/{attendance}', [OpsController::class, 'destroyAttendance'])->middleware('permission:attendance.manage');
            Route::get('settings', [OpsController::class, 'settings'])->middleware('permission:settings.manage');
            Route::patch('settings', [OpsController::class, 'saveSettings'])->middleware('permission:settings.manage');
            Route::get('activity', [OpsController::class, 'activity'])->middleware('permission:activity.view');

            Route::get('imports', [ImportController::class, 'index'])->middleware('permission:import.manage');
            Route::post('imports/json', [ImportController::class, 'json'])->middleware('permission:import.manage');
            Route::post('imports/tecgym', [ImportController::class, 'pull'])->middleware('permission:import.manage');
            Route::get('exports/gym', [ImportController::class, 'export'])->middleware('permission:import.manage');
        });
    });
});
