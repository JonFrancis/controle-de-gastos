<?php

use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\ApplicationLifecycleController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BalanceController;
use App\Http\Controllers\CardInvoicePaymentController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\IndependentWorkspaceAccountController;
use App\Http\Controllers\InstallmentController;
use App\Http\Controllers\InstallmentOccurrenceController;
use App\Http\Controllers\MobileAccessController;
use App\Http\Controllers\MobileAuthenticationController;
use App\Http\Controllers\MobileOverviewController;
use App\Http\Controllers\MobilePurchasesController;
use App\Http\Controllers\ParticipantController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\PurchaseAllocationController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\RecurrenceController;
use App\Http\Controllers\RecurrenceOccurrenceController;
use App\Http\Controllers\SalaryController;
use App\Http\Controllers\SpreadsheetImportController;
use App\Http\Controllers\TripsController;
use Illuminate\Support\Facades\Route;

Route::get('/mobile/login', [MobileAuthenticationController::class, 'create'])->name('mobile.login');
Route::post('/mobile/login', [MobileAuthenticationController::class, 'store'])->middleware('throttle:8,1')->name('mobile.login.store');
Route::middleware('mobile.account')->group(function (): void {
    Route::post('/mobile/logout', [MobileAuthenticationController::class, 'destroy'])->name('mobile.logout');
    Route::get('/mobile', MobileOverviewController::class)->name('mobile.overview');
    Route::get('/mobile/compras', MobilePurchasesController::class)->name('mobile.purchases');
    Route::get('/mobile/viagens', [TripsController::class, 'index'])->name('mobile.trips.index');
    Route::post('/mobile/viagens', [TripsController::class, 'store'])->name('mobile.trips.store');
    Route::delete('/mobile/viagens/{trip}', [TripsController::class, 'destroy'])->name('mobile.trips.destroy');
    Route::post('/mobile/viagens/{trip}/expenses', [TripsController::class, 'storeExpense'])->name('mobile.trips.expenses.store');
    Route::delete('/mobile/viagens/{trip}/expenses/{expense}', [TripsController::class, 'destroyExpense'])
        ->scopeBindings()
        ->name('mobile.trips.expenses.destroy');
});
Route::get('/settings/mobile-access', [MobileAccessController::class, 'edit'])->name('settings.mobile-access');
Route::put('/settings/mobile-access', [MobileAccessController::class, 'update'])->name('settings.mobile-access.update');
Route::get('/settings/independent-accounts', [IndependentWorkspaceAccountController::class, 'index'])->name('settings.independent-accounts');
Route::post('/settings/independent-accounts', [IndependentWorkspaceAccountController::class, 'store'])->name('settings.independent-accounts.store');

Route::get('/', DashboardController::class)->name('dashboard');
Route::get('/trips', [TripsController::class, 'index'])->name('trips.index');
Route::post('/trips', [TripsController::class, 'store'])->name('trips.store');
Route::delete('/trips/{trip}', [TripsController::class, 'destroy'])->name('trips.destroy');
Route::post('/trips/{trip}/expenses', [TripsController::class, 'storeExpense'])->name('trips.expenses.store');
Route::delete('/trips/{trip}/expenses/{expense}', [TripsController::class, 'destroyExpense'])
    ->scopeBindings()
    ->name('trips.expenses.destroy');
Route::get('/desktop/login', [MobileAuthenticationController::class, 'create'])->name('desktop.login');
Route::post('/desktop/login', [MobileAuthenticationController::class, 'store'])->middleware('throttle:8,1')->name('desktop.login.store');
Route::get('/application/status', [ApplicationLifecycleController::class, 'status'])->name('application.status');
Route::post('/application/shutdown', [ApplicationLifecycleController::class, 'shutdown'])->name('application.shutdown');
Route::get('/analysis', AnalysisController::class)->name('analysis');
Route::get('/exports', [ExportController::class, 'index'])->name('exports.index');
Route::get('/exports/csv/{type}', [ExportController::class, 'csv'])->name('exports.csv');
Route::get('/exports/excel', [ExportController::class, 'excel'])->name('exports.excel');
Route::get('/exports/markdown', [ExportController::class, 'markdown'])->name('exports.markdown');
Route::get('/exports/prompt', [ExportController::class, 'prompt'])->name('exports.prompt');
Route::post('/exports/prompt-versions', [ExportController::class, 'savePromptVersion'])->name('exports.prompt-versions.store');
Route::get('/history', [AuditLogController::class, 'index'])->name('history');
Route::get('/settings/backups', [BackupController::class, 'index'])->name('settings.backups');
Route::patch('/settings/backups', [BackupController::class, 'update'])->name('settings.backups.update');
Route::post('/settings/backups', [BackupController::class, 'store'])->name('settings.backups.store');
Route::post('/settings/backups/restore', [BackupController::class, 'restore'])->name('settings.backups.restore');
Route::get('/imports/create', [SpreadsheetImportController::class, 'create'])->name('imports.create');
Route::post('/imports', [SpreadsheetImportController::class, 'store'])->name('imports.store');
Route::get('/imports/review', [SpreadsheetImportController::class, 'queue'])->name('imports.queue');
Route::get('/imports/{import}/mapping', [SpreadsheetImportController::class, 'mapping'])->name('imports.mapping');
Route::post('/imports/{import}/mapping', [SpreadsheetImportController::class, 'map'])->name('imports.map');
Route::get('/imports/{import}/review', [SpreadsheetImportController::class, 'review'])->name('imports.review');
Route::patch('/imports/{import}/rows/{row}', [SpreadsheetImportController::class, 'updateRow'])->scopeBindings()->name('imports.rows.update');
Route::post('/imports/{import}/confirm', [SpreadsheetImportController::class, 'confirm'])->name('imports.confirm');
Route::patch('/settings/salary', [SalaryController::class, 'update'])->name('settings.salary.update');
Route::get('/balances', BalanceController::class)->name('balances');
Route::post('/balances/invoices/{month}/participants/{participant}/settle', [ReceiptController::class, 'settleInvoice'])
    ->where(['month' => '\\d{4}-\\d{2}', 'participant' => '\\d+'])
    ->name('balances.invoices.settle');
Route::get('/receipts/create', [ReceiptController::class, 'create'])->name('receipts.create');
Route::post('/receipts', [ReceiptController::class, 'store'])->name('receipts.store');
Route::get('/receipts/{receipt}/edit', [ReceiptController::class, 'edit'])->name('receipts.edit');
Route::put('/receipts/{receipt}/applications', [ReceiptController::class, 'updateApplications'])->name('receipts.applications.update');
Route::delete('/receipts/{receipt}', [ReceiptController::class, 'destroy'])->name('receipts.destroy');

Route::get('/purchases/create', [PurchaseController::class, 'create'])->name('purchases.create');
Route::get('/purchases/create/simple', [PurchaseController::class, 'createSimple'])->name('purchases.create.simple');
Route::get('/purchases', [PurchaseController::class, 'index'])->name('purchases.index');
Route::patch('/card-invoices/{month}/payment-methods/{paymentMethod}/cycles/{closingDate}', [CardInvoicePaymentController::class, 'update'])
    ->where(['month' => '\\d{4}-\\d{2}', 'paymentMethod' => '\\d+', 'closingDate' => '\\d{4}-\\d{2}-\\d{2}'])
    ->name('card-invoices.payment.update');
Route::post('/purchases', [PurchaseController::class, 'store'])->name('purchases.store');
Route::get('/purchases/{purchase}/edit', [PurchaseController::class, 'edit'])->name('purchases.edit');
Route::patch('/purchases/{purchase}', [PurchaseController::class, 'update'])->name('purchases.update');
Route::delete('/purchases/{purchase}', [PurchaseController::class, 'destroy'])->name('purchases.destroy');
Route::patch('/purchases/{purchase}/archive', [PurchaseController::class, 'archive'])->name('purchases.archive');
Route::patch('/purchases/{purchase}/restore', [PurchaseController::class, 'restore'])->name('purchases.restore');
Route::get('/purchases/{purchase}/allocations/edit', [PurchaseAllocationController::class, 'edit'])->name('purchases.allocations.edit');
Route::put('/purchases/{purchase}/allocations', [PurchaseAllocationController::class, 'update'])->name('purchases.allocations.update');

Route::get('/installments', [InstallmentController::class, 'index'])->name('installments.index');
Route::get('/installments/create', [InstallmentController::class, 'create'])->name('installments.create');
Route::post('/installments', [InstallmentController::class, 'store'])->name('installments.store');
Route::patch('/installments/{installment}/schedule', [InstallmentController::class, 'updateSchedule'])->name('installments.schedule.update');
Route::patch('/installments/{installment}/archive', [InstallmentController::class, 'archive'])->name('installments.archive');
Route::delete('/installments/{installment}', [InstallmentController::class, 'destroy'])->name('installments.destroy');
Route::get('/installment-occurrences/{installmentOccurrence}/edit', [InstallmentOccurrenceController::class, 'edit'])->name('installment-occurrences.edit');
Route::patch('/installment-occurrences/{installmentOccurrence}', [InstallmentOccurrenceController::class, 'update'])->name('installment-occurrences.update');
Route::patch('/installment-occurrences/{installmentOccurrence}/bank-payment', [InstallmentOccurrenceController::class, 'updateBankPaymentStatus'])->name('installment-occurrences.bank-payment.update');
Route::get('/recurrences', [RecurrenceController::class, 'index'])->name('recurrences.index');
Route::get('/recurrences/create', [RecurrenceController::class, 'create'])->name('recurrences.create');
Route::post('/recurrences', [RecurrenceController::class, 'store'])->name('recurrences.store');
Route::get('/recurrences/{recurrence}/edit', [RecurrenceController::class, 'edit'])->name('recurrences.edit');
Route::patch('/recurrences/{recurrence}', [RecurrenceController::class, 'update'])->name('recurrences.update');
Route::patch('/recurrences/{recurrence}/activate', [RecurrenceController::class, 'activate'])->name('recurrences.activate');
Route::patch('/recurrences/{recurrence}/deactivate', [RecurrenceController::class, 'deactivate'])->name('recurrences.deactivate');
Route::get('/recurrence-occurrences/{recurrenceOccurrence}/edit', [RecurrenceOccurrenceController::class, 'edit'])->name('recurrence-occurrences.edit');
Route::patch('/recurrence-occurrences/{recurrenceOccurrence}', [RecurrenceOccurrenceController::class, 'update'])->name('recurrence-occurrences.update');

Route::get('/settings/catalogs', [ParticipantController::class, 'index'])->name('settings.catalogs');
Route::post('/participants', [ParticipantController::class, 'store'])->name('participants.store');
Route::patch('/participants/{participant}', [ParticipantController::class, 'update'])->name('participants.update');
Route::delete('/participants/{participant}', [ParticipantController::class, 'destroy'])->name('participants.destroy');
Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
Route::patch('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
Route::post('/payment-methods', [PaymentMethodController::class, 'store'])->name('payment-methods.store');
Route::patch('/payment-methods/{payment_method}', [PaymentMethodController::class, 'update'])->name('payment-methods.update');
Route::delete('/payment-methods/{payment_method}', [PaymentMethodController::class, 'destroy'])->name('payment-methods.destroy');
