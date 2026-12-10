<?php

use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\QuotationController;
use App\Http\Controllers\Api\LeadController;
use App\Http\Controllers\Api\LeadApiKeyController;
use App\Http\Controllers\Api\ParkController;
use App\Http\Controllers\Api\ParkRateController;
use App\Http\Controllers\Api\ConcessionRateController;
use App\Http\Controllers\Api\TransportRateController;
use App\Http\Controllers\Api\ProformaInvoiceController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\Api\VehicleServiceController;
use App\Http\Controllers\Api\VehicleHistoryController;
use App\Http\Controllers\Api\VehicleAvailabilityExportController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\JobCardController;
use App\Http\Controllers\Api\DepartureArrivalReportController;
use App\Http\Controllers\Api\LeaseContractController;
use App\Http\Controllers\Api\LeaseAllocationController;
use App\Http\Controllers\Api\LeaseOdometerLogController;
use App\Http\Controllers\Api\LeaseProformaInvoiceController;
use App\Http\Controllers\Api\SafariAllocationController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\ChecklistController;
use App\Http\Controllers\Api\ChecklistItemController;
use App\Http\Controllers\Api\DestinationDistanceController;
use App\Http\Controllers\Api\InspectionController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\UserSignatureController;
use App\Http\Controllers\Api\IncidentReportController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\FuelRequisitionController;
use App\Http\Controllers\Api\OdometerLogController;
use App\Http\Controllers\Api\AuditLogController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [UserController::class, 'login']);
Route::post('/forgot-password', [UserController::class, 'forgotPassword']);
Route::post('/reset-password', [UserController::class, 'resetPassword']);
Route::post('/leads/capture-from-website', [LeadController::class, 'captureFromWebsite'])->middleware('validate.lead.api.key', 'throttle:30,1');

Route::middleware(['auth:sanctum', 'audit.mutations', 'restrict.deletes'])->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('permission:dashboard.view');
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('permission:users.view');
    Route::get('/me', [UserController::class, 'me']);
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::get('/me/signature', [UserSignatureController::class, 'show']);
    Route::post('/me/signature', [UserSignatureController::class, 'store']);
    Route::delete('/me/signature', [UserSignatureController::class, 'destroy']);

    Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view');
    Route::get('/users/{user}', [UserController::class, 'show'])->middleware('permission:users.view');
    Route::get('/users/{user}/driver-profile/pdf', [UserController::class, 'driverProfilePdf'])->middleware('permission:users.view');
    Route::post('/users/{user}/driver-profile/email', [UserController::class, 'emailDriverProfile'])->middleware('permission:users.view');
    Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.create');
    Route::put('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.update');
    Route::post('/users/{user}/reset-password', [UserController::class, 'adminResetPassword'])->middleware('permission:users.update');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('permission:users.delete');
    Route::get('/roles', [UserController::class, 'roles'])->middleware('permission:users.view');
    Route::get('/permissions', [UserController::class, 'permissions'])->middleware('permission:users.view');
    Route::get('/roles/permissions', [UserController::class, 'rolePermissions'])->middleware('permission:users.view');
    Route::patch('/roles/{role}/permissions', [UserController::class, 'updateRolePermissions'])->middleware('permission:users.update');
    Route::post('/logout', [UserController::class, 'logout']);
    Route::post('/change-password', [UserController::class, 'changePassword']);

    Route::get('/clients', [ClientController::class, 'index'])->middleware('permission:clients.view');
    Route::get('/clients/export/pdf', [ClientController::class, 'exportPdf'])->middleware('permission:clients.view');
    Route::get('/clients/{client}', [ClientController::class, 'show'])->middleware('permission:clients.view');
    Route::post('/clients', [ClientController::class, 'store'])->middleware('permission:clients.create');
    Route::put('/clients/{client}', [ClientController::class, 'update'])->middleware('permission:clients.update');
    Route::delete('/clients/{client}', [ClientController::class, 'destroy'])->middleware('permission:clients.delete');

    Route::get('/checklists', [ChecklistController::class, 'index']);
    Route::get('/checklists/{checklist}', [ChecklistController::class, 'show']);
    Route::post('/checklists', [ChecklistController::class, 'store']);
    Route::put('/checklists/{checklist}', [ChecklistController::class, 'update']);
    Route::delete('/checklists/{checklist}', [ChecklistController::class, 'destroy']);
    Route::post('/checklists/{checklist}/items', [ChecklistItemController::class, 'store']);
    Route::put('/checklists/{checklist}/items/{item}', [ChecklistItemController::class, 'update']);
    Route::delete('/checklists/{checklist}/items/{item}', [ChecklistItemController::class, 'destroy']);

    Route::get('/inspections', [InspectionController::class, 'index']);
    Route::get('/inspections/{inspection}', [InspectionController::class, 'show']);
    Route::get('/inspections/{inspection}/pdf', [InspectionController::class, 'pdf']);
    Route::post('/inspections/{inspection}/images', [InspectionController::class, 'uploadImage']);
    Route::post('/inspections', [InspectionController::class, 'store']);
    Route::put('/inspections/{inspection}', [InspectionController::class, 'update']);
    Route::delete('/inspections/{inspection}', [InspectionController::class, 'destroy']);

    Route::prefix('performance-cases')->controller(\App\Http\Controllers\Api\PerformanceCaseController::class)->group(function (): void {
        Route::get('/', 'index')->middleware('permission:vehicles.view');
        Route::get('/bookings', 'bookings')->middleware('permission:vehicles.view');
        Route::post('/', 'store')->middleware('permission:vehicles.update');
        Route::get('/{incidentReport}', 'show')->middleware('permission:vehicles.view');
        Route::put('/{incidentReport}/stages/{letter}', 'saveStage')->middleware('permission:vehicles.update');
        Route::post('/{incidentReport}/feedback', 'feedback')->middleware('permission:vehicles.update');
        Route::post('/{incidentReport}/attachments', 'upload')->middleware('permission:vehicles.update');
        Route::get('/{incidentReport}/attachments/{attachment}', 'download')->middleware('permission:vehicles.view');
        Route::delete('/{incidentReport}/attachments/{attachment}', 'removeAttachment')->middleware('permission:vehicles.update');
    });

    Route::get('/incident-reports', [IncidentReportController::class, 'index'])->middleware('permission:vehicles.view');
    Route::get('/incident-reports/export/excel', [IncidentReportController::class, 'exportExcel'])->middleware('permission:vehicles.view');
    Route::get('/incident-reports/export/pdf', [IncidentReportController::class, 'exportPdf'])->middleware('permission:vehicles.view');
    Route::get('/incident-reports/{incidentReport}', [IncidentReportController::class, 'show'])->middleware('permission:vehicles.view');
    Route::post('/incident-reports', [IncidentReportController::class, 'store'])->middleware('permission:vehicles.update');
    Route::post('/incident-reports/{incidentReport}', [IncidentReportController::class, 'update'])->middleware('permission:vehicles.update');
    Route::put('/incident-reports/{incidentReport}', [IncidentReportController::class, 'update'])->middleware('permission:vehicles.update');
    Route::delete('/incident-reports/{incidentReport}', [IncidentReportController::class, 'destroy'])->middleware('permission:vehicles.delete');

    Route::get('/fuel-requisitions', [FuelRequisitionController::class, 'index'])->middleware('permission:fuel-requisitions.view');
    Route::get('/fuel-requisitions/{fuelRequisition}', [FuelRequisitionController::class, 'show'])->middleware('permission:fuel-requisitions.view');
    Route::post('/fuel-requisitions', [FuelRequisitionController::class, 'store'])->middleware('permission:fuel-requisitions.create');
    Route::match(['patch', 'put'], '/fuel-requisitions/{fuelRequisition}', [FuelRequisitionController::class, 'updateStatus'])->middleware('permission:fuel-requisitions.respond');
    Route::post('/fuel-requisitions/{fuelRequisition}/approve', [FuelRequisitionController::class, 'approve'])->middleware('permission:fuel-requisitions.respond');
    Route::post('/fuel-requisitions/{fuelRequisition}/reject', [FuelRequisitionController::class, 'reject'])->middleware('permission:fuel-requisitions.respond');

    Route::get('/inventory/categories', [InventoryController::class, 'categories'])->middleware('permission:inventory.view');
    Route::post('/inventory/categories', [InventoryController::class, 'storeCategory'])->middleware('permission:inventory.create');
    Route::put('/inventory/categories/{inventoryCategory}', [InventoryController::class, 'updateCategory'])->middleware('permission:inventory.update');
    Route::delete('/inventory/categories/{inventoryCategory}', [InventoryController::class, 'destroyCategory'])->middleware('permission:inventory.delete');

    Route::get('/inventory/items', [InventoryController::class, 'items'])->middleware('permission:inventory.view');
    Route::get('/inventory/items/{inventoryItem}', [InventoryController::class, 'showItem'])->middleware('permission:inventory.view');
    Route::post('/inventory/items', [InventoryController::class, 'storeItem'])->middleware('permission:inventory.create');
    Route::put('/inventory/items/{inventoryItem}', [InventoryController::class, 'updateItem'])->middleware('permission:inventory.update');
    Route::delete('/inventory/items/{inventoryItem}', [InventoryController::class, 'destroyItem'])->middleware('permission:inventory.delete');
    Route::post('/inventory/items/{inventoryItem}/stock-in', [InventoryController::class, 'stockIn'])->middleware('permission:inventory.update');
    Route::post('/inventory/items/{inventoryItem}/issue', [InventoryController::class, 'issue'])->middleware('permission:inventory.update');
    Route::get('/inventory/items/{inventoryItem}/movements', [InventoryController::class, 'itemMovements'])->middleware('permission:inventory.view');

    Route::get('/inventory/movements', [InventoryController::class, 'movements'])->middleware('permission:inventory.view');

    Route::get('/leads', [LeadController::class, 'index'])->middleware('permission:leads.view');
    Route::get('/leads/{lead}', [LeadController::class, 'show'])->middleware('permission:leads.view');
    Route::post('/leads/generate-booking-ref', [LeadController::class, 'generateBookingRef'])->middleware('permission:leads.create');
    Route::post('/leads', [LeadController::class, 'store'])->middleware('permission:leads.create');
    Route::put('/leads/{lead}', [LeadController::class, 'update'])->middleware('permission:leads.update');
    Route::delete('/leads/{lead}', [LeadController::class, 'destroy'])->middleware('permission:leads.delete');

    // Lead API Key Management
    Route::get('/lead-api-keys', [LeadApiKeyController::class, 'index'])->middleware('permission:settings.view');
    Route::post('/lead-api-keys', [LeadApiKeyController::class, 'store'])->middleware('permission:settings.update');
    Route::get('/lead-api-keys/{apiKey}', [LeadApiKeyController::class, 'show'])->middleware('permission:settings.view');
    Route::put('/lead-api-keys/{apiKey}', [LeadApiKeyController::class, 'update'])->middleware('permission:settings.update');
    Route::delete('/lead-api-keys/{apiKey}', [LeadApiKeyController::class, 'destroy'])->middleware('permission:settings.update');
    Route::post('/lead-api-keys/{apiKey}/regenerate', [LeadApiKeyController::class, 'regenerate'])->middleware('permission:settings.update');

    Route::get('/quotations', [QuotationController::class, 'index'])->middleware('permission:quotations.view');
    Route::get('/quotations/export/pdf', [QuotationController::class, 'exportPdf'])->middleware('permission:quotations.view');
    Route::get('/quotations/export/excel', [QuotationController::class, 'exportExcel'])->middleware('permission:quotations.view');
    Route::get('/quotations/{quotation}', [QuotationController::class, 'show'])->middleware('permission:quotations.view');
    Route::get('/quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->middleware('permission:quotations.view');
    Route::post('/quotations/{quotation}/convert-to-pi', [ProformaInvoiceController::class, 'convertFromQuotation'])->middleware('permission:quotations.update');
    Route::patch('/quotations/{quotation}/mark-sent', [QuotationController::class, 'markSent'])->middleware('permission:quotations.update');
    Route::post('/quotations', [QuotationController::class, 'store'])->middleware('permission:quotations.create');
    Route::put('/quotations/{quotation}', [QuotationController::class, 'update'])->middleware('permission:quotations.update');
    Route::delete('/quotations/{quotation}', [QuotationController::class, 'destroy'])->middleware('permission:quotations.delete');

    Route::get('/proforma-invoices', [ProformaInvoiceController::class, 'index'])->middleware('permission:proforma-invoices.view');
    Route::get('/proforma-invoices/{proformaInvoice}', [ProformaInvoiceController::class, 'show'])->middleware('permission:proforma-invoices.view');
    Route::get('/proforma-invoices/{proformaInvoice}/pdf', [ProformaInvoiceController::class, 'pdf'])->middleware('permission:proforma-invoices.view');
    Route::post('/proforma-invoices/{proformaInvoice}/confirm', [ProformaInvoiceController::class, 'confirm'])->middleware('permission:proforma-invoices.view');
    Route::post('/proforma-invoices/{proformaInvoice}/currency', [ProformaInvoiceController::class, 'updateCurrency'])->middleware('permission:proforma-invoices.view');
    Route::post('/proforma-invoices/{proformaInvoice}/allocate-vehicles', [ProformaInvoiceController::class, 'allocateVehicles'])->middleware('permission:proforma-invoices.view');
    Route::get('/proforma-invoices/{proformaInvoice}/payments', [ProformaInvoiceController::class, 'piPayments'])->middleware('permission:invoice-payments.view');
    Route::post('/proforma-invoices/{proformaInvoice}/payments', [ProformaInvoiceController::class, 'addPayment'])->middleware('permission:invoice-payments.create');
    Route::delete('/proforma-invoices/{proformaInvoice}/payments/{payment}', [ProformaInvoiceController::class, 'deletePayment'])->middleware('permission:invoice-payments.delete');
    Route::get('/proforma-invoice-payments', [ProformaInvoiceController::class, 'allPiPayments'])->middleware('permission:invoice-payments.view');

    Route::get('/invoices', [InvoiceController::class, 'index'])->middleware('permission:invoices.view');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->middleware('permission:invoices.view');
    Route::post('/invoices', [InvoiceController::class, 'store'])->middleware('permission:invoices.create');
    Route::put('/invoices/{invoice}', [InvoiceController::class, 'update'])->middleware('permission:invoices.update');
    Route::post('/invoices/{invoice}/attachment', [InvoiceController::class, 'uploadAttachment'])->middleware('permission:invoices.update');
    Route::delete('/invoices/{invoice}/attachment', [InvoiceController::class, 'removeAttachment'])->middleware('permission:invoices.update');
    Route::post('/invoices/{invoice}/approve', [InvoiceController::class, 'approve'])->middleware('permission:invoices.approve');
    Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy'])->middleware('permission:invoices.delete');
    Route::get('/invoice-payments', [InvoiceController::class, 'allPayments'])->middleware('permission:invoice-payments.view');
    Route::get('/invoices/{invoice}/payments', [InvoiceController::class, 'payments'])->middleware('permission:invoice-payments.view');
    Route::post('/invoices/{invoice}/payments', [InvoiceController::class, 'addPayment'])->middleware('permission:invoice-payments.create');
    Route::delete('/invoices/{invoice}/payments/{payment}', [InvoiceController::class, 'deletePayment'])->middleware('permission:invoice-payments.delete');

    // Company settings
    Route::get('/settings/company',  [SettingsController::class, 'showCompany'])->middleware('permission:settings.view');
    Route::post('/settings/company', [SettingsController::class, 'updateCompany'])->middleware('permission:settings.update');
    Route::put('/settings/company',  [SettingsController::class, 'updateCompany'])->middleware('permission:settings.update');

    // Parks
    Route::get('/parks', [ParkController::class, 'index'])->middleware('permission:parks.view');
    Route::get('/parks/{park}', [ParkController::class, 'show'])->middleware('permission:parks.view');
    Route::post('/parks', [ParkController::class, 'store'])->middleware('permission:parks.create');
    Route::put('/parks/{park}', [ParkController::class, 'update'])->middleware('permission:parks.update');
    Route::delete('/parks/{park}', [ParkController::class, 'destroy'])->middleware('permission:parks.delete');

    // Park Rates
    Route::get('/park-rates', [ParkRateController::class, 'index'])->middleware('permission:park-rates.view');
    Route::get('/park-rates/{parkRate}', [ParkRateController::class, 'show'])->middleware('permission:park-rates.view');
    Route::post('/park-rates', [ParkRateController::class, 'store'])->middleware('permission:park-rates.create');
    Route::put('/park-rates/{parkRate}', [ParkRateController::class, 'update'])->middleware('permission:park-rates.update');
    Route::delete('/park-rates/{parkRate}', [ParkRateController::class, 'destroy'])->middleware('permission:park-rates.delete');
    Route::get('/parks/{park}/rates', [ParkRateController::class, 'byPark'])->middleware('permission:park-rates.view');

    // Concession Rates
    Route::get('/concession-rates', [ConcessionRateController::class, 'index'])->middleware('permission:concession-rates.view');
    Route::get('/concession-rates/{concessionRate}', [ConcessionRateController::class, 'show'])->middleware('permission:concession-rates.view');
    Route::post('/concession-rates', [ConcessionRateController::class, 'store'])->middleware('permission:concession-rates.create');
    Route::put('/concession-rates/{concessionRate}', [ConcessionRateController::class, 'update'])->middleware('permission:concession-rates.update');
    Route::delete('/concession-rates/{concessionRate}', [ConcessionRateController::class, 'destroy'])->middleware('permission:concession-rates.delete');
    Route::get('/parks/{park}/concession-rates', [ConcessionRateController::class, 'byPark'])->middleware('permission:concession-rates.view');

    // Transport Rates
    Route::get('/transport-rates', [TransportRateController::class, 'index'])->middleware('permission:transport-rates.view');
    Route::get('/transport-rates/{transportRate}', [TransportRateController::class, 'show'])->middleware('permission:transport-rates.view');
    Route::post('/transport-rates', [TransportRateController::class, 'store'])->middleware('permission:transport-rates.create');
    Route::put('/transport-rates/{transportRate}', [TransportRateController::class, 'update'])->middleware('permission:transport-rates.update');
    Route::delete('/transport-rates/{transportRate}', [TransportRateController::class, 'destroy'])->middleware('permission:transport-rates.delete');

    // Destination Distances
    Route::get('/destination-distances', [DestinationDistanceController::class, 'index']);
    Route::post('/destination-distances', [DestinationDistanceController::class, 'store']);
    Route::put('/destination-distances/{destinationDistance}', [DestinationDistanceController::class, 'update']);
    Route::delete('/destination-distances/{destinationDistance}', [DestinationDistanceController::class, 'destroy']);

    // Vehicles
    Route::get('/vehicles', [VehicleController::class, 'index'])->middleware('permission:vehicles.view');
    Route::get('/vehicles/drivers', [VehicleController::class, 'drivers'])->middleware('permission:vehicles.view');
    Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])->middleware('permission:vehicles.view');
    Route::get('/vehicles/{vehicle}/history', [VehicleHistoryController::class, 'show'])->middleware('permission:vehicles.view');
    Route::get('/vehicle-availability/export/pdf', [VehicleAvailabilityExportController::class, 'pdf'])->middleware('permission:vehicles.view');
    Route::get('/vehicle-availability/export/excel', [VehicleAvailabilityExportController::class, 'excel'])->middleware('permission:vehicles.view');
    Route::post('/vehicles', [VehicleController::class, 'store'])->middleware('permission:vehicles.create');
    Route::match(['put', 'patch', 'post'], '/vehicles/{vehicle}', [VehicleController::class, 'update'])->middleware('permission:vehicles.update');
    Route::delete('/vehicles/{vehicle}', [VehicleController::class, 'destroy'])->middleware('permission:vehicles.delete');

    // Vehicle Services
    Route::get('/vehicle-services', [VehicleServiceController::class, 'index'])->middleware('permission:vehicles.view');
    Route::get('/vehicle-services/export/excel', [VehicleServiceController::class, 'exportExcel'])->middleware('permission:vehicles.view');
    Route::get('/vehicle-services/export/pdf', [VehicleServiceController::class, 'exportPdf'])->middleware('permission:vehicles.view');
    Route::get('/vehicle-services/{vehicleService}', [VehicleServiceController::class, 'show'])->middleware('permission:vehicles.view');
    Route::post('/vehicle-services', [VehicleServiceController::class, 'store'])->middleware('permission:vehicles.update');
    Route::put('/vehicle-services/{vehicleService}', [VehicleServiceController::class, 'update'])->middleware('permission:vehicles.update');
    Route::delete('/vehicle-services/{vehicleService}', [VehicleServiceController::class, 'destroy'])->middleware('permission:vehicles.delete');

    // Job Cards
    Route::get('/job-cards', [JobCardController::class, 'index'])->middleware('permission:job-cards.view');
    Route::get('/departure-arrival-report/export/pdf', [DepartureArrivalReportController::class, 'pdf'])->middleware('permission:job-cards.view');
    Route::get('/departure-arrival-report/export/excel', [DepartureArrivalReportController::class, 'excel'])->middleware('permission:job-cards.view');
    Route::get('/job-cards/{jobCard}', [JobCardController::class, 'show'])->middleware('permission:job-cards.view');
    Route::patch('/job-cards/{jobCard}/status', [JobCardController::class, 'updateStatus'])->middleware('permission:job-cards.view');
    Route::get('/per-diems', [JobCardController::class, 'perDiemIndex'])->middleware('permission:job-cards.view');
    Route::post('/per-diems/approve-payments', [JobCardController::class, 'approvePerDiemPayments'])->middleware('permission:job-cards.update');
    Route::post('/per-diems/bank-export', [JobCardController::class, 'exportPerDiemBankFile'])->middleware('permission:job-cards.update');
    Route::post('/per-diems/confirm-bank-upload', [JobCardController::class, 'confirmPerDiemBankUpload'])->middleware('permission:job-cards.update');
    Route::post('/per-diem-payments/{payment}/paid', [JobCardController::class, 'markPerDiemPaid'])->middleware('permission:job-cards.update');
    Route::post('/per-diem-payments/batch-paid', [JobCardController::class, 'markPerDiemBatchPaid'])->middleware('permission:job-cards.update');
    Route::patch('/per-diem-payments/{payment}', [JobCardController::class, 'updatePerDiemPayment'])->middleware('permission:job-cards.update');
    Route::patch('/per-diem-payments/{payment}/deduction', [JobCardController::class, 'updatePerDiemDeduction'])->middleware('permission:job-cards.update');
    Route::get('/per-diems/{voucher}/pdf', [JobCardController::class, 'perDiemPdf'])->middleware('permission:job-cards.view');
    Route::post('/job-cards/{jobCard}/per-diem', [JobCardController::class, 'perDiem'])->middleware('permission:job-cards.view');
    Route::get('/job-cards/{jobCard}/pdf', [JobCardController::class, 'pdf'])->middleware('permission:job-cards.view');
    Route::post('/job-cards', [JobCardController::class, 'store'])->middleware('permission:job-cards.create');
    Route::put('/job-cards/{jobCard}', [JobCardController::class, 'update'])->middleware('permission:job-cards.update');
    Route::delete('/job-cards/{jobCard}', [JobCardController::class, 'destroy'])->middleware('permission:job-cards.delete');

    Route::get('/safari-allocations', [SafariAllocationController::class, 'index'])->middleware('permission:safari-allocations.view');
    Route::get('/safari-allocations/export/excel', [SafariAllocationController::class, 'exportExcel'])->middleware('permission:safari-allocations.view');
    Route::get('/safari-allocations/export/pdf', [SafariAllocationController::class, 'exportPdf'])->middleware('permission:safari-allocations.view');
    Route::get('/safari-allocations/{safariAllocation}', [SafariAllocationController::class, 'show'])->middleware('permission:safari-allocations.view');
    Route::post('/safari-allocations', [SafariAllocationController::class, 'store'])->middleware('permission:safari-allocations.create');
    Route::put('/safari-allocations/{safariAllocation}', [SafariAllocationController::class, 'update'])->middleware('permission:safari-allocations.update');
    Route::delete('/safari-allocations/{safariAllocation}', [SafariAllocationController::class, 'destroy'])->middleware('permission:safari-allocations.delete');

    // Lease Contracts
    Route::get('/lease-contracts', [LeaseContractController::class, 'index'])->middleware('permission:vehicles.view');
    Route::get('/lease-contracts/{leaseContract}', [LeaseContractController::class, 'show'])->middleware('permission:vehicles.view');
    Route::post('/lease-contracts', [LeaseContractController::class, 'store'])->middleware('permission:vehicles.create');
    Route::put('/lease-contracts/{leaseContract}', [LeaseContractController::class, 'update'])->middleware('permission:vehicles.update');
    Route::delete('/lease-contracts/{leaseContract}', [LeaseContractController::class, 'destroy'])->middleware('permission:vehicles.delete');

    // Lease Allocations (per-trip allocations within a lease contract)
    // Driver-safe feed: the controller always scopes this route to the
    // authenticated user, so drivers never receive another driver's leases.
    Route::get('/my-lease-allocations', [LeaseAllocationController::class, 'mine']);
    Route::get('/lease-trips/{leaseAllocation}/odometer-logs/report', [LeaseOdometerLogController::class, 'report'])
        ->middleware('permission:odometer-logs.view');
    Route::get('/lease-trips/{leaseAllocation}/odometer-logs/pdf', [LeaseOdometerLogController::class, 'pdf'])
        ->middleware('permission:odometer-logs.view');
    Route::get('/lease-trips/{leaseAllocation}/odometer-logs', [LeaseOdometerLogController::class, 'index']);
    Route::post('/lease-trips/{leaseAllocation}/odometer-logs', [LeaseOdometerLogController::class, 'store'])
        ->middleware('permission:odometer-logs.create');
    Route::get('/lease-allocations', [LeaseAllocationController::class, 'index'])->middleware('permission:vehicles.view');
    Route::get('/lease-allocations/export/excel', [LeaseAllocationController::class, 'exportExcel'])->middleware('permission:vehicles.view');
    Route::get('/lease-allocations/export/pdf', [LeaseAllocationController::class, 'exportPdf'])->middleware('permission:vehicles.view');
    Route::get('/lease-allocations/{leaseAllocation}', [LeaseAllocationController::class, 'show'])->middleware('permission:vehicles.view');
    Route::post('/lease-allocations', [LeaseAllocationController::class, 'store'])->middleware('permission:vehicles.create');
    Route::put('/lease-allocations/{leaseAllocation}', [LeaseAllocationController::class, 'update'])->middleware('permission:vehicles.update');
    Route::delete('/lease-allocations/{leaseAllocation}', [LeaseAllocationController::class, 'destroy'])->middleware('permission:vehicles.delete');

    // Lease Proforma Invoices
    Route::get('/lease-proforma-invoices', [LeaseProformaInvoiceController::class, 'index'])->middleware('permission:proforma-invoices.view');
    Route::get('/lease-proforma-invoices/{leaseProformaInvoice}', [LeaseProformaInvoiceController::class, 'show'])->middleware('permission:proforma-invoices.view');
    Route::get('/lease-proforma-invoices/{leaseProformaInvoice}/pdf', [LeaseProformaInvoiceController::class, 'pdf'])->middleware('permission:proforma-invoices.view');
    Route::post('/lease-proforma-invoices', [LeaseProformaInvoiceController::class, 'store'])->middleware('permission:proforma-invoices.create');
    Route::put('/lease-proforma-invoices/{leaseProformaInvoice}', [LeaseProformaInvoiceController::class, 'update'])->middleware('permission:proforma-invoices.create');
    Route::delete('/lease-proforma-invoices/{leaseProformaInvoice}', [LeaseProformaInvoiceController::class, 'destroy'])->middleware('permission:proforma-invoices.create');
    Route::post('/lease-proforma-invoices/{leaseProformaInvoice}/payments', [LeaseProformaInvoiceController::class, 'addPayment'])->middleware('permission:invoice-payments.create');
    Route::delete('/lease-proforma-invoices/{leaseProformaInvoice}/payments/{payment}', [LeaseProformaInvoiceController::class, 'deletePayment'])->middleware('permission:invoice-payments.delete');

    Route::get('/fuel-management', [\App\Http\Controllers\Api\FuelManagementController::class, 'index'])->middleware(['permission:odometer-logs.view', 'permission:safari-allocations.view']);
    Route::post('/fuel-management/transfer', [\App\Http\Controllers\Api\FuelManagementController::class, 'saveTransfer'])->middleware('permission:odometer-logs.create');
    Route::put('/fuel-management/transfer/{entry}', [\App\Http\Controllers\Api\FuelManagementController::class, 'updateTransfer'])->middleware('permission:odometer-logs.update');
    Route::delete('/fuel-management/transfer/{entry}', [\App\Http\Controllers\Api\FuelManagementController::class, 'destroyTransfer'])->middleware('permission:odometer-logs.delete');
    Route::get('/fuel-management/export/pdf', [\App\Http\Controllers\Api\FuelManagementController::class, 'exportPdf'])->middleware(['permission:odometer-logs.view', 'permission:safari-allocations.view']);
    Route::put('/fuel-management/monthly-price', [\App\Http\Controllers\Api\FuelManagementController::class, 'saveMonthlyPrice'])->middleware(['permission:odometer-logs.update', 'permission:safari-allocations.view']);
    Route::put('/fuel-management/monthly-deduction', [\App\Http\Controllers\Api\FuelManagementController::class, 'saveMonthlyDeduction'])->middleware(['permission:odometer-logs.update', 'permission:safari-allocations.view']);
    Route::delete('/fuel-management/monthly-deduction/{vehicleId}/{month}/{deductionId}', [\App\Http\Controllers\Api\FuelManagementController::class, 'deleteMonthlyDeduction'])->middleware(['permission:odometer-logs.update', 'permission:safari-allocations.view']);
    Route::put('/fuel-management/{allocationType}/{allocationId}', [\App\Http\Controllers\Api\FuelManagementController::class, 'save'])->middleware('permission:safari-allocations.view');
    Route::delete('/fuel-management/{allocationType}/{allocationId}', [\App\Http\Controllers\Api\FuelManagementController::class, 'destroy'])->middleware('permission:odometer-logs.view');

    // Odometer Logs – per trip (safari allocation) reading history captured
    // by drivers. Idempotent on client_id so the offline outbox can retry.
    Route::get('/trips/{safariAllocation}/odometer-logs/report', [OdometerLogController::class, 'reportForTrip'])
        ->middleware('permission:safari-allocations.view');
    Route::get('/trips/{safariAllocation}/odometer-logs/pdf', [OdometerLogController::class, 'pdfForTrip'])
        ->middleware('permission:safari-allocations.view');
    Route::get('/trips/{safariAllocation}/odometer-logs', [OdometerLogController::class, 'indexForTrip'])
        ->middleware('permission:safari-allocations.view');
    Route::post('/trips/{safariAllocation}/odometer-logs', [OdometerLogController::class, 'storeForTrip'])
        ->middleware('permission:odometer-logs.create');
    Route::match(['put', 'patch'], '/odometer-logs/{odometerLog}', [OdometerLogController::class, 'update'])
        ->middleware('permission:odometer-logs.update');
    Route::delete('/odometer-logs/{odometerLog}', [OdometerLogController::class, 'destroy'])
        ->middleware('permission:odometer-logs.delete');
});
