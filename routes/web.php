<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\AssetCategoryController;
use App\Http\Controllers\Admin\AssetController as AdminAssetController;
use App\Http\Controllers\Admin\AttendanceReportController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\ClockAttemptController;
use App\Http\Controllers\Admin\ConductController as AdminConductController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\HrReportController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\LeaveRegisterController;
use App\Http\Controllers\Admin\LeaveRestrictedPeriodController;
use App\Http\Controllers\Admin\LeaveTypeController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\OffenceController;
use App\Http\Controllers\Admin\OrganogramController as AdminOrganogramController;
use App\Http\Controllers\Admin\PayrollController;
use App\Http\Controllers\Admin\PayrollSettingsController;
use App\Http\Controllers\Admin\PensionController;
use App\Http\Controllers\Admin\PolicyController as AdminPolicyController;
use App\Http\Controllers\Admin\PublicHolidayController;
use App\Http\Controllers\Admin\RecommendationDeskController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\RequestSettingsController;
use App\Http\Controllers\Admin\RequisitionController as AdminRequisitionController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SalaryController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Admin\UserPayrollSettingsController;
use App\Http\Controllers\AnnouncementController as PublicAnnouncementController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\BankAccountController;
use App\Http\Controllers\BreakController;
use App\Http\Controllers\ClockController;
use App\Http\Controllers\ConductController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LatenessRequestController;
use App\Http\Controllers\LeaveDocumentController;
use App\Http\Controllers\LeaveEvidenceController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\OnBehalfRequestController;
use App\Http\Controllers\OrganogramController;
use App\Http\Controllers\OutOfOfficeController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PayslipController;
use App\Http\Controllers\PolicyController;
use App\Http\Controllers\Profile\AddressController;
use App\Http\Controllers\Profile\BankDetailsController;
use App\Http\Controllers\Profile\ProfileController;
use App\Http\Controllers\Profile\ProfilePhotoController;
use App\Http\Controllers\Profile\RelationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportEvidenceController;
use App\Http\Controllers\RequisitionController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\Settings\NotificationSettingsController;
use App\Http\Controllers\Settings\PushTokenController;
use App\Http\Controllers\TerminationRecommendationController;
use App\Http\Controllers\TourController;
use App\Http\Controllers\WhatsNewController;
use App\Http\Controllers\WhoIsAwayController;
use App\Http\Controllers\WorkLocationController;
use App\Http\Middleware\ResolveProfileSubject;
use Illuminate\Support\Facades\Route;

// The {importer} parameter is bound in AppServiceProvider, not here: a
// binding in this file is skipped once routes are cached.

Route::redirect('/', '/dashboard')->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:10,1');

    // No sign-up: accounts are made by the people team, so nobody can put
    // themselves on the staff list. The way in is the link they are emailed.
    Route::get('invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invitation/{token}', [InvitationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('invitation.store');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:reset-password')
        ->name('password.store');
});

Route::middleware(['auth', 'active', 'profile-complete'])->group(function (): void {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('attendance', [AttendanceController::class, 'index'])
        ->middleware('clocks-in')
        ->name('attendance.index');

    // The noticeboard, for the staff it is addressed to. An administrator
    // writes notices rather than reads them, and has the fuller list of
    // drafts and expiries at admin/announcements.
    Route::get('announcements', [PublicAnnouncementController::class, 'index'])
        ->middleware('clocks-in')
        ->name('announcements.index');

    // Who the company is missing today, open to everyone: cover is easier to
    // arrange when you can see who is out.
    Route::get('away', [WhoIsAwayController::class, 'index'])->name('away.index');

    // Staff who signed up before a site existed claim one here.
    Route::post('work-location', [WorkLocationController::class, 'store'])
        ->middleware('clocks-in')
        ->name('work-location.store');

    Route::post('clock/{type}', [ClockController::class, 'store'])
        ->whereIn('type', ['in', 'out'])
        ->middleware(['throttle:20,1', 'clocks-in'])
        ->name('clock.store');

    // Breaks are taken while already checked onto site, so they carry no
    // geofence of their own.
    Route::post('break/{action}', [BreakController::class, 'store'])
        ->whereIn('action', ['start', 'end'])
        ->middleware(['throttle:20,1', 'clocks-in'])
        ->name('break.store');

    // The document behind a request, which an approver has to be able to open
    // as well as the person it belongs to. It sits outside the group below
    // because an administrator does not work a shift but may still be asked
    // to rule on one.
    Route::get('leave/{leave}/evidence', [LeaveEvidenceController::class, 'show'])
        ->name('leave.evidence');

    // Documents added after booking: a medical record following a photo of
    // the medicine, or one an approver asked for. Adding one leaves the
    // request where it is in the chain.
    Route::post('leave/{leave}/documents', [LeaveDocumentController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('leave.documents.store');
    Route::get('leave/{leave}/documents/{document}', [LeaveDocumentController::class, 'show'])
        ->name('leave.documents.show');
    Route::post('leave/{leave}/documents/ask', [LeaveDocumentController::class, 'ask'])
        ->middleware('throttle:20,1')
        ->name('leave.documents.ask');

    // Somebody's own payslips. An administrator draws no salary here, so
    // these were an empty list rather than a page; payroll is at
    // admin/payroll and is the side of it they have.
    Route::middleware('clocks-in')->group(function (): void {
        Route::get('payslips', [PayslipController::class, 'index'])->name('payslips.index');
        Route::get('payslips/{payslip}', [PayslipController::class, 'show'])->name('payslips.show');
        Route::get('payslips/{payslip}/pdf', [PayslipController::class, 'pdf'])->name('payslips.pdf');
    });

    // Putting it to the people team that somebody should be let go. Heads of
    // department only for now, checked in the controller and form request
    // since headship comes from the department rather than a permission.
    Route::get('recommendations', [TerminationRecommendationController::class, 'index'])
        ->name('recommendations.index');
    Route::post('recommendations', [TerminationRecommendationController::class, 'store'])
        ->name('recommendations.store');
    Route::delete('recommendations/{recommendation}', [TerminationRecommendationController::class, 'destroy'])
        ->name('recommendations.destroy');

    // Which walkthroughs somebody has been shown. Kept on their record so a
    // tour seen on a laptop does not reappear on a phone.
    Route::post('tours', [TourController::class, 'store'])->name('tours.store');
    Route::delete('tours', [TourController::class, 'destroy'])->name('tours.destroy');

    // Who reports to whom, for the staff who need to know who to ask. An
    // administrator has the same chart at admin/departments, where it can
    // be rearranged rather than only read.
    Route::get('organogram', [OrganogramController::class, 'index'])
        ->middleware('clocks-in')
        ->name('organogram.index');

    // The handbook and the policies under it, for the staff they bind: a
    // rule nobody can look up is not a rule anybody can follow. An
    // administrator keeps the library at admin/policies instead.
    Route::middleware('clocks-in')->group(function (): void {
        Route::get('policies', [PolicyController::class, 'index'])->name('policies.index');
        Route::get('policies/{policy}/file', [PolicyController::class, 'show'])->name('policies.file');
    });

    // Raising an incident is open to everyone who signs in, admins included:
    // there is no group of staff whose concerns the company does not want to
    // hear. It sits outside the `clocks-in` group below for that reason.
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::post('reports', [ReportController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('reports.store');

    // Guarded on the row rather than by a permission: the person who filed a
    // report can open their own attachment, and so can the reports desk.
    Route::get('reports/{report}/evidence', [ReportEvidenceController::class, 'show'])
        ->name('reports.evidence');

    // Looks a bank account up as it is typed, for a profile's own account or
    // the payee on a requisition. Throttled: each call is a request to
    // Paystack on the company's key.
    Route::post('bank-accounts/resolve', [BankAccountController::class, 'resolve'])
        ->middleware('throttle:20,1')
        ->name('bank-accounts.resolve');

    // Money asked for ahead of spending it, and the retirement that accounts
    // for it. Open to everyone who signs in: admins buy things too.
    Route::get('requisitions', [RequisitionController::class, 'index'])->name('requisitions.index');
    Route::post('requisitions', [RequisitionController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('requisitions.store');
    Route::delete('requisitions/{requisition}', [RequisitionController::class, 'destroy'])->name('requisitions.destroy');
    Route::post('requisitions/{requisition}/retirement', [RequisitionController::class, 'retire'])->name('requisitions.retire');

    // A quote or receipt, checked on the row: the requester and finance only.
    Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');

    // Equipment the company has handed to the person asking.
    Route::get('assets', [AssetController::class, 'index'])
        ->middleware('clocks-in')
        ->name('assets.index');

    // The queries, warnings and confirmations somebody has been issued. Every
    // route checks the row belongs to the person asking.
    Route::middleware('clocks-in')->group(function (): void {
        Route::get('conduct', [ConductController::class, 'index'])->name('conduct.index');
        Route::post('conduct/{action}/respond', [ConductController::class, 'respond'])->name('conduct.respond');
        Route::post('conduct/{action}/acknowledge', [ConductController::class, 'acknowledge'])->name('conduct.acknowledge');
    });

    // Reviewing a colleague's work is open to everyone who signs in. Where the
    // reviewer stands to the subject decides who reads it, not whether it may
    // be written: somebody with no tie to them is heard, by HR alone.
    Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');
    Route::post('reviews', [ReviewController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('reviews.store');

    // Requests are raised by the people who work a shift, so admins, who do
    // not, only see the settings and the approval inbox.
    Route::middleware('clocks-in')->group(function (): void {
        Route::get('leave', [LeaveRequestController::class, 'index'])->name('leave.index');
        Route::post('leave', [LeaveRequestController::class, 'store'])->name('leave.store');
        Route::put('leave/{leave}', [LeaveRequestController::class, 'update'])->name('leave.update');
        Route::delete('leave/{leave}', [LeaveRequestController::class, 'destroy'])->name('leave.destroy');

        Route::get('lateness', [LatenessRequestController::class, 'index'])->name('lateness.index');
        Route::post('lateness', [LatenessRequestController::class, 'store'])->name('lateness.store');
        Route::delete('lateness/{lateness}', [LatenessRequestController::class, 'destroy'])->name('lateness.destroy');

        Route::get('out-of-office', [OutOfOfficeController::class, 'index'])->name('out-of-office.index');
        Route::post('out-of-office', [OutOfOfficeController::class, 'store'])->name('out-of-office.store');
        Route::delete('out-of-office/{outOfOffice}', [OutOfOfficeController::class, 'destroy'])
            ->name('out-of-office.destroy');
    });

    // Guarded by `approver` rather than the permission directly: a member of
    // staff named as relief officer reaches this page on the strength of the
    // cover they owe, holding no approval rights of their own. The middleware
    // still follows the roles page, since canApprove() reads the permission.
    Route::middleware('approver')->group(function (): void {
        Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::post('approvals/{module}/{id}', [ApprovalController::class, 'store'])
            ->whereIn('module', ['leave', 'lateness', 'out_of_office'])
            ->whereNumber('id')
            ->name('approvals.store');

        // An approver filing a request for a member of staff who cannot file
        // it themselves. Guarded again in the form request, since a relief
        // officer reaches this group without approval rights.
        Route::post('approvals/on-behalf/leave', [OnBehalfRequestController::class, 'leave'])
            ->name('approvals.on-behalf.leave');
        Route::post('approvals/on-behalf/lateness', [OnBehalfRequestController::class, 'lateness'])
            ->name('approvals.on-behalf.lateness');
    });

    // The employee's own HR record. Reachable with the profile half-filled,
    // since this is where they go to finish it, but not by an administrator:
    // they are not on the payroll and have no record to keep.
    Route::prefix('profile')->name('profile.')->middleware('clocks-in')->group(function (): void {
        Route::get('/', [ProfileController::class, 'edit'])->name('edit');
        Route::get('setup', [ProfileController::class, 'setup'])->name('setup');
        Route::put('/', [ProfileController::class, 'update'])->name('update');

        Route::put('bank', [BankDetailsController::class, 'update'])->name('bank.update');

        Route::post('photo', [ProfilePhotoController::class, 'store'])->name('photo.store');
        Route::delete('photo', [ProfilePhotoController::class, 'destroy'])->name('photo.destroy');

        Route::post('relations', [RelationController::class, 'store'])->name('relations.store');
        Route::put('relations/{relation}', [RelationController::class, 'update'])->name('relations.update');
        Route::delete('relations/{relation}', [RelationController::class, 'destroy'])->name('relations.destroy');

        Route::post('addresses', [AddressController::class, 'store'])->name('addresses.store');
        Route::put('addresses/{address}', [AddressController::class, 'update'])->name('addresses.update');
        Route::delete('addresses/{address}', [AddressController::class, 'destroy'])->name('addresses.destroy');
    });

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('settings/notifications', [NotificationSettingsController::class, 'edit'])
        ->name('notifications.edit');
    Route::put('settings/notifications', [NotificationSettingsController::class, 'update'])
        ->name('notifications.update');

    // Written to by the page itself once the browser has handed it a Firebase
    // registration token, rather than by anything the person fills in.
    Route::post('push-tokens', [PushTokenController::class, 'store'])->name('push-tokens.store');
    Route::delete('push-tokens', [PushTokenController::class, 'destroy'])->name('push-tokens.destroy');

    // Every release note, open to everybody who signs in, admins included:
    // the popup shows only the latest, and this is where the rest are kept.
    Route::get('whats-new', [WhatsNewController::class, 'index'])->name('whats-new.index');
    Route::post('whats-new/seen', [WhatsNewController::class, 'store'])->name('whats-new.seen');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // The admin area. Each page answers to its own permission rather than to
    // one blanket administrator check, so a role can be given the attendance
    // report without also being handed the staff list.
    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::middleware('permission:admin.dashboard')->group(function (): void {
            Route::get('/', AdminDashboardController::class)->name('dashboard');
        });

        Route::middleware('permission:staff.manage')->group(function (): void {
            Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
            Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
            Route::get('staff/{staff}', [StaffController::class, 'show'])->name('staff.show');
            Route::put('staff/{staff}', [StaffController::class, 'update'])->name('staff.update');
            // Leaving is an event with a reason and a date, not a flag being
            // flipped, so it gets its own endpoint. Coming back is the flip.
            Route::post('staff/{staff}/exit', [StaffController::class, 'exit'])->name('staff.exit');
            Route::post('staff/{staff}/invitation', [StaffController::class, 'invite'])->name('staff.invite');
            Route::patch('staff/{staff}/reinstate', [StaffController::class, 'reinstate'])
                ->name('staff.reinstate');
        });

        // A member of staff's whole HR record, kept by a super admin: the same
        // Profile, Family and Bank Account forms the person fills in at
        // /profile, written to their record instead of the admin's own. Super
        // admins only, as this reaches bank details, BVN and medical history.
        Route::middleware(['super-admin', ResolveProfileSubject::class])
            ->prefix('staff/{staff}/profile')
            ->name('staff.profile.')
            ->group(function (): void {
                Route::get('/', [ProfileController::class, 'edit'])->name('edit');
                Route::put('/', [ProfileController::class, 'update'])->name('update');

                Route::put('bank', [BankDetailsController::class, 'update'])->name('bank.update');

                Route::post('photo', [ProfilePhotoController::class, 'store'])->name('photo.store');
                Route::delete('photo', [ProfilePhotoController::class, 'destroy'])->name('photo.destroy');

                Route::post('relations', [RelationController::class, 'store'])->name('relations.store');
                Route::put('relations/{relation}', [RelationController::class, 'update'])->name('relations.update');
                Route::delete('relations/{relation}', [RelationController::class, 'destroy'])->name('relations.destroy');

                Route::post('addresses', [AddressController::class, 'store'])->name('addresses.store');
                Route::put('addresses/{address}', [AddressController::class, 'update'])->name('addresses.update');
                Route::delete('addresses/{address}', [AddressController::class, 'destroy'])->name('addresses.destroy');
            });

        // How the company is arranged. Its own permission, and the only way
        // in to the head of department and team lead roles: naming somebody
        // here also names the people they are responsible for, which is the
        // whole reason those two roles are not on the staff form.
        Route::middleware('permission:departments.manage')->group(function (): void {
            Route::get('departments', [DepartmentController::class, 'index'])->name('departments.index');
            Route::post('departments', [DepartmentController::class, 'store'])->name('departments.store');
            Route::put('departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
            Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');

            // The same three fields, set from the chart instead of from the
            // list. Heads and leads are what a request's approval chain reads,
            // so they are behind this permission wherever they are set.
            Route::put('organogram/{user}/manager', [AdminOrganogramController::class, 'manager'])
                ->name('organogram.manager');
            Route::put('organogram/departments/{department}/head', [AdminOrganogramController::class, 'head'])
                ->name('organogram.head');
            Route::put('organogram/teams/{team}/lead', [AdminOrganogramController::class, 'lead'])
                ->name('organogram.lead');

            Route::post('departments/{department}/teams', [TeamController::class, 'store'])->name('teams.store');
            Route::put('teams/{team}', [TeamController::class, 'update'])->name('teams.update');
            Route::delete('teams/{team}', [TeamController::class, 'destroy'])->name('teams.destroy');
        });

        Route::middleware('permission:locations.manage')->group(function (): void {
            Route::get('locations', [LocationController::class, 'index'])->name('locations.index');
            Route::post('locations', [LocationController::class, 'store'])->name('locations.store');
            Route::put('locations/{location}', [LocationController::class, 'update'])->name('locations.update');
            Route::patch('locations/{location}/toggle', [LocationController::class, 'toggle'])->name('locations.toggle');
            Route::patch('locations/{location}/reassign', [LocationController::class, 'reassign'])->name('locations.reassign');

            // The days every site is off at once, kept with the sites.
            Route::get('holidays', [PublicHolidayController::class, 'index'])->name('holidays.index');
            Route::post('holidays', [PublicHolidayController::class, 'store'])->name('holidays.store');
            Route::put('holidays/{holiday}', [PublicHolidayController::class, 'update'])->name('holidays.update');
            Route::delete('holidays/{holiday}', [PublicHolidayController::class, 'destroy'])->name('holidays.destroy');
        });

        // Attendance across the whole company for a chosen window, as
        // opposed to the personal month view staff see.
        Route::middleware('permission:attendance.report')->group(function (): void {
            Route::get('attendance', [AttendanceReportController::class, 'index'])
                ->name('attendance.index');
            Route::get('attendance/export', [AttendanceReportController::class, 'export'])
                ->name('attendance.export');
        });

        Route::get('clock-attempts', [ClockAttemptController::class, 'index'])
            ->middleware('permission:clock-attempts.view')
            ->name('clock-attempts.index');

        // Answering those recommendations is the people team's, since it is
        // their staff records that carry the outcome.
        Route::middleware('permission:staff.manage')->group(function (): void {
            Route::get('recommendations', [RecommendationDeskController::class, 'index'])
                ->name('recommendations.index');
            Route::put('recommendations/{recommendation}', [RecommendationDeskController::class, 'update'])
                ->name('recommendations.update');
        });

        Route::middleware('permission:policies.manage')->group(function (): void {
            Route::get('policies', [AdminPolicyController::class, 'index'])->name('policies.index');
            Route::get('policies/{policy}/file', [AdminPolicyController::class, 'show'])->name('policies.file');
            Route::post('policies', [AdminPolicyController::class, 'store'])->name('policies.store');
            Route::put('policies/{policy}', [AdminPolicyController::class, 'update'])->name('policies.update');
            Route::patch('policies/{policy}/retire', [AdminPolicyController::class, 'retire'])->name('policies.retire');
            Route::patch('policies/{policy}/restore', [AdminPolicyController::class, 'restore'])->name('policies.restore');

            // What counts as an offence, and what the policy says follows it.
            // Same permission: this is the handbook written out in a form the
            // app can read, and it has to stay in step with the document.
            Route::get('offences', [OffenceController::class, 'index'])->name('offences.index');
            Route::post('offences', [OffenceController::class, 'store'])->name('offences.store');
            Route::put('offences/{offence}', [OffenceController::class, 'update'])->name('offences.update');
            Route::patch('offences/{offence}/toggle', [OffenceController::class, 'toggle'])->name('offences.toggle');
        });

        Route::middleware('permission:announcements.manage')->group(function (): void {
            // The admin index, not the noticeboard: this side lists drafts,
            // scheduled and expired notices too, and is where they are written.
            Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
            Route::post('announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
            Route::put('announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
            Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');
        });

        // Every leave request in the company, read-only. Behind its own
        // permission: it carries the reason people gave for time off, which
        // is not something staff management has to see to do its job.
        Route::middleware('permission:leave.register')->group(function (): void {
            Route::get('leave', [LeaveRegisterController::class, 'index'])->name('leave.index');
            Route::get('leave/export', [LeaveRegisterController::class, 'export'])->name('leave.export');
        });

        // Leave types, their policy rules, closed periods and the approval
        // dials all belong to whoever runs the request process.
        Route::middleware('permission:request-settings.manage')->group(function (): void {
            Route::get('request-settings', [RequestSettingsController::class, 'index'])->name('request-settings.index');
            Route::put('request-settings-lateness-window', [RequestSettingsController::class, 'updateLatenessWindow'])
                ->name('request-settings.lateness-window');
            Route::put('request-settings/{module}', [RequestSettingsController::class, 'update'])
                ->whereIn('module', ['leave', 'lateness', 'out_of_office'])
                ->name('request-settings.update');

            Route::post('leave-types', [LeaveTypeController::class, 'store'])->name('leave-types.store');
            Route::put('leave-types/{leaveType}', [LeaveTypeController::class, 'update'])->name('leave-types.update');
            Route::patch('leave-types/{leaveType}/toggle', [LeaveTypeController::class, 'toggle'])->name('leave-types.toggle');

            Route::post('restricted-periods', [LeaveRestrictedPeriodController::class, 'store'])->name('restricted-periods.store');
            Route::put('restricted-periods/{restrictedPeriod}', [LeaveRestrictedPeriodController::class, 'update'])->name('restricted-periods.update');
            Route::delete('restricted-periods/{restrictedPeriod}', [LeaveRestrictedPeriodController::class, 'destroy'])->name('restricted-periods.destroy');
        });

        // Payroll: salaries, the rates pay is worked out under, and the
        // monthly runs. Behind its own permission — knowing what everyone in
        // the company earns is not something staff management should carry
        // along with it.
        Route::middleware('permission:payroll.manage')->group(function (): void {
            Route::get('payroll', [PayrollController::class, 'index'])->name('payroll.index');
            Route::post('payroll', [PayrollController::class, 'store'])->name('payroll.store');
            Route::get('payroll/{run}', [PayrollController::class, 'show'])->name('payroll.show');
            Route::post('payroll/{run}/rebuild', [PayrollController::class, 'rebuild'])->name('payroll.rebuild');
            Route::post('payroll/{run}/finalise', [PayrollController::class, 'finalise'])->name('payroll.finalise');
            Route::delete('payroll/{run}', [PayrollController::class, 'destroy'])->name('payroll.destroy');

            // The pension side of a run: who is owed what, and whether it has
            // been paid over.
            Route::get('payroll/{run}/pension', [PensionController::class, 'show'])->name('pension.show');
            Route::get('payroll/{run}/pension/export', [PensionController::class, 'export'])->name('pension.export');
            Route::post('payroll/{run}/pension/remit', [PensionController::class, 'remit'])->name('pension.remit');

            Route::put('payroll-settings', [PayrollSettingsController::class, 'update'])->name('payroll-settings.update');

            // Rates for one person rather than for the company. A personal set
            // replaces the company's whole, and stops following it.
            Route::post('staff/{user}/payroll-settings', [UserPayrollSettingsController::class, 'store'])
                ->name('user-payroll-settings.store');
            Route::put('staff/{user}/payroll-settings', [UserPayrollSettingsController::class, 'update'])
                ->name('user-payroll-settings.update');
            Route::delete('staff/{user}/payroll-settings', [UserPayrollSettingsController::class, 'destroy'])
                ->name('user-payroll-settings.destroy');

            Route::post('salaries', [SalaryController::class, 'store'])->name('salaries.store');
            Route::delete('salaries/{salaryProfile}', [SalaryController::class, 'destroy'])->name('salaries.destroy');
        });

        // The reports desk. Behind its own permission because it is the one
        // page that identifies a reporter to somebody else; by default only
        // super admins hold it.
        Route::middleware('permission:reports.handle')->group(function (): void {
            Route::get('reports', [AdminReportController::class, 'index'])->name('reports.index');
            Route::put('reports/{report}', [AdminReportController::class, 'update'])->name('reports.update');
        });

        // Company-wide totals, and a CSV of each. Not /admin/reports, which
        // is the incident desk.
        Route::middleware('permission:hr-reports.view')->group(function (): void {
            Route::get('hr-reports', [HrReportController::class, 'index'])->name('hr-reports.index');
            Route::get('hr-reports/{section}/export', [HrReportController::class, 'export'])->name('hr-reports.export');
        });

        // Finance's side of requisitions: approve, pay, and close them.
        Route::middleware('permission:requisitions.manage')->group(function (): void {
            Route::get('requisitions', [AdminRequisitionController::class, 'index'])->name('requisitions.index');
            Route::post('requisitions/{requisition}/decision', [AdminRequisitionController::class, 'decide'])->name('requisitions.decide');
            Route::post('requisitions/{requisition}/payment', [AdminRequisitionController::class, 'pay'])->name('requisitions.pay');
            Route::post('requisitions/{requisition}/retirement-review', [AdminRequisitionController::class, 'review'])->name('requisitions.review');
        });

        // The asset register and its categories.
        Route::middleware('permission:assets.manage')->group(function (): void {
            Route::get('assets', [AdminAssetController::class, 'index'])->name('assets.index');
            Route::post('assets', [AdminAssetController::class, 'store'])->name('assets.store');
            Route::put('assets/{asset}', [AdminAssetController::class, 'update'])->name('assets.update');
            Route::post('assets/{asset}/assign', [AdminAssetController::class, 'assign'])->name('assets.assign');
            Route::post('assets/{asset}/return', [AdminAssetController::class, 'unassign'])->name('assets.return');

            Route::post('asset-categories', [AssetCategoryController::class, 'store'])->name('asset-categories.store');
            Route::put('asset-categories/{category}', [AssetCategoryController::class, 'update'])->name('asset-categories.update');
            Route::delete('asset-categories/{category}', [AssetCategoryController::class, 'destroy'])->name('asset-categories.destroy');
        });

        // Queries, warnings and confirmations, and how long probation runs
        // before a confirmation falls due.
        Route::middleware('permission:conduct.issue')->group(function (): void {
            Route::get('conduct', [AdminConductController::class, 'index'])->name('conduct.index');
            Route::post('conduct', [AdminConductController::class, 'store'])->name('conduct.store');
            Route::put('conduct/probation', [AdminConductController::class, 'probation'])->name('conduct.probation');
        });

        // Every performance review with its author. Its own permission for the
        // same reason as the reports desk: it names somebody the subject of a
        // review is never told.
        Route::get('reviews', [AdminReviewController::class, 'index'])
            ->middleware('permission:reviews.view')
            ->name('reviews.index');

        // Who may do what. Guarded by its own permission, which by default
        // only super admins hold.
        Route::middleware('permission:roles.manage')->group(function (): void {
            Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
            Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
            Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
            Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
        });

        // Loading records in bulk. Two gates, both of which have to open: the
        // import permission below says somebody may use these pages at all,
        // and each sheet answers again to the permission that guards editing
        // those records by hand. So an import is never a way into a page
        // somebody cannot reach — it widens how much they can change at once,
        // never what.
        Route::middleware('permission:data.import')->group(function (): void {
            Route::get('imports', [ImportController::class, 'index'])->name('imports.index');

            Route::middleware('import-permitted')->group(function (): void {
                Route::get('imports/{importer}', [ImportController::class, 'show'])->name('imports.show');
                Route::get('imports/{importer}/template', [ImportController::class, 'template'])->name('imports.template');
                Route::get('imports/{importer}/reference', [ImportController::class, 'reference'])->name('imports.reference');

                // Checking a file and importing it are the same request, told
                // apart by one flag. A check writes nothing, so it is not
                // throttled any more tightly than the import it precedes.
                Route::post('imports/{importer}', [ImportController::class, 'store'])
                    ->middleware('throttle:20,1')
                    ->name('imports.store');
            });
        });

        // Read-only by design: an audit trail somebody can edit is not one.
        Route::get('audit', [AuditController::class, 'index'])
            ->middleware('permission:audit.view')
            ->name('audit.index');
    });
});
