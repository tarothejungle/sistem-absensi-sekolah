<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AttendanceSessionController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceCorrectionController;
use App\Http\Controllers\AttendanceRecoveryController;
use App\Http\Controllers\BiometricLivenessController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ReportController;
use App\Models\User;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\InfalReportController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\HolidaySettingController;
use App\Http\Controllers\DutyScheduleController;
use App\Http\Controllers\WorkScheduleController;

Route::get('/', fn () => redirect()->route('login'));

Route::get('/login', [AuthController::class, 'showLogin'])->middleware('guest')->name('login');
Route::post('/login', [AuthController::class, 'login'])
    ->middleware(['guest', 'throttle:5,1'])
    ->name('login.process');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::get('/forgot-password', [PasswordResetController::class, 'showForgotForm'])
    ->name('password.request');

Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])
    ->middleware('throttle:5,1')
    ->name('password.email');

Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])
    ->name('password.reset');

Route::post('/reset-password', [PasswordResetController::class, 'resetPassword'])
    ->middleware('throttle:5,1')
    ->name('password.update');

Route::middleware(['auth', 'session.idle'])->group(function () {
    Route::post('/session/heartbeat', [AuthController::class, 'heartbeat'])
        ->name('session.heartbeat');

    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('active')->name('dashboard');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])
        ->middleware('active')
        ->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])
        ->middleware('active')
        ->name('notifications.readAll');

    Route::prefix('pwa/push')->middleware(['active', 'throttle:pwa-push'])->group(function () {
        Route::get('/public-key', [PushSubscriptionController::class, 'publicKey'])->name('pwa.push.public-key');
        Route::post('/subscribe', [PushSubscriptionController::class, 'store'])->name('pwa.push.subscribe');
        Route::delete('/subscribe', [PushSubscriptionController::class, 'destroy'])->name('pwa.push.unsubscribe');
    });

    Route::middleware(['active', 'role:' . implode(',', User::ATTENDANCE_ROLES)])->group(function () {
        Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::get('/biometric/status', [AttendanceController::class, 'biometricStatus'])
            ->middleware('throttle:biometric-status')
            ->name('biometric.status');
        Route::post('/biometric/liveness/challenges', [BiometricLivenessController::class, 'store'])
            ->middleware('throttle:liveness-challenge')
            ->name('biometric.liveness.challenges.store');
        Route::post('/attendance/check-in', [AttendanceController::class, 'checkIn'])
            ->middleware('throttle:attendance-check-in')
            ->name('attendance.checkin');
        Route::post('/attendance/check-out', [AttendanceController::class, 'checkOut'])
            ->middleware('throttle:attendance-check-out')
            ->name('attendance.checkout');
    });
    Route::get('/attendance/photos/{attendance}/{type}', [AttendanceController::class, 'photo'])
        ->middleware('active')
        ->whereIn('type', ['check-in', 'check-out'])
        ->name('attendance.photo.show');

    Route::middleware('active')->group(function () {
        Route::get('/leave', [LeaveRequestController::class, 'index'])->name('leave.index');
        Route::get('/leave/create', [LeaveRequestController::class, 'create'])->name('leave.create');
        Route::post('/leave', [LeaveRequestController::class, 'store'])->name('leave.store');
        Route::post('/leave/{leave}/approve', [LeaveRequestController::class, 'approve'])->name('leave.approve');
        Route::post('/leave/{leave}/reject', [LeaveRequestController::class, 'reject'])->name('leave.reject');

        Route::get('/leave/{leave}/attachment', [LeaveRequestController::class, 'showAttachment'])->name('leave.attachment.show');

        Route::get('/leave/{leave}/edit', [LeaveRequestController::class, 'edit'])->name('leave.edit');
        Route::put('/leave/{leave}', [LeaveRequestController::class, 'update'])->name('leave.update');
        Route::delete('/leave/{leave}', [LeaveRequestController::class, 'destroy'])->name('leave.destroy');

        Route::patch('/leave/{leave}/infal/approve', [LeaveRequestController::class, 'approveInfal'])->name('leave.infal.approve');
        Route::patch('/leave/{leave}/infal/reject', [LeaveRequestController::class, 'rejectInfal'])->name('leave.infal.reject');

        Route::post('/announcements/accept', [AnnouncementController::class, 'accept'])
            ->middleware('throttle:30,1')
            ->name('announcements.accept');

        Route::get('/infal-report', [InfalReportController::class, 'index'])->name('infal.report.index');
        Route::get('/infal-report/pdf', [InfalReportController::class, 'pdf'])->name('infal.report.pdf');
        Route::get('/infal-report/excel', [InfalReportController::class, 'excel'])->name('infal.report.excel');

        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::get('/profile/photo/{user}', [ProfileController::class, 'photo'])
            ->whereNumber('user')
            ->name('profile.photo.show');
        Route::post('/profile', [ProfileController::class, 'updateProfile'])->name('profile.update');

        Route::post('/profile/face-enrollment', [ProfileController::class, 'storeFaceEnrollment'])
            ->middleware('throttle:face-enrollment')
            ->name('profile.face-enrollment.store');

        Route::post('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

        Route::delete('/profile/photo', [ProfileController::class, 'deletePhoto'])->name('profile.photo.delete');
    });

    Route::prefix('attendance/corrections')->name('corrections.')->middleware('active')->group(function () {
        Route::middleware('role:super_admin,'.implode(',', User::ATTENDANCE_ROLES))->group(function () {
            Route::get('/', [AttendanceCorrectionController::class, 'index'])->name('index');
            Route::post('/{correction}/decision', [AttendanceCorrectionController::class, 'decide'])
                ->middleware('throttle:30,1')
                ->name('decide');
        });
        Route::post('/', [AttendanceCorrectionController::class, 'store'])
            ->middleware(['role:'.implode(',', User::ATTENDANCE_ROLES), 'throttle:10,1'])
            ->name('store');
        Route::middleware(['role:super_admin', 'throttle:10,1'])->group(function () {
            Route::post('/settings', [AttendanceCorrectionController::class, 'configure'])->name('settings');
            Route::post('/settings/reset-quota', [AttendanceCorrectionController::class, 'resetQuota'])->name('reset-quota');
        });
    });

    Route::middleware(['active', 'role:super_admin'])->group(function () {
        Route::prefix('admin/recovery')->name('admin.recovery.')->group(function () {
            Route::get('/', [AttendanceRecoveryController::class, 'index'])->name('index');
            Route::get('/template', [AttendanceRecoveryController::class, 'template'])->name('template');
            Route::get('/{batch}', [AttendanceRecoveryController::class, 'show'])->whereNumber('batch')->name('show');
            Route::middleware('throttle:10,1')->whereNumber('batch')->group(function () {
                Route::post('/', [AttendanceRecoveryController::class, 'preview'])->name('preview');
                Route::post('/{batch}/commit', [AttendanceRecoveryController::class, 'commit'])->name('commit');
                Route::post('/{batch}/cancel', [AttendanceRecoveryController::class, 'cancel'])->name('cancel');
            });
        });

        Route::prefix('admin/maintenance')->name('admin.maintenance.')->group(function () {
            Route::get('/', [MaintenanceController::class, 'index'])->name('index');
            Route::post('/', [MaintenanceController::class, 'start'])->name('start');
            Route::post('/end', [MaintenanceController::class, 'end'])->name('end');
            Route::post('/reviews/{review}', [MaintenanceController::class, 'resolve'])->whereNumber('review')->name('resolve');
        });

        Route::prefix('admin/announcements')->name('admin.announcements.')->group(function () {
            Route::get('/', [AnnouncementController::class, 'index'])->name('index');
            Route::post('/', [AnnouncementController::class, 'store'])->name('store');
            Route::put('/{announcement}', [AnnouncementController::class, 'update'])->name('update');
            Route::patch('/{announcement}/toggle', [AnnouncementController::class, 'toggle'])->name('toggle');
            Route::delete('/{announcement}', [AnnouncementController::class, 'destroy'])->name('destroy');
        });

        Route::get('/admin/teachers', [AdminController::class, 'teachers'])->name('admin.teachers');
        Route::get('/admin/teachers/create', [AdminController::class, 'createTeacher'])->name('admin.teachers.create');
        Route::post('/admin/teachers', [AdminController::class, 'storeTeacher'])->name('admin.teachers.store');
        Route::get('/admin/teachers/{teacher}/edit', [AdminController::class, 'editTeacher'])->name('admin.teachers.edit');
        Route::put('/admin/teachers/{teacher}', [AdminController::class, 'updateTeacher'])->name('admin.teachers.update');
        Route::delete('/admin/teachers/{teacher}/face-enrollment', [AdminController::class, 'deleteFaceEnrollment'])
            ->name('admin.teachers.face-enrollment.delete');
        Route::delete('/admin/teachers/bulk-delete', [AdminController::class, 'bulkDeleteTeachers'])->name('admin.teachers.bulk-delete');
        Route::delete('/admin/teachers/{teacher}', [AdminController::class, 'deleteTeacher'])->name('admin.teachers.delete');
        Route::get('/admin/teachers/export/excel', [AdminController::class, 'exportTeacherAccountsExcel'])->name('admin.teachers.export.excel');
        Route::get('/admin/teachers/export/pdf', [AdminController::class, 'exportTeacherAccountsPdf'])->name('admin.teachers.export.pdf');
        Route::get('/admin/teachers/export/qr-code', [AdminController::class, 'downloadLoginQrCode'])->name('admin.teachers.export.qr-code');

        Route::get('/admin/users', [AdminController::class, 'users'])->name('admin.users');
        Route::get('/admin/users/create', [AdminController::class, 'createUser'])->name('admin.users.create');
        Route::post('/admin/users', [AdminController::class, 'storeUser'])->name('admin.users.store');
        Route::get('/admin/users/{user}/edit', [AdminController::class, 'editUser'])->name('admin.users.edit');
        Route::put('/admin/users/{user}', [AdminController::class, 'updateUser'])->name('admin.users.update');
        Route::patch('/admin/users/{user}/toggle-status', [AdminController::class, 'toggleUserStatus'])->name('admin.users.toggle-status');
        Route::delete('/admin/users/bulk-delete', [AdminController::class, 'bulkDeleteUsers'])->name('admin.users.bulk-delete');
        Route::delete('/admin/users/{user}', [AdminController::class, 'deleteUser'])->name('admin.users.delete');

        Route::get('/admin/location', [AdminController::class, 'editLocation'])->name('admin.location');
        Route::post('/admin/location', [AdminController::class, 'updateLocation'])->name('admin.location.update');

        Route::get('/admin/attendance-sessions', [AttendanceSessionController::class, 'index'])
            ->name('admin.attendance-sessions.index');

        Route::get('/admin/attendance-sessions/create', [AttendanceSessionController::class, 'create'])
            ->name('admin.attendance-sessions.create');

        Route::post('/admin/attendance-sessions', [AttendanceSessionController::class, 'store'])
            ->name('admin.attendance-sessions.store');

        Route::get('/admin/attendance-sessions/{session}/edit', [AttendanceSessionController::class, 'edit'])
            ->name('admin.attendance-sessions.edit');

        Route::put('/admin/attendance-sessions/{session}', [AttendanceSessionController::class, 'update'])
            ->name('admin.attendance-sessions.update');

        Route::patch('/admin/attendance-sessions/{session}/toggle', [AttendanceSessionController::class, 'toggle'])
            ->name('admin.attendance-sessions.toggle');

        Route::delete('/admin/attendance-sessions/bulk-delete', [AttendanceSessionController::class, 'bulkDestroy'])
            ->name('admin.attendance-sessions.bulk-destroy');

        Route::delete('/admin/attendance-sessions/{session}', [AttendanceSessionController::class, 'destroy'])
            ->name('admin.attendance-sessions.destroy');

        Route::get('/admin/holidays', [HolidaySettingController::class, 'index'])
            ->name('admin.holidays.index');
        Route::post('/admin/holidays', [HolidaySettingController::class, 'store'])
            ->name('admin.holidays.store');
        Route::put('/admin/holidays/{holiday}', [HolidaySettingController::class, 'update'])
            ->name('admin.holidays.update');
        Route::patch('/admin/holidays/{holiday}/toggle', [HolidaySettingController::class, 'toggle'])
            ->name('admin.holidays.toggle');
        Route::delete('/admin/holidays/{holiday}', [HolidaySettingController::class, 'destroy'])
            ->name('admin.holidays.destroy');

        Route::get('/admin/duty-schedules', [DutyScheduleController::class, 'index'])
            ->name('admin.duty-schedules.index');
        Route::post('/admin/duty-schedules', [DutyScheduleController::class, 'store'])
            ->name('admin.duty-schedules.store');
        Route::put('/admin/duty-schedules/{dutySchedule}', [DutyScheduleController::class, 'update'])
            ->name('admin.duty-schedules.update');
        Route::patch('/admin/duty-schedules/{dutySchedule}/toggle', [DutyScheduleController::class, 'toggle'])
            ->name('admin.duty-schedules.toggle');
        Route::delete('/admin/duty-schedules/{dutySchedule}', [DutyScheduleController::class, 'destroy'])
            ->name('admin.duty-schedules.destroy');

        Route::get('/admin/work-schedules', [WorkScheduleController::class, 'index'])
            ->name('admin.work-schedules.index');
        Route::post('/admin/work-schedules/bulk', [WorkScheduleController::class, 'bulk'])
            ->name('admin.work-schedules.bulk');
        Route::put('/admin/work-schedules/{teacher}', [WorkScheduleController::class, 'update'])
            ->name('admin.work-schedules.update');
    });


    Route::middleware(['active', 'role:bendahara,super_admin'])->group(function () {
        Route::get('/payroll', [PayrollController::class, 'index'])->name('payroll.index');
        Route::post('/payroll/generate', [PayrollController::class, 'generate'])->name('payroll.generate');
        Route::post('/payroll/{period}/finalize', [PayrollController::class, 'finalize'])->name('payroll.finalize');
        Route::post('/payroll/{period}/reopen', [PayrollController::class, 'reopen'])->name('payroll.reopen');
        Route::get('/payroll/settings', [PayrollController::class, 'settings'])->name('payroll.settings');
        Route::post('/payroll/settings/bulk-update', [PayrollController::class, 'bulkUpdateSettings'])->name('payroll.settings.bulk-update');
        Route::post('/payroll/settings/{teacher}', [PayrollController::class, 'updateSetting'])->name('payroll.settings.update');
        Route::get('/payroll/{period}', [PayrollController::class, 'show'])->name('payroll.show');
        Route::get('/payroll/{period}/print', [PayrollController::class, 'print'])->name('payroll.print');
        Route::get('/payroll/{period}/slip/{item}', [PayrollController::class, 'slip'])->name('payroll.slip');
    });

    Route::middleware(['active', 'role:kepala_sekolah,super_admin'])->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export/excel', [ReportController::class, 'exportExcel'])->name('reports.export.excel');
        Route::get('/reports/export/pdf', [ReportController::class, 'exportPdf'])->name('reports.export.pdf');
        Route::get('/reports/stream/pdf', [ReportController::class, 'streamPdf'])->name('reports.stream.pdf');
        Route::get('/reports/download/pdf', [ReportController::class, 'downloadPdf'])->name('reports.download.pdf');
    });
});
