<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\AudioController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\LocationHistoryController;
use App\Http\Controllers\RouteController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\GroupController as AdminGroupController;
use App\Http\Controllers\Admin\MemberController as AdminMemberController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\PasswordController as AdminPasswordController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;

Route::get('/', [GroupController::class, 'home'])->name('home');
Route::get('/download/gmap.apk', [DownloadController::class, 'apk'])->name('apk.download');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login.form');
Route::post('/login', [AuthController::class, 'login'])->name('login');
Route::get('/register', [AuthController::class, 'showRegister'])->name('register.form');
Route::post('/register', [AuthController::class, 'register'])->name('register');
Route::get('/register/verify', [AuthController::class, 'showVerify'])->name('register.verify.form');
Route::post('/register/verify', [AuthController::class, 'verify'])->name('register.verify');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/map', [MapController::class, 'page'])->name('map.page');
    Route::post('/location-history/toggle', [LocationHistoryController::class, 'toggle'])->name('location-history.toggle');
    Route::post('/location-history/points', [LocationHistoryController::class, 'storePoint'])->name('location-history.points');
    Route::get('/location-history/dates', [LocationHistoryController::class, 'dates'])->name('location-history.dates');
    Route::get('/location-history/route', [LocationHistoryController::class, 'route'])->name('location-history.route');
    Route::get('/groups/create', [GroupController::class, 'showCreate'])->name('groups.create.form');
    Route::post('/groups/create', [GroupController::class, 'create'])->name('groups.create');
    Route::get('/groups/{group}/members', [GroupController::class, 'members'])->name('groups.members');
    Route::post('/groups/{group}/members', [GroupController::class, 'inviteMember'])->name('groups.members.invite');
    Route::delete('/groups/{group}/members/{member}', [GroupController::class, 'removeMember'])->name('groups.members.remove');
    Route::put('/groups/{group}', [GroupController::class, 'update'])->name('groups.update');
    Route::delete('/groups/{group}', [GroupController::class, 'destroy'])->name('groups.destroy');
    Route::post('/groups/{group}/leave', [GroupController::class, 'leave'])->name('groups.leave');
    Route::post('/group-invitations/{member}/accept', [GroupController::class, 'acceptInvite'])->name('groups.invites.accept');
    Route::post('/group-invitations/{member}/reject', [GroupController::class, 'rejectInvite'])->name('groups.invites.reject');
});

Route::get('/group/{group}', [MapController::class, 'show'])->name('map');
Route::post('/group/{group}/sync', [MapController::class, 'sync'])->name('group.sync');
Route::post('/api/location-history/points', [LocationHistoryController::class, 'storePointWithToken'])->name('location-history.points.api');
Route::post('/group/{group}/audio', [AudioController::class, 'upload'])->name('group.audio.upload');
Route::get('/group/{group}/audio', [AudioController::class, 'index'])->name('group.audio.index');
Route::get('/group/{group}/audio/all', [AudioController::class, 'all'])->name('group.audio.all');
Route::get('/group/{group}/audio/{audio}', [AudioController::class, 'serve'])->name('group.audio.serve');
Route::delete('/group/{group}/audio/{audio}', [AudioController::class, 'destroy'])->name('group.audio.destroy');

Route::post('/group/{group}/route', [RouteController::class, 'store'])->name('group.route.store');
Route::get('/group/{group}/route/geometry', [RouteController::class, 'geometry'])->name('group.route.geometry');
Route::get('/group/{group}/route/streets', [RouteController::class, 'streets'])->name('group.route.streets');
Route::delete('/group/{group}/route', [RouteController::class, 'clear'])->name('group.route.clear');

Route::post('/exit', [GroupController::class, 'exit'])->name('exit');

Route::prefix('admin-trsguiv')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->name('login.post');

    Route::middleware('admin')->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');
        Route::get('/settings', [AdminSettingsController::class, 'show'])->name('settings');
        Route::put('/settings', [AdminSettingsController::class, 'update'])->name('settings.update');
        Route::get('/', [AdminGroupController::class, 'index'])->name('groups');
        Route::get('/groups/settings', [AdminGroupController::class, 'settings'])->name('groups.settings');
        Route::put('/groups/settings', [AdminGroupController::class, 'updateSettings'])->name('groups.settings.update');
        Route::put('/groups/{group}', [AdminGroupController::class, 'update'])->name('groups.update');
        Route::delete('/groups/{group}', [AdminGroupController::class, 'destroy'])->name('groups.destroy');
        Route::get('/groups/{group}/audios', [AdminGroupController::class, 'audios'])->name('groups.audios');
        Route::delete('/groups/{group}/audios', [AdminGroupController::class, 'destroyAllAudios'])->name('groups.audios.destroy-all');
        Route::delete('/groups/{group}/audios/{audio}', [AdminGroupController::class, 'destroyAudio'])->name('groups.audios.destroy');
        Route::get('/users', [AdminUserController::class, 'index'])->name('users');
        Route::get('/users/settings', [AdminUserController::class, 'settings'])->name('users.settings');
        Route::put('/users/settings', [AdminUserController::class, 'updateSettings'])->name('users.settings.update');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
        Route::put('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
        Route::get('/members', [AdminMemberController::class, 'index'])->name('members');
        Route::put('/members/{member}', [AdminMemberController::class, 'update'])->name('members.update');
        Route::delete('/members/{member}', [AdminMemberController::class, 'destroy'])->name('members.destroy');
        Route::get('/password', [AdminPasswordController::class, 'show'])->name('password');
        Route::put('/password', [AdminPasswordController::class, 'update'])->name('password.update');
    });
});
