<?php

use App\Modules\Account\Http\Controllers\CompanySwitchController;
use App\Modules\Account\Http\Controllers\LoginController;
use App\Modules\Account\Http\Controllers\PasswordController;
use App\Modules\Account\Http\Controllers\PasswordResetController;
use App\Modules\Analytics\Http\Controllers\DashboardController;
use App\Modules\Analytics\Http\Controllers\ReportController;
use App\Modules\Analytics\Http\Controllers\RetentionController;
use App\Modules\Analytics\Http\Controllers\TargetController;
use App\Modules\Analytics\Http\Controllers\WinLossController;
use App\Modules\Audit\Http\Controllers\ActivityLogController;
use App\Modules\Audit\Http\Controllers\AuditLogController;
use App\Modules\Campaigns\Http\Controllers\CampaignActionController;
use App\Modules\Campaigns\Http\Controllers\CampaignController;
use App\Modules\Campaigns\Http\Controllers\CampaignPreviewController;
use App\Modules\Campaigns\Http\Controllers\CampaignTemplateController;
use App\Modules\Campaigns\Http\Controllers\PublicRecipientController;
use App\Modules\Campaigns\Http\Controllers\WaInboxController;
use App\Modules\Campaigns\Http\Controllers\WaNumberController;
use App\Modules\Campaigns\Http\Controllers\WhatsAppWebhookController;
use App\Modules\Customers\Http\Controllers\ContactController;
use App\Modules\Customers\Http\Controllers\CustomerController;
use App\Modules\Customers\Http\Controllers\CustomerImportController;
use App\Modules\Documents\Http\Controllers\DocumentController;
use App\Modules\Messenger\Http\Controllers\MessengerController;
use App\Modules\Messenger\Http\Controllers\MessengerFieldController;
use App\Modules\Messenger\Http\Controllers\MessengerFileController;
use App\Modules\Messenger\Http\Controllers\MessengerReportController;
use App\Modules\Notifications\Http\Controllers\NotificationController;
use App\Modules\Organization\Http\Controllers\CompanyController;
use App\Modules\Organization\Http\Controllers\RoleController;
use App\Modules\Organization\Http\Controllers\UserController;
use App\Modules\Pipeline\Http\Controllers\LeadInboxController;
use App\Modules\Pipeline\Http\Controllers\OpportunityController;
use App\Modules\Pipeline\Http\Controllers\OpportunityTransitionController;
use App\Modules\Quotations\Http\Controllers\QuotationController;
use App\Modules\Quotations\Http\Controllers\QuotationPdfController;
use App\Modules\Quotations\Http\Controllers\QuotationTemplateController;
use App\Modules\Quotations\Http\Controllers\QuotationWorkflowController;
use App\Modules\Quotations\Http\Controllers\RateInquiryController;
use App\Modules\Recruitment\Http\Controllers\ApplicationController;
use App\Modules\Recruitment\Http\Controllers\CareerController;
use App\Modules\Recruitment\Http\Controllers\ImportController;
use App\Modules\Recruitment\Http\Controllers\JobPostingController;
use App\Modules\Recruitment\Http\Controllers\RecommendationController;
use App\Modules\Recruitment\Http\Controllers\RecruitmentSettingController;
use App\Modules\Settings\Http\Controllers\CurrencyController;
use App\Modules\Settings\Http\Controllers\UnitController;
use App\Modules\Tasks\Http\Controllers\InteractionController;
use App\Modules\Tasks\Http\Controllers\TaskController;
use App\Modules\Tickets\Http\Controllers\TicketController;
use App\Modules\Tickets\Http\Controllers\TicketFieldController;
use App\Modules\Tickets\Http\Controllers\TicketFileController;
use App\Modules\Tickets\Http\Controllers\TicketReportController;
use App\Modules\Visits\Http\Controllers\FieldController;
use App\Modules\Visits\Http\Controllers\LocationCorrectionController;
use App\Modules\Visits\Http\Controllers\VisitAttachmentController;
use App\Modules\Visits\Http\Controllers\VisitController;
use App\Modules\Visits\Http\Controllers\VisitDecisionController;
use App\Modules\Visits\Http\Controllers\VisitPhotoController;
use App\Modules\Visits\Http\Controllers\VisitReportDraftController;
use Illuminate\Support\Facades\Route;

// Tanpa login: webhook Meta, piksel buka, dan berhenti berlangganan. Dilindungi token/tanda tangan.
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->middleware('throttle:60,1');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->middleware('throttle:600,1');
Route::get('/t/o/{token}.gif', [PublicRecipientController::class, 'open'])->middleware('throttle:120,1')->name('track.open');
Route::get('/t/c/{token}', [PublicRecipientController::class, 'click'])->middleware('throttle:120,1')->name('track.click');
Route::get('/u/{token}', [PublicRecipientController::class, 'show'])->middleware('throttle:60,1')->name('unsubscribe.show');
Route::post('/u/{token}', [PublicRecipientController::class, 'store'])->middleware('throttle:60,1')->name('unsubscribe.store');

// Halaman karier publik per perusahaan (tanpa login). Pengiriman lamaran dibatasi dan dijaga honeypot.
Route::get('/karier/{company}', [CareerController::class, 'index'])->middleware('throttle:60,1')->name('careers.index');
Route::get('/karier/{company}/{slug}', [CareerController::class, 'show'])->middleware('throttle:60,1')->name('careers.show');
Route::post('/karier/{company}/{slug}', [CareerController::class, 'apply'])->middleware('throttle:6,1')->name('careers.apply');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'show'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
});

Route::middleware(['auth', 'company', 'activity'])->group(function () {
    Route::redirect('/', '/dashboard');

    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::post('/company', [CompanySwitchController::class, 'update'])->name('company.switch');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::put('/companies/profile', [CompanyController::class, 'update'])->name('companies.update');
    Route::post('/companies/branches', [CompanyController::class, 'storeBranch'])->name('companies.branches.store');
    Route::put('/companies/branches/{branch}', [CompanyController::class, 'updateBranch'])->name('companies.branches.update');

    // Customer dan PIC. Rute import didaftarkan sebelum resource agar tidak tertangkap {customer}.
    Route::get('/customers/import', [CustomerImportController::class, 'create'])->name('customers.import.create');
    Route::get('/customers/import/template', [CustomerImportController::class, 'template'])->name('customers.import.template');
    Route::post('/customers/import', [CustomerImportController::class, 'store'])->name('customers.import.store');
    Route::get('/imports/{batch}', [CustomerImportController::class, 'show'])->name('customers.import.show');
    Route::post('/duplicates/{candidate}/resolve', [CustomerImportController::class, 'resolve'])->name('customers.duplicates.resolve');

    Route::resource('customers', CustomerController::class);
    Route::post('/customers/{customer}/contacts', [ContactController::class, 'store'])->name('customers.contacts.store');
    Route::patch('/customers/{customer}/contacts/{contact}', [ContactController::class, 'update'])->name('customers.contacts.update');
    Route::delete('/customers/{customer}/contacts/{contact}', [ContactController::class, 'destroy'])->name('customers.contacts.destroy');
    Route::post('/customers/{customer}/interactions', [InteractionController::class, 'store'])->name('customers.interactions.store');

    // Pipeline dan Inbox Lead.
    Route::get('/pipeline', [OpportunityController::class, 'index'])->name('pipeline.index');
    Route::get('/opportunities/create', [OpportunityController::class, 'create'])->name('opportunities.create');
    Route::post('/opportunities', [OpportunityController::class, 'store'])->name('opportunities.store');
    Route::get('/opportunities/{opportunity}', [OpportunityController::class, 'show'])->name('opportunities.show');
    Route::patch('/opportunities/{opportunity}', [OpportunityController::class, 'update'])->name('opportunities.update');
    Route::post('/opportunities/{opportunity}/transition', [OpportunityTransitionController::class, 'store'])->name('opportunities.transition');

    Route::get('/leads', [LeadInboxController::class, 'index'])->name('leads.inbox');
    Route::post('/leads/assign-all', [LeadInboxController::class, 'assignAll'])->name('leads.assign-all');
    Route::post('/leads/{opportunity}/assign', [LeadInboxController::class, 'assign'])->name('leads.assign');

    // Task.
    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::patch('/tasks/{task}/toggle', [TaskController::class, 'toggle'])->name('tasks.toggle');

    // Kunjungan lapangan.
    Route::get('/csrf-token', fn () => response()->json(['token' => csrf_token()])->header('Cache-Control', 'no-store'))->name('csrf-token');
    // Tiket IT.
    Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('/tickets/create', [TicketController::class, 'create'])->name('tickets.create');
    Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
    Route::get('/tickets/my', [TicketFieldController::class, 'my'])->name('tickets.my');
    Route::get('/tickets/work/{id}', [TicketFieldController::class, 'work'])->whereNumber('id')->name('tickets.work');
    Route::post('/tickets/work/{id}/arrive', [TicketFieldController::class, 'arrive'])->whereNumber('id')->middleware('throttle:120,1')->name('tickets.arrive');
    Route::post('/tickets/work/{id}/start', [TicketFieldController::class, 'start'])->whereNumber('id')->name('tickets.work.start');
    Route::post('/tickets/work/{id}/block', [TicketFieldController::class, 'block'])->whereNumber('id')->name('tickets.work.block');
    Route::post('/tickets/work/{id}/resolve', [TicketFieldController::class, 'resolve'])->whereNumber('id')->name('tickets.work.resolve');
    Route::get('/tickets/files/{id}', [TicketFileController::class, 'show'])->whereNumber('id')->name('tickets.file');
    Route::get('/tickets/report', [TicketReportController::class, 'index'])->name('tickets.report');
    Route::get('/tickets/report/export', [TicketReportController::class, 'export'])->middleware('throttle:10,1')->name('tickets.report.export');
    Route::get('/tickets/report/pdf', [TicketReportController::class, 'pdf'])->middleware('throttle:10,1')->name('tickets.report.pdf');
    Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
    Route::post('/tickets/{ticket}/assign', [TicketController::class, 'assign'])->whereNumber('ticket')->name('tickets.assign');
    Route::post('/tickets/{ticket}/start', [TicketController::class, 'start'])->whereNumber('ticket')->name('tickets.start');
    Route::post('/tickets/{ticket}/block', [TicketController::class, 'block'])->whereNumber('ticket')->name('tickets.block');
    Route::post('/tickets/{ticket}/resolve', [TicketController::class, 'resolve'])->whereNumber('ticket')->name('tickets.resolve');
    Route::post('/tickets/{ticket}/comment', [TicketController::class, 'comment'])->whereNumber('ticket')->middleware('throttle:60,1')->name('tickets.comment');
    Route::post('/tickets/{ticket}/reopen', [TicketController::class, 'reopen'])->whereNumber('ticket')->name('tickets.reopen');
    Route::post('/tickets/{ticket}/cancel', [TicketController::class, 'cancel'])->whereNumber('ticket')->name('tickets.cancel');

    Route::get('/messenger', [MessengerController::class, 'index'])->name('messenger.index');
    Route::get('/messenger/create', [MessengerController::class, 'create'])->name('messenger.create');
    Route::post('/messenger', [MessengerController::class, 'store'])->name('messenger.store');
    Route::get('/messenger/my', [MessengerFieldController::class, 'my'])->name('messenger.my');
    Route::get('/messenger/report', [MessengerReportController::class, 'index'])->name('messenger.report');
    Route::get('/messenger/report/export', [MessengerReportController::class, 'export'])->middleware('throttle:10,1')->name('messenger.report.export');
    Route::get('/messenger/report/pdf', [MessengerReportController::class, 'pdf'])->middleware('throttle:10,1')->name('messenger.report.pdf');
    Route::get('/messenger/work/{id}', [MessengerFieldController::class, 'work'])->whereNumber('id')->name('messenger.work');
    Route::post('/messenger/work/{id}/checkpoint', [MessengerFieldController::class, 'checkpoint'])->whereNumber('id')->middleware('throttle:120,1')->name('messenger.checkpoint');
    Route::get('/messenger/stops/{stop}/photo', [MessengerFileController::class, 'photo'])->name('messenger.stop.photo');
    Route::get('/messenger/stops/{stop}/signature', [MessengerFileController::class, 'signature'])->name('messenger.stop.signature');
    Route::get('/messenger/{task}', [MessengerController::class, 'show'])->whereNumber('task')->name('messenger.show');
    Route::post('/messenger/{task}/assign', [MessengerController::class, 'assign'])->whereNumber('task')->name('messenger.assign');
    Route::post('/messenger/{task}/cancel', [MessengerController::class, 'cancel'])->whereNumber('task')->name('messenger.cancel');
    Route::get('/visits', [VisitController::class, 'index'])->name('visits.index');
    Route::get('/visits/create', [VisitController::class, 'create'])->name('visits.create');
    Route::post('/visits', [VisitController::class, 'store'])->name('visits.store');
    Route::get('/visits/{visit}', [VisitController::class, 'show'])->name('visits.show');
    Route::get('/visits/{visit}/attachments/{attachment}', [VisitAttachmentController::class, 'show'])->name('visits.attachment');
    Route::get('/visits/{visit}/photo', [VisitPhotoController::class, 'show'])->name('visits.photo');
    Route::patch('/visits/{visit}/approval', [VisitDecisionController::class, 'approval'])->name('visits.approval');
    Route::post('/visits/plan', [VisitDecisionController::class, 'plan'])->name('visits.plan');
    Route::post('/visits/{visit}/clarify', [VisitDecisionController::class, 'clarify'])->name('visits.clarify');
    Route::post('/visits/{visit}/clarification', [VisitDecisionController::class, 'answer'])->name('visits.clarification');
    Route::patch('/visits/{visit}/review', [VisitDecisionController::class, 'review'])->name('visits.review');
    Route::get('/visits/{visit}/check-in', [FieldController::class, 'checkIn'])->name('visits.check-in');
    Route::post('/visits/{visit}/check-in', [FieldController::class, 'storeCheckIn'])->middleware('throttle:20,1')->name('visits.check-in.store');
    Route::post('/visits/{visit}/return', [FieldController::class, 'returnToOffice'])->middleware('throttle:20,1')->name('visits.return');
    Route::get('/visits/{visit}/check-out', [FieldController::class, 'checkOut'])->name('visits.check-out');
    Route::post('/visits/{visit}/report-draft', VisitReportDraftController::class)->middleware('throttle:10,1')->name('visits.report-draft');
    Route::post('/visits/{visit}/check-out', [FieldController::class, 'storeCheckOut'])->middleware('throttle:20,1')->name('visits.check-out.store');

    Route::get('/location-corrections', [LocationCorrectionController::class, 'index'])->name('corrections.index');
    Route::post('/customers/{customer}/location-correction', [LocationCorrectionController::class, 'store'])->name('corrections.store');
    Route::patch('/location-corrections/{correction}', [LocationCorrectionController::class, 'update'])->name('corrections.update');

    // Rate inquiry dan quotation.
    Route::get('/rate-inquiries', [RateInquiryController::class, 'index'])->name('rate-inquiries.index');
    Route::get('/rate-inquiries/create', [RateInquiryController::class, 'create'])->name('rate-inquiries.create');
    Route::post('/rate-inquiries', [RateInquiryController::class, 'store'])->name('rate-inquiries.store');
    Route::get('/rate-inquiries/{inquiry}', [RateInquiryController::class, 'show'])->name('rate-inquiries.show');
    Route::patch('/rate-inquiries/{inquiry}/answer', [RateInquiryController::class, 'answer'])->name('rate-inquiries.answer');
    Route::patch('/rate-inquiries/{inquiry}/close', [RateInquiryController::class, 'close'])->name('rate-inquiries.close');

    Route::resource('quotations', QuotationController::class)->except('index')->names('quotations');
    Route::get('/quotations', [QuotationController::class, 'index'])->name('quotations.index');
    Route::get('/quotations/{quotation}/pdf', [QuotationPdfController::class, 'show'])->name('quotations.pdf');
    Route::post('/quotations/{quotation}/submit', [QuotationWorkflowController::class, 'submit'])->name('quotations.submit');
    Route::patch('/quotations/{quotation}/approval', [QuotationWorkflowController::class, 'approval'])->name('quotations.approval');
    Route::post('/quotations/{quotation}/send', [QuotationWorkflowController::class, 'send'])->name('quotations.send');
    Route::post('/quotations/{quotation}/revise', [QuotationWorkflowController::class, 'revise'])->name('quotations.revise');
    Route::post('/quotations/{quotation}/email', [QuotationWorkflowController::class, 'email'])->middleware('throttle:20,1')->name('quotations.email');
    Route::post('/quotations/{quotation}/template', [QuotationTemplateController::class, 'store'])->name('quotations.template.store');
    Route::delete('/quotation-templates/{template}', [QuotationTemplateController::class, 'destroy'])->name('quotations.template.destroy');
    Route::patch('/quotations/{quotation}/decision', [QuotationWorkflowController::class, 'decision'])->name('quotations.decision');

    // Campaign, nomor WhatsApp, dan inbox.
    Route::post('/campaigns/preview', [CampaignPreviewController::class, 'draft'])->middleware('throttle:60,1')->name('campaigns.preview');
    Route::get('/campaigns/{campaign}/preview', [CampaignPreviewController::class, 'saved'])->name('campaigns.preview.saved');
    Route::post('/campaigns/{campaign}/template', [CampaignTemplateController::class, 'store'])->name('campaigns.template.store');
    Route::delete('/campaign-templates/{template}', [CampaignTemplateController::class, 'destroy'])->name('campaigns.template.destroy');
    Route::resource('campaigns', CampaignController::class);
    Route::post('/campaigns/{campaign}/schedule', [CampaignActionController::class, 'schedule'])->name('campaigns.schedule');
    Route::patch('/campaigns/{campaign}/approval', [CampaignActionController::class, 'approval'])->name('campaigns.approval');
    Route::post('/campaigns/{campaign}/pause', [CampaignActionController::class, 'pause'])->name('campaigns.pause');
    Route::post('/campaigns/{campaign}/resume', [CampaignActionController::class, 'resume'])->name('campaigns.resume');
    Route::post('/campaigns/{campaign}/cancel', [CampaignActionController::class, 'cancel'])->name('campaigns.cancel');
    Route::post('/campaigns/{campaign}/retry', [CampaignActionController::class, 'retry'])->name('campaigns.retry');
    Route::post('/campaigns/{campaign}/test', [CampaignActionController::class, 'test'])->middleware('throttle:10,1')->name('campaigns.test');
    Route::patch('/campaigns/{campaign}/recipients/{recipient}/replied', [CampaignActionController::class, 'markReplied'])->name('campaigns.recipients.replied');

    Route::get('/wa-numbers', [WaNumberController::class, 'index'])->name('wa-numbers.index');
    Route::post('/wa-numbers', [WaNumberController::class, 'store'])->name('wa-numbers.store');
    Route::patch('/wa-numbers/{number}/toggle', [WaNumberController::class, 'toggle'])->name('wa-numbers.toggle');

    Route::get('/wa-inbox', [WaInboxController::class, 'index'])->name('wa-inbox.index');
    Route::post('/wa-inbox/{message}/reply', [WaInboxController::class, 'reply'])->middleware('throttle:30,1')->name('wa-inbox.reply');
    Route::patch('/wa-inbox/{message}/handle', [WaInboxController::class, 'handle'])->name('wa-inbox.handle');

    // Target, analisis, retensi, laporan.
    Route::get('/targets', [TargetController::class, 'index'])->name('targets.index');
    Route::put('/targets', [TargetController::class, 'update'])->name('targets.update');
    Route::post('/targets/submit', [TargetController::class, 'submit'])->name('targets.submit');
    Route::post('/targets/decide', [TargetController::class, 'decide'])->name('targets.decide');
    Route::post('/targets/copy', [TargetController::class, 'copy'])->name('targets.copy');
    Route::post('/targets/distribute', [TargetController::class, 'distribute'])->name('targets.distribute');
    Route::get('/analytics/win-loss', WinLossController::class)->name('analytics.win-loss');
    Route::get('/retention', [RetentionController::class, 'index'])->name('retention.index');
    Route::post('/retention/{customer}/task', [RetentionController::class, 'task'])->name('retention.task');
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{report}/export', [ReportController::class, 'export'])->middleware('throttle:20,1')->name('reports.export');

    // Akun, pengguna, role, audit.
    Route::get('/account/password', [PasswordController::class, 'edit'])->name('account.password.edit');
    Route::put('/account/password', [PasswordController::class, 'update'])->middleware('throttle:10,1')->name('account.password.update');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{membership}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{membership}', [UserController::class, 'update'])->name('users.update');
    Route::post('/users/{membership}/reset-password', [UserController::class, 'resetPassword'])->middleware('throttle:10,1')->name('users.reset-password');

    Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
    Route::post('/roles/{role}/reset', [RoleController::class, 'reset'])->name('roles.reset');

    // Rekrutmen (HRD). Keputusan akhir management dicatat HRD; management tidak memakai aplikasi.
    Route::get('/recruitment/jobs', [JobPostingController::class, 'index'])->name('recruitment.jobs.index');
    Route::get('/recruitment/jobs/create', [JobPostingController::class, 'create'])->name('recruitment.jobs.create');
    Route::post('/recruitment/jobs', [JobPostingController::class, 'store'])->name('recruitment.jobs.store');
    Route::get('/recruitment/jobs/{job}/edit', [JobPostingController::class, 'edit'])->name('recruitment.jobs.edit');
    Route::put('/recruitment/jobs/{job}', [JobPostingController::class, 'update'])->name('recruitment.jobs.update');
    Route::post('/recruitment/jobs/{job}/status', [JobPostingController::class, 'status'])->name('recruitment.jobs.status');
    Route::post('/recruitment/jobs/{job}/template', [JobPostingController::class, 'saveTemplate'])->name('recruitment.jobs.template');
    Route::delete('/recruitment/jobs/{job}', [JobPostingController::class, 'destroy'])->name('recruitment.jobs.destroy');
    Route::get('/recruitment/jobs/{job}/recommendation', RecommendationController::class)->middleware('throttle:20,1')->name('recruitment.jobs.recommendation');

    Route::get('/recruitment/applications', [ApplicationController::class, 'index'])->name('recruitment.applications.index');
    Route::post('/recruitment/applications/bulk', [ApplicationController::class, 'bulk'])->name('recruitment.applications.bulk');
    Route::get('/recruitment/applications/{application}', [ApplicationController::class, 'show'])->name('recruitment.applications.show');
    Route::post('/recruitment/applications/{application}/stage', [ApplicationController::class, 'stage'])->name('recruitment.applications.stage');
    Route::post('/recruitment/applications/{application}/note', [ApplicationController::class, 'note'])->name('recruitment.applications.note');
    Route::post('/recruitment/applications/{application}/decision', [ApplicationController::class, 'decision'])->name('recruitment.applications.decision');
    Route::get('/recruitment/applications/{application}/cv', [ApplicationController::class, 'cv'])->middleware('throttle:60,1')->name('recruitment.applications.cv');
    Route::get('/recruitment/applications/{application}/decision-file', [ApplicationController::class, 'decisionFile'])->middleware('throttle:60,1')->name('recruitment.applications.decision-file');
    Route::delete('/recruitment/applications/{application}/data', [ApplicationController::class, 'erase'])->name('recruitment.applications.erase');

    Route::get('/recruitment/import', [ImportController::class, 'create'])->name('recruitment.import');
    Route::post('/recruitment/import', [ImportController::class, 'store'])->middleware('throttle:10,1')->name('recruitment.import.store');
    Route::get('/recruitment/settings', [RecruitmentSettingController::class, 'edit'])->name('recruitment.settings');
    Route::put('/recruitment/settings', [RecruitmentSettingController::class, 'update'])->name('recruitment.settings.update');
    Route::delete('/recruitment/templates/{template}', [RecruitmentSettingController::class, 'destroyTemplate'])->name('recruitment.templates.destroy');

    // Konfigurasi master: currency (beserta kurs) dan satuan.
    Route::get('/settings/currencies', [CurrencyController::class, 'index'])->name('settings.currencies');
    Route::post('/settings/currencies', [CurrencyController::class, 'store'])->name('settings.currencies.store');
    Route::post('/settings/currencies/sync', [CurrencyController::class, 'sync'])->middleware('throttle:6,1')->name('settings.currencies.sync');
    Route::put('/settings/currencies/{currency}', [CurrencyController::class, 'update'])->name('settings.currencies.update');
    Route::delete('/settings/currencies/{currency}', [CurrencyController::class, 'destroy'])->name('settings.currencies.destroy');
    Route::get('/settings/units', [UnitController::class, 'index'])->name('settings.units');
    Route::post('/settings/units', [UnitController::class, 'store'])->name('settings.units.store');
    Route::put('/settings/units/{unit}', [UnitController::class, 'update'])->name('settings.units.update');
    Route::delete('/settings/units/{unit}', [UnitController::class, 'destroy'])->name('settings.units.destroy');

    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit.index');
    Route::get('/audit-logs/activity', [ActivityLogController::class, 'index'])->name('activity.index');
    Route::get('/audit-logs/activity/export', [ActivityLogController::class, 'export'])->middleware('throttle:10,1')->name('activity.export');
    Route::get('/audit-logs/export', [AuditLogController::class, 'export'])->middleware('throttle:10,1')->name('audit.export');

    // Dokumen customer.
    Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::post('/customers/{customer}/documents', [DocumentController::class, 'store'])->middleware('throttle:30,1')->name('documents.store');
    Route::get('/documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
    Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

    // Notifikasi dalam aplikasi.
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/settings', [NotificationController::class, 'settings'])->name('notifications.settings');
    Route::put('/notifications/settings', [NotificationController::class, 'updateSettings'])->name('notifications.settings.update');
    Route::get('/notifications/summary', [NotificationController::class, 'summary'])->middleware('throttle:120,1')->name('notifications.summary');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{id}/open', [NotificationController::class, 'open'])->whereUuid('id')->name('notifications.open');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->whereUuid('id')->name('notifications.read');
});
