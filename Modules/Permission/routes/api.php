<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Permission\Http\Controllers\StaffController;

Route::post('auth/user/invitations/accept', [StaffController::class, 'accept'])->middleware('throttle:account');

Route::prefix('v1')->middleware(['auth:api', 'throttle:60,1,panel'])->group(function () {
    Route::get('me', fn (Request $r) => ['user' => $r->user(), 'roles' => $r->user()->getRoleNames(),
        'permissions' => $r->user()->hasRole('SuperAdmin') ? config('panel.permissions') : $r->user()->getAllPermissions()->pluck('name'),
        'installation_mode' => config('installations.mode'),
        'commerce_enabled' => config('panel.commerce') && config('installations.mode') === 'store',
    ]);
    Route::patch('me/admin-account', [StaffController::class, 'self'])->middleware('throttle:5,1,credentials');
    Route::get('admin/staff', [StaffController::class, 'index'])->can('staff.manage');
    Route::get('admin/roles', [StaffController::class, 'roles'])->can('staff.manage');
    Route::post('admin/staff', [StaffController::class, 'store'])->can('staff.manage');
    Route::post('admin/staff/{user}/invite', [StaffController::class, 'invite'])->can('staff.manage')->middleware('throttle:5,1,invite');
    Route::put('admin/staff/{user}/access', [StaffController::class, 'access'])->can('staff.manage');
    Route::get('admin/audit', fn () => DB::table('panel_audits')->latest('id')->paginate(25))->can('audit.view');
});
