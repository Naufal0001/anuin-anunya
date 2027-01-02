<?php

use App\Http\Controllers\AcademicYearController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceRecapController;
use App\Http\Controllers\BiometricDeviceController;
use App\Http\Controllers\FamilyPortalController;
use App\Http\Controllers\ParentNotificationController;
use App\Http\Controllers\PermissionTemplateController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SchoolClassController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentParentController;
use App\Http\Controllers\TardinessController;
use App\Http\Controllers\TardinessSettingsController;
use App\Http\Controllers\ViolationCategoryController;
use App\Http\Controllers\ViolationController;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\SchoolAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::get('/', fn (Request $request) => $request->user() ? to_route(SchoolAccess::destination($request->user())) : Inertia::render('welcome'))->name('home');

Route::middleware(Features::enabled(Features::emailVerification()) ? ['auth', 'verified'] : ['auth'])->group(function () {
    Route::get('dashboard', function (Request $request) {
        $user = $request->user();
        if ($user->can('family-portal')) {
            return to_route('portal');
        }
        if ($request->boolean('verified') && ! $user->can('school-dashboard')) {
            return to_route('unassigned');
        }
        Gate::authorize('school-dashboard');

        return Inertia::render('dashboard', [
            'activeYear' => AcademicYear::where('is_active', true)->first(['name', 'semester']),
            'tasks' => $user->can('manage-accounts') ? [] : SchoolAccess::scope($user)->orderBy('c.name')->get(['p.class_id', 'c.name', 'p.action']),
            'actions' => SchoolAccess::ACTIONS,
        ]);
    })->name('dashboard');
    Route::get('reports', ReportController::class)->name('reports.index');
    Route::get('reports/export/{format}', ReportController::class)->whereIn('format', ['pdf', 'xlsx'])->middleware('signed')->name('reports.export');
    Route::middleware('can:manage-academic-years')->prefix('violation-categories')->controller(ViolationCategoryController::class)->group(function () {
        Route::get('/', 'index')->name('violation-categories.index');
        Route::post('/', 'save')->name('violation-categories.store');
        Route::put('{category}', 'save')->whereNumber('category')->name('violation-categories.update');
    });
    Route::prefix('classes/{schoolClass}/violations')->controller(ViolationController::class)->name('violations.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{violation}', 'show')->whereNumber('violation')->name('show');
        Route::patch('{violation}', 'update')->whereNumber('violation')->name('update');
    });
    Route::get('attendance-recap', AttendanceRecapController::class)->name('attendance.recap');
    Route::prefix('classes/{schoolClass}/attendance')->controller(AttendanceController::class)->name('attendance.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('{attendance}', 'update')->whereNumber('attendance')->name('update');
        Route::post('verify', 'verify')->name('verify');
    });
    Route::get('classes/{schoolClass}/pending-tardiness', [AttendanceController::class, 'queue'])->name('classes.pending-tardiness');
    Route::prefix('classes/{schoolClass}/tardiness/{attendance}')->whereNumber('attendance')->controller(TardinessController::class)->group(function () {
        Route::get('/', 'show')->name('tardiness.show');
        Route::post('/', 'store')->name('tardiness.store');
    });
    Route::middleware('can:manage-academic-years')->prefix('tardiness-settings')->controller(TardinessSettingsController::class)->group(function () {
        Route::get('/', 'index')->name('tardiness.settings');
        Route::post('schedule', 'schedule')->name('tardiness.schedule');
        Route::post('categories', 'save')->name('tardiness.categories.store');
        Route::put('categories/{category}', 'save')->whereNumber('category')->name('tardiness.categories.update');
    });
    Route::get('classes/{schoolClass}/attendance-queue', [AttendanceController::class, 'queue'])->name('classes.attendance-queue');

    Route::get('classes/{schoolClass}/students', function (Request $request, SchoolClass $schoolClass) {
        Gate::authorize('class-action', [$schoolClass->id, 'view']);
        $year = $schoolClass->academicYear;
        $start = $year->start_date->toDateString();
        $end = $year->end_date->toDateString();
        $request->validate(['date' => ['sometimes', 'date_format:Y-m-d', "after_or_equal:$start", "before_or_equal:$end"]]);
        $date = $request->input('date', $year->referenceDate());
        $historical = $date < now('Asia/Jakarta')->toDateString();
        $students = $schoolClass->placedStudents()->wherePivot('start_date', '<=', $date)->wherePivot('end_date', '>=', $date)
            ->when(! $historical, fn ($query) => $query->where('status', 'active'))->orderBy('full_name')->get(['students.id', 'full_name', 'status']);

        return Inertia::render('roster', ['name' => $schoolClass->name, 'students' => $students->pluck('full_name'), 'violationLinks' => $request->user()->can('class-action', [$schoolClass->id, 'violation']) && $date <= now('Asia/Jakarta')->toDateString() ? $students->map(fn ($s) => $s->status === 'active' ? route('violations.index', [$schoolClass, 'date' => $date, 'student' => $s->id]) : null) : [], 'date' => $date, 'start' => $start, 'end' => $end, 'historical' => $historical,
            'manageUrl' => $request->user()->can('manage-academic-years') ? '/classes?year='.$year->id.'&date='.$date.'&place='.$schoolClass->id : null]);
    })->name('classes.students');
    Route::middleware('can:family-portal')->controller(FamilyPortalController::class)->group(function () {
        Route::get('portal', 'index')->name('portal');
        Route::post('portal/{student}/messages/{message}/read', 'read')->whereNumber(['student', 'message'])->name('portal.read');
    });
    Route::middleware('can:manage-students')->prefix('parent-notifications')->controller(ParentNotificationController::class)->group(function () {
        Route::get('/', 'index')->name('parent-notifications.index');
        Route::post('{id}/retry', 'retry')->whereNumber('id')->name('parent-notifications.retry');
    });
    Route::middleware('can:manage-students')->prefix('students/{student}/parents')->name('students.parents.')->controller(StudentParentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'save')->name('store');
        Route::put('{link}', 'save')->whereNumber('link')->name('update');
        Route::delete('{link}', 'destroy')->whereNumber('link')->name('destroy');
    });
    Route::inertia('unassigned', 'unassigned')->name('unassigned');
    Route::middleware('can:manage-devices')->prefix('biometric-devices')->name('devices.')->controller(BiometricDeviceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'save')->name('store');
        Route::put('{device}', 'save')->whereNumber('device')->name('update');
        Route::get('template', 'template')->name('template');
        Route::post('preview', 'preview')->middleware('throttle:15,1')->name('preview');
        Route::post('confirm', 'confirm')->name('confirm');
        Route::delete('preview', 'cancel')->name('cancel');
        Route::get('imports/{log}', 'results')->whereNumber('log')->name('results');
    });
    Route::middleware('can:manage-academic-years')->controller(SchoolClassController::class)->group(function () {
        Route::get('classes', 'index')->name('classes.index');
        Route::post('academic-years/{year}/classes', 'save')->whereNumber('year')->name('academic-years.classes.store');
        Route::put('academic-years/{year}/classes/{class}', 'save')->whereNumber(['year', 'class'])->name('classes.update');
        Route::delete('academic-years/{year}/classes/{class}', 'destroy')->whereNumber(['year', 'class'])->name('classes.destroy');
    });
    Route::middleware('can:manage-academic-years')->prefix('academic-years')->name('academic-years.')
        ->controller(AcademicYearController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'save')->name('store');
            Route::put('{year}', 'save')->whereNumber('year')->name('update');
            Route::delete('{year}', 'destroy')->whereNumber('year')->name('destroy');
            Route::put('{year}/activate', 'activate')->whereNumber('year')->name('activate');
            Route::post('{year}/classes/{class}/placements', 'place')->whereNumber(['year', 'class'])->name('placements.store');
        });
    Route::middleware('can:manage-students')->controller(StudentController::class)->group(function () {
        Route::get('students', 'index')->name('students.index');
        Route::post('students', 'save')->name('students.store');
        Route::put('students/{student}', 'save')->whereNumber('student')->name('students.update');
    });
    Route::middleware('can:manage-accounts')->group(function () {
        Route::get('permission-templates', [PermissionTemplateController::class, 'index'])->name('permission-templates.index');
        Route::put('permission-templates/{type}', [PermissionTemplateController::class, 'update'])->middleware('throttle:10,1')->name('permission-templates.update');
        Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('accounts', [AccountController::class, 'save'])->middleware('throttle:10,1')->name('accounts.store');
        Route::delete('accounts/{user}/two-factor', [AccountController::class, 'resetTwoFactor'])->middleware('throttle:5,1')->name('accounts.two-factor.reset');
        Route::put('accounts/{user}/password', [AccountController::class, 'resetPassword'])->middleware('throttle:10,1')->name('accounts.password');
        Route::put('accounts/{user}', [AccountController::class, 'save'])->middleware('throttle:10,1')->name('accounts.update');
    });
});
require __DIR__.'/settings.php';
