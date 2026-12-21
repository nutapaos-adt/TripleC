<?php

use App\Http\Controllers\Admin\CaseTypeController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\CarePlanController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ErReferController;
use App\Http\Controllers\FollowUpController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\Reports\MonthlyReportController;
use App\Http\Controllers\Reports\MonthlyReportManualController;
use App\Http\Controllers\Reports\VisitSummaryController;
use App\Http\Controllers\SatisfactionSurveyController;
use App\Http\Controllers\WardController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])->name('dashboard');
Route::get('/dashboard/patients', [DashboardController::class, 'monthlyPatients'])
    ->middleware(['auth', 'verified', 'role:home_visit_team,admin'])->name('dashboard.patients');
Route::get('/dashboard/daily-sheet', [DashboardController::class, 'dailySheet'])
    ->middleware(['auth', 'verified', 'role:home_visit_team,admin'])->name('dashboard.daily-sheet');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/referrals/zone-lookup', [ReferralController::class, 'zoneLookup'])->name('referrals.zone-lookup');
    Route::get('/referrals/duplicate-check', [ReferralController::class, 'duplicateCheck'])->name('referrals.duplicate-check');
    Route::post('/referrals/tracer-lookup', [ReferralController::class, 'tracerLookup'])->name('referrals.tracer-lookup');
    Route::resource('referrals', ReferralController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::get('/referrals/{referral}/attachments/{attachment}', [ReferralController::class, 'downloadAttachment'])
        ->name('referrals.attachments.download');

    Route::post('/referrals/{referral}/ai-summary', [ReferralController::class, 'generateAiSummary'])
        ->name('referrals.ai-summary');
    Route::get('/referrals/{referral}/care-plan', [ReferralController::class, 'showCarePlan'])
        ->name('referrals.care-plan');
    Route::post('/referrals/{referral}/care-plan', [ReferralController::class, 'confirmCarePlan'])
        ->name('referrals.care-plan.confirm');
    Route::get('/referrals/{referral}/care-plan/print', [ReferralController::class, 'printCarePlan'])
        ->name('referrals.care-plan.print');
    Route::put('/referrals/{referral}/care-plan/summary', [ReferralController::class, 'updateCarePlanSummary'])
        ->name('referrals.care-plan.summary');

    Route::get('/care-plan/pending', [CarePlanController::class, 'pending'])
        ->middleware('role:home_visit_team,admin')->name('care-plan.pending');

    Route::get('/follow-up-plans', [FollowUpController::class, 'index'])->name('follow-up-plans.index');

    Route::get('/health-facilities/search', [\App\Http\Controllers\HealthFacilityController::class, 'search'])
        ->middleware('role:home_visit_team,admin')->name('health-facilities.search');

    Route::get('/follow-up-plans/{plan}/record', [FollowUpController::class, 'createRecord'])
        ->name('follow-up-plans.record.create');
    Route::post('/follow-up-plans/{plan}/record', [FollowUpController::class, 'storeRecord'])
        ->name('follow-up-plans.record.store');

    Route::get('/follow-up-plans/{plan}/record/edit', [FollowUpController::class, 'editRecord'])
        ->middleware('role:home_visit_team,admin')->name('follow-up-plans.record.edit');
    Route::put('/follow-up-plans/{plan}/record', [FollowUpController::class, 'updateRecord'])
        ->middleware('role:home_visit_team,admin')->name('follow-up-plans.record.update');
    Route::get('/follow-up-plans/{plan}/review', [FollowUpController::class, 'review'])
        ->name('follow-up-plans.review');
    Route::post('/follow-up-plans/{plan}/analyze', [FollowUpController::class, 'analyzeRecord'])
        ->name('follow-up-plans.analyze');
    Route::get('/follow-up-plans/{plan}/analysis-status', [FollowUpController::class, 'analysisStatus'])
        ->name('follow-up-plans.analysis-status');
    Route::post('/follow-up-plans/{plan}/decision', [FollowUpController::class, 'confirmDecision'])
        ->name('follow-up-plans.decision');
    Route::post('/follow-up-plans/{plan}/zone-decision', [FollowUpController::class, 'decideZoneChange'])
        ->middleware('role:home_visit_team,admin')->name('follow-up-plans.zone-decision');
    Route::post('/follow-up-plans/{plan}/decision/amend', [FollowUpController::class, 'amendDecision'])
        ->middleware('role:admin')->name('follow-up-plans.decision.amend');
    Route::post('/follow-up-plans/{plan}/record/void', [FollowUpController::class, 'voidRecord'])
        ->middleware('role:home_visit_team,admin')->name('follow-up-plans.record.void');
    Route::post('/referrals/{referral}/milestone-plan', [ReferralController::class, 'createMilestonePlan'])
        ->middleware('role:home_visit_team,admin')->name('referrals.milestone-plan');
    Route::post('/follow-up-plans/{plan}/cancel', [FollowUpController::class, 'cancelPlan'])
        ->middleware('role:home_visit_team,admin')->name('follow-up-plans.cancel');
    Route::post('/follow-up-plans/{plan}/reschedule', [FollowUpController::class, 'reschedule'])
        ->middleware('role:home_visit_team,admin')->name('follow-up-plans.reschedule');

    Route::get('/ward/visit-results', [WardController::class, 'visitResults'])->name('ward.visit-results');
    Route::get('/ward/visit-results/{referral}', [WardController::class, 'showResults'])->name('ward.visit-results.show');

    Route::get('/reports/visit-summary', [VisitSummaryController::class, 'show'])->name('reports.visit-summary');
    Route::get('/reports/monthly', [MonthlyReportController::class, 'show'])->name('reports.monthly');
    Route::get('/reports/monthly/dm-copd', [MonthlyReportController::class, 'dmCopdCases'])->name('reports.monthly.dm-copd');
    Route::post('/reports/monthly/dm-copd/{referral}', [MonthlyReportController::class, 'dmCopdAnalyze'])->whereNumber('referral')->name('reports.monthly.dm-copd.analyze');
    Route::middleware('role:home_visit_team,admin')->prefix('/reports/monthly')->name('reports.monthly.')->group(function () {
        Route::post('/satisfaction-manual', [MonthlyReportManualController::class, 'storeSatisfaction'])->name('satisfaction-manual.store');
        Route::delete('/satisfaction-manual/{score}', [MonthlyReportManualController::class, 'destroySatisfaction'])->whereNumber('score')->name('satisfaction-manual.destroy');
        Route::post('/dm-copd-manual', [MonthlyReportManualController::class, 'storeDmCopd'])->name('dm-copd-manual.store');
        Route::delete('/dm-copd-manual/{entry}', [MonthlyReportManualController::class, 'destroyDmCopd'])->whereNumber('entry')->name('dm-copd-manual.destroy');
        Route::post('/dm-copd/{referral}/hide', [MonthlyReportManualController::class, 'hideDmCopd'])->whereNumber('referral')->name('dm-copd.hide');
        Route::post('/dm-copd/{referral}/restore', [MonthlyReportManualController::class, 'restoreDmCopd'])->whereNumber('referral')->name('dm-copd.restore');
    });
    Route::post('/reports/monthly/photos', [MonthlyReportController::class, 'storePhoto'])->name('reports.monthly.photos.store');
    Route::get('/reports/monthly/photos/{photo}', [MonthlyReportController::class, 'showPhoto'])->name('reports.monthly.photos.show');
    Route::delete('/reports/monthly/photos/{photo}', [MonthlyReportController::class, 'destroyPhoto'])->name('reports.monthly.photos.destroy');

    Route::middleware('role:home_visit_team,admin')->group(function () {
        Route::get('/satisfaction-surveys', [SatisfactionSurveyController::class, 'index'])
            ->name('satisfaction-surveys.index');
        Route::get('/satisfaction-surveys/create', [SatisfactionSurveyController::class, 'create'])
            ->name('satisfaction-surveys.create');
        Route::post('/satisfaction-surveys', [SatisfactionSurveyController::class, 'store'])
            ->name('satisfaction-surveys.store');
        Route::get('/satisfaction-surveys/{satisfactionSurvey}', [SatisfactionSurveyController::class, 'show'])
            ->name('satisfaction-surveys.show');
    });

    // ติดตามผู้ป่วย Refer out ของห้องฉุกเฉิน — แอดมิน + ward_staff ของ ward "ห้องฉุกเฉิน" เท่านั้น (คนอื่น 403)
    Route::middleware(\App\Http\Middleware\EnsureCanUseErRefer::class)->prefix('er-refers')->name('er-refers.')->group(function () {
        Route::get('/', [ErReferController::class, 'index'])->name('index');
        Route::get('/create', [ErReferController::class, 'create'])->name('create');
        Route::post('/', [ErReferController::class, 'store'])->name('store');
        Route::get('/zone-lookup', [ErReferController::class, 'zoneLookup'])->name('zone-lookup');
        Route::get('/print-blank', [ErReferController::class, 'printBlank'])->name('print-blank');
        Route::get('/{erRefer}', [ErReferController::class, 'show'])->whereNumber('erRefer')->name('show');
        Route::get('/{erRefer}/call', [ErReferController::class, 'callCreate'])->whereNumber('erRefer')->name('call.create');
        Route::post('/{erRefer}/call', [ErReferController::class, 'callStore'])->whereNumber('erRefer')->name('call.store');
        Route::post('/{erRefer}/second-due', [ErReferController::class, 'secondDue'])->whereNumber('erRefer')->name('second-due');
        Route::get('/{erRefer}/print', [ErReferController::class, 'print'])->whereNumber('erRefer')->name('print');
        Route::post('/{erRefer}/forward', [ErReferController::class, 'forward'])->whereNumber('erRefer')->name('forward');
    });

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/case-types', [CaseTypeController::class, 'index'])->name('case-types.index');
        Route::get('/case-types/create', [CaseTypeController::class, 'create'])->name('case-types.create');
        Route::post('/case-types', [CaseTypeController::class, 'store'])->name('case-types.store');
        Route::get('/case-types/{caseType}/edit', [CaseTypeController::class, 'edit'])->name('case-types.edit');
        Route::put('/case-types/{caseType}', [CaseTypeController::class, 'update'])->name('case-types.update');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    });
});

// ลิงก์ตอบแบบประเมินความพึงพอใจด้วยตนเอง (สแกน QR) — ไม่ต้อง login เพราะเป็นผู้ป่วย/ญาติ
// ใช้ token แบบ opaque แทนการส่ง HN/ชื่อผ่าน query string (DESIGN.md §4.5 ห้ามส่งข้อมูลผู้ป่วยผ่าน URL)
Route::get('/s/{token}', [SatisfactionSurveyController::class, 'showByToken'])->name('satisfaction-surveys.token.show');
Route::post('/s/{token}', [SatisfactionSurveyController::class, 'submitByToken'])->name('satisfaction-surveys.token.submit');

require __DIR__.'/auth.php';
