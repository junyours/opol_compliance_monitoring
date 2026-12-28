<?php

use Inertia\Inertia;
use Illuminate\Support\Facades\Route;
use Illuminate\Foundation\Application;
use App\Http\Controllers\InspectionController;
use App\Http\Controllers\InspectionResultController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\EstablishmentReportController;
use App\Http\Controllers\StaffDashboardController;
use App\Http\Controllers\StaffScheduleController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\ChecklistQuestionController;
use App\Http\Controllers\InspectionCategoryController;
use App\Http\Controllers\EstablishmentController;
use App\Http\Controllers\EstablishmentChecklistExportController;
use App\Http\Controllers\ClearanceCertificateController;
use App\Http\Controllers\RenewalMonitoringController;
use App\Http\Controllers\ClearanceTemplateController;
use App\Http\Controllers\EstablishmentImportController;
use App\Http\Controllers\BusinessTypeController;
use App\Http\Controllers\BusinessTypeImportController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\UtilityController;
use App\Http\Controllers\AdminInspectionController;
use App\Http\Controllers\PenaltyController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\StaffProfileController;
use App\Http\Controllers\NoticeToComplyController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return redirect()->route('login');
});

// General dashboard route that redirects based on user role
Route::get('/dashboard', function () {
    if (auth()->check()) {
        $user = auth()->user();
        if ($user->role === 'staff') {
            return redirect()->route('staff.dashboard', request()->query());
        } elseif ($user->role === 'admin') {
            return redirect()->route('admin.dashboard', request()->query());
        }
    }
    return redirect()->route('login');
})->middleware('auth');



Route::get('/StaffDashboard', function () {
    return Inertia::render('StaffDashboard');
})->middleware(['auth', 'verified'])->name('staff.dashboard.main');

// Admin routes group (manual CRUD routes)
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/compliance-filter', [DashboardController::class, 'getComplianceFilterData'])->name('dashboard.compliance-filter');

    // Profile routes
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Show all establishments
    Route::get('establishments', [EstablishmentController::class, 'index'])->name('establishments.index');
    Route::get('certificates/{year}/download', [ClearanceCertificateController::class, 'downloadArchive'])
        ->whereNumber('year')
        ->name('certificates.archive.download');
    Route::get('csrf-token', fn () => response()->json(['token' => csrf_token()])->header('Cache-Control', 'no-store, private'))
        ->name('csrf-token');
    Route::get('establishments/checklist-export', EstablishmentChecklistExportController::class)->name('establishments.checklist-export');
    Route::get('establishments/utility-export', [EstablishmentChecklistExportController::class, 'utilities'])->name('establishments.utility-export');

    // Store new establishment
    Route::post('establishments', [EstablishmentController::class, 'store'])->name('establishments.store');
    Route::get('establishments/import/template', [EstablishmentImportController::class, 'template'])->name('establishments.import.template');
    Route::post('establishments/import/preview', [EstablishmentImportController::class, 'preview'])->name('establishments.import.preview');
    Route::post('establishments/import', [EstablishmentImportController::class, 'import'])->name('establishments.import');
    Route::get('establishments/{establishment}/certificates', [ClearanceCertificateController::class, 'showHistory'])->name('establishments.certificates');
    Route::get('establishments/{establishment}/clearance-certificates', [ClearanceCertificateController::class, 'index'])->name('establishments.clearance-certificates.index');
    Route::post('establishments/{establishment}/clearance-certificates', [ClearanceCertificateController::class, 'issue'])->name('establishments.clearance-certificates.issue');
    Route::get('certificates', [ClearanceCertificateController::class, 'archive'])->name('certificates.archive');
    Route::get('certificates/{year}', [ClearanceCertificateController::class, 'archiveYear'])
        ->whereNumber('year')
        ->where('year', '[0-9]{4}')
        ->name('certificates.archive.year');
    Route::get('clearance-certificates/{clearanceCertificate}/download', [ClearanceCertificateController::class, 'download'])->name('clearance-certificates.download');
    Route::get('clearance-certificates/{clearanceCertificate}/preview', [ClearanceCertificateController::class, 'preview'])->name('clearance-certificates.preview');
    Route::post('clearance-template', [ClearanceTemplateController::class, 'upload'])->name('clearance-template.upload');
    Route::delete('clearance-template', [ClearanceTemplateController::class, 'reset'])->name('clearance-template.reset');
    Route::get('clearance-template/preview', [ClearanceTemplateController::class, 'preview'])->name('clearance-template.preview');

    // Update an establishment
    Route::put('establishments/{establishment}', [EstablishmentController::class, 'update'])->name('establishments.update');

    // Deactivate an establishment (soft delete)
    Route::patch('establishments/{establishment}/deactivate', [EstablishmentController::class, 'deactivate'])->name('establishments.deactivate');

    // Delete an establishment
    Route::delete('establishments/{establishment}', [EstablishmentController::class, 'destroy'])->name('establishments.destroy');

    // Business types routes
    Route::get('business-types', [BusinessTypeController::class, 'indexPage'])->name('business-types.index-page');
    Route::get('business-types/api', [BusinessTypeController::class, 'index'])->name('business-types.index');
    Route::get('business-types/active', [BusinessTypeController::class, 'active'])->name('business-types.active');
    Route::get('business-types/import/template', [BusinessTypeImportController::class, 'template'])->name('business-types.import.template');
    Route::post('business-types/import/preview', [BusinessTypeImportController::class, 'preview'])->name('business-types.import.preview');
    Route::post('business-types/import', [BusinessTypeImportController::class, 'import'])->name('business-types.import');
    Route::post('business-types', [BusinessTypeController::class, 'store'])->name('business-types.store');
    Route::put('business-types/{businessType}', [BusinessTypeController::class, 'update'])->name('business-types.update');
    Route::delete('business-types/{businessType}', [BusinessTypeController::class, 'destroy'])->name('business-types.destroy');

    // Staff routes
    Route::get('staffs', [StaffController::class, 'index'])->name('staffs.index');
    Route::post('staffs', [StaffController::class, 'store'])->name('staffs.store');
    Route::put('staffs/{staff}', [StaffController::class, 'update'])->name('staffs.update');
    Route::patch('staffs/{staff}/deactivate', [StaffController::class, 'deactivate'])->name('staffs.deactivate');
    Route::delete('staffs/{staff}', [StaffController::class, 'destroy'])->name('staffs.destroy');

    Route::get('/inspection', [InspectionCategoryController::class, 'index'])->name('inspection');
    Route::post('/inspection', [InspectionCategoryController::class, 'store'])->name('inspection.store');
    Route::put('/inspection/{category}', [InspectionCategoryController::class, 'update'])->name('inspection.update');
    Route::delete('/inspection/{category}', [InspectionCategoryController::class, 'destroy'])->name('inspection.destroy');

    // Checklist for a category

     // Show all categories with checklist links
     Route::get('/inspection/checklists', [ChecklistQuestionController::class, 'showAllCategories'])
     ->name('category.checklist');

     // Show checklist for a specific category
     Route::get('/inspection/{category}/checklist', [ChecklistQuestionController::class, 'index'])
     ->name('inspection.checklist');

     // Store new checklist question
     Route::post('/inspection/{category}/checklist', [ChecklistQuestionController::class, 'store'])
     ->name('inspection.checklist.store');

     // Update a question
     Route::put('/inspection/checklist/{checklistQuestion}', [ChecklistQuestionController::class, 'update'])
     ->name('inspection.checklist.update');

     // Delete a question
     Route::delete('/inspection/checklist/{checklistQuestion}', [ChecklistQuestionController::class, 'destroy'])
     ->name('inspection.checklist.destroy');


    // Inspection routes
    Route::get('/inspections', [InspectionController::class, 'index'])->name('inspections.index');
    Route::post('/inspections', [InspectionController::class, 'store'])->name('inspections.store');
    Route::put('/inspections/{inspection}', [InspectionController::class, 'update'])->name('inspections.update');
    Route::delete('/inspections/{inspection}', [InspectionController::class, 'destroy'])->name('inspections.destroy');
    
    // Admin inspection results routes
    Route::get('/inspections/{inspection}/completed', [InspectionResultController::class, 'getCompletedByInspection'])->name('inspections.completed');
    Route::get('/inspection-results/{inspectionResult}', [InspectionResultController::class, 'show'])->name('inspection-results.show');
    Route::put('/inspection-results/{inspectionResult}', [InspectionResultController::class, 'update'])->name('inspection-results.update');
    Route::post('/inspection-results/{inspectionResult}/upload-photos', [InspectionResultController::class, 'uploadPhotos'])->name('inspection-results.upload-photos');
    Route::get('/inspection-results/{inspectionResult}/pdf', [InspectionResultController::class, 'generatePDF'])->name('inspection-results.pdf');
    Route::post('/inspection-results/{inspectionResult}/email-pdf', [InspectionResultController::class, 'emailPDF'])->name('inspection-results.email-pdf');
    
    // Establishment inspection history
    Route::get('/establishments/{establishment}/inspection-history', [InspectionResultController::class, 'getEstablishmentInspectionHistory'])->name('establishments.inspection-history');
    
    // Establishment penalties
    Route::get('/establishments/{establishment}/penalties', [InspectionResultController::class, 'getEstablishmentPenalties'])->name('establishments.penalties');
    
    // Admin manual inspection entry routes
    Route::get('/inspection/create', [AdminInspectionController::class, 'create'])->name('admin.inspection.create');
    Route::post('/inspection-store', [AdminInspectionController::class, 'store'])->name('admin.inspection.store');
    
    // Duplicate inspection check route
    Route::get('/inspection/check-duplicate', [AdminInspectionController::class, 'checkDuplicate'])->name('inspection.check-duplicate');
    
    // Establishment Monitoring
    Route::get('/monitoring', [InspectionResultController::class, 'monitoring'])->name('monitoring.index');
    Route::get('/renewal-monitoring', [RenewalMonitoringController::class, 'index'])->name('renewal-monitoring.index');
    Route::post('/renewal-cases', [RenewalMonitoringController::class, 'store'])->name('renewal-cases.store');
    Route::get('/renewal-cases/{renewalCase}', [RenewalMonitoringController::class, 'show'])->name('renewal-cases.show');
    Route::post('/renewal-cases/{renewalCase}/requirements', [RenewalMonitoringController::class, 'storeRequirement'])->name('renewal-cases.requirements.store');
    Route::put('/renewal-requirements/{renewalRequirement}', [RenewalMonitoringController::class, 'updateRequirement'])->name('renewal-requirements.update');
    Route::get('/renewal-requirements/{renewalRequirement}/document', [RenewalMonitoringController::class, 'downloadDocument'])->name('renewal-requirements.document');

    // Penalty routes
    Route::post('/penalties/upload-document', [PenaltyController::class, 'uploadDocument'])->name('penalties.upload-document');
    Route::get('/penalties/inspection-result/{inspectionResultId}', [PenaltyController::class, 'getByInspectionResult'])->name('penalties.by-inspection-result');
    Route::get('/penalties/establishment/{establishment}/previous-unpaid', [InspectionResultController::class, 'getPreviousUnpaidPenalties'])->name('penalties.previous-unpaid');
    Route::put('/penalties/{penalty}', [PenaltyController::class, 'updatePenalty'])->name('penalties.update');
    Route::patch('/penalties/{penalty}/status', [PenaltyController::class, 'updateStatus'])->name('penalties.update-status');
    Route::delete('/penalties/{penalty}/document', [PenaltyController::class, 'deleteDocument'])->name('penalties.delete-document');

    // Reports
    Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
    Route::get('/reports/data', [ReportsController::class, 'getData'])->name('reports.data');
    Route::get('/reports/export/{type}', [ReportsController::class, 'export'])->name('reports.export');
    
    // Checklist Response Reports
    Route::get('/reports/checklist-responses', [ReportsController::class, 'checklistResponses'])->name('reports.checklist-responses');
    Route::get('/reports/checklist-responses/data', [ReportsController::class, 'getChecklistResponseData'])->name('reports.checklist-responses.data');
    Route::get('/reports/checklist-responses/export', [ReportsController::class, 'exportChecklistResponses'])->name('reports.checklist-responses.export');
    Route::get('/reports/checklist-responses/question-details/{questionId}', [ReportsController::class, 'getQuestionDetails'])->name('reports.checklist-responses.question-details');
    
    // Establishment Reports
    Route::get('/reports/establishments', [EstablishmentReportController::class, 'index'])->name('reports.establishments');
    Route::get('/reports/establishments/data', [EstablishmentReportController::class, 'getData'])->name('reports.establishments.data');
    Route::get('/reports/establishments/export', [EstablishmentReportController::class, 'export'])->name('reports.establishments.export');
    
    Route::get('/reports/comprehensive-data', [ReportsController::class, 'getComprehensiveDataReports'])->name('reports.comprehensive-data');
    Route::get('/reports/comprehensive-data/page', [ReportsController::class, 'comprehensiveDataPage'])->name('reports.comprehensive-data.page');
    
    // Filter options for comprehensive data reports
    Route::get('/reports/filters/establishments', [ReportsController::class, 'getEstablishmentsForFilters'])->name('reports.filters.establishments');
    Route::get('/reports/filters/categories', [ReportsController::class, 'getCategoriesForFilters'])->name('reports.filters.categories');
    Route::get('/reports/filters/questions', [ReportsController::class, 'getQuestionsForFilters'])->name('reports.filters.questions');
    
    // Notice to Comply routes
    Route::get('/notice-to-comply', [NoticeToComplyController::class, 'index'])->name('notice-to-comply.index');
    Route::get('/notice-to-comply/data', [NoticeToComplyController::class, 'getData'])->name('notice-to-comply.data');
    Route::post('/notice-to-comply/{id}/comply', [NoticeToComplyController::class, 'markAsComplied'])->name('notice-to-comply.comply');
    Route::get('/notice-to-comply/export', [NoticeToComplyController::class, 'export'])->name('notice-to-comply.export');
    Route::get('/notice-to-comply/excel', [NoticeToComplyController::class, 'exportExcel'])->name('notice-to-comply.excel');
    Route::get('/notice-to-comply/establishments', [NoticeToComplyController::class, 'getEstablishmentsForFilters'])->name('notice-to-comply.establishments');
    Route::get('/notice-to-comply/questions', [NoticeToComplyController::class, 'getQuestionsForFilters'])->name('notice-to-comply.questions');
    
    // Debug route for comprehensive data
    Route::get('/debug/comprehensive-data', function() {
        $expiredResponses = \App\Models\InspectionChecklistResponse::with(['checklistQuestion', 'inspectionResult.establishment'])
            ->whereNotNull('notes')
            ->where('notes', '!=', '')
            ->limit(5)
            ->get();
        
        echo "<h2>Debug: Expired Checklist Responses</h2>";
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>ID</th><th>Response</th><th>Notes</th><th>Question</th><th>Establishment</th></tr>";
        
        foreach ($expiredResponses as $response) {
            echo "<tr>";
            echo "<td>{$response->id}</td>";
            echo "<td>{$response->response}</td>";
            echo "<td>{$response->notes}</td>";
            echo "<td>" . ($response->checklistQuestion->question ?? 'N/A') . "</td>";
            echo "<td>" . ($response->inspectionResult->establishment->name ?? 'N/A') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
        
        echo "<h2>Debug: Conditional Field Responses</h2>";
        $conditionalResponses = \App\Models\ConditionalFieldResponse::with(['checklistQuestion', 'inspectionResult.establishment'])
            ->limit(5)
            ->get();
            
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>ID</th><th>Field Name</th><th>Field Value</th><th>Question</th><th>Establishment</th></tr>";
        
        foreach ($conditionalResponses as $response) {
            echo "<tr>";
            echo "<td>{$response->id}</td>";
            echo "<td>{$response->field_name}</td>";
            echo "<td>{$response->field_value}</td>";
            echo "<td>" . ($response->checklistQuestion->question ?? 'N/A') . "</td>";
            echo "<td>" . ($response->inspectionResult->establishment->name ?? 'N/A') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
        
        echo "<h2>Total Counts</h2>";
        echo "<p>Expired Checklist Responses: " . $expiredResponses->count() . "</p>";
        echo "<p>Conditional Field Responses: " . $conditionalResponses->count() . "</p>";
    });

    // Debug route for checklist responses
    Route::get('/debug/checklist-responses', function() {
        $responses = \App\Models\InspectionChecklistResponse::with(['checklistQuestion', 'inspectionResult'])->limit(10)->get();
        
        echo "<h2>Debug: Checklist Responses from Database</h2>";
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>ID</th><th>Response</th><th>Type</th><th>Question</th><th>Classification</th></tr>";
        
        foreach ($responses as $response) {
            $responseStr = $response->response;
            $type = gettype($responseStr);
            
            // Simple classification test
            $classification = 'unknown';
            if (empty($responseStr)) {
                $classification = 'empty';
            } elseif (strtolower(trim($responseStr)) === 'n/a' || str_contains(strtolower($responseStr), 'not applicable')) {
                $classification = 'na';
            } elseif (in_array(strtolower(trim($responseStr)), ['yes', 'compliant', 'pass', 'positive', 'ok', 'okay', 'approved', 'satisfactory', 'good', 'excellent', 'complete', 'done', 'true', '1', 'present', 'available', 'installed', 'functional', 'working', 'operational'])) {
                $classification = 'positive';
            } elseif (in_array(strtolower(trim($responseStr)), ['no', 'non_compliant', 'fail', 'negative', 'not', 'disapproved', 'unsatisfactory', 'poor', 'incomplete', 'pending', 'false', '0', 'violated', 'violation', 'issue', 'problem', 'deficiency', 'non-present', 'absent', 'unavailable', 'not installed', 'non-functional', 'broken', 'malfunctioning'])) {
                $classification = 'negative';
            }
            
            echo "<tr>";
            echo "<td>" . $response->id . "</td>";
            echo "<td>'" . htmlspecialchars($responseStr) . "'</td>";
            echo "<td>" . $type . "</td>";
            echo "<td>" . htmlspecialchars($response->checklistQuestion->question ?? 'N/A') . "</td>";
            echo "<td><strong>" . $classification . "</strong></td>";
            echo "</tr>";
        }
        
        echo "</table>";
        
        // Count all responses
        $allResponses = \App\Models\InspectionChecklistResponse::count();
        echo "<h3>Total Responses: " . $allResponses . "</h3>";
        
        // Count by simple classification
        $positiveCount = 0;
        $negativeCount = 0;
        $naCount = 0;
        
        $allResponsesData = \App\Models\InspectionChecklistResponse::get();
        foreach ($allResponsesData as $response) {
            $responseStr = $response->response;
            if (empty($responseStr)) {
                $naCount++;
            } elseif (strtolower(trim($responseStr)) === 'n/a' || str_contains(strtolower($responseStr), 'not applicable')) {
                $naCount++;
            } elseif (in_array(strtolower(trim($responseStr)), ['yes', 'compliant', 'pass', 'positive', 'ok', 'okay', 'approved', 'satisfactory', 'good', 'excellent', 'complete', 'done', 'true', '1', 'present', 'available', 'installed', 'functional', 'working', 'operational'])) {
                $positiveCount++;
            } elseif (in_array(strtolower(trim($responseStr)), ['no', 'non_compliant', 'fail', 'negative', 'not', 'disapproved', 'unsatisfactory', 'poor', 'incomplete', 'pending', 'false', '0', 'violated', 'violation', 'issue', 'problem', 'deficiency', 'non-present', 'absent', 'unavailable', 'not installed', 'non-functional', 'broken', 'malfunctioning'])) {
                $negativeCount++;
            }
        }
        
        echo "<h3>Simple Classification Counts:</h3>";
        echo "<ul>";
        echo "<li>Positive: " . $positiveCount . "</li>";
        echo "<li>Negative: " . $negativeCount . "</li>";
        echo "<li>N/A: " . $naCount . "</li>";
        echo "</ul>";
        
        exit;
    });

});

// Staff routes group
Route::middleware(['auth', 'staff'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('/dashboard', [StaffDashboardController::class, 'dashboard'])->name('dashboard');
    Route::get('/schedule', [StaffScheduleController::class, 'index'])->name('schedule');
    Route::get('/schedule/{inspection}/create', [StaffScheduleController::class, 'create'])->name('inspection.create');
    Route::post('/inspection/store', [InspectionResultController::class, 'store'])->name('inspection.store');
    
    // Duplicate inspection check route for staff
    Route::get('/inspection/check-duplicate', [InspectionResultController::class, 'checkDuplicate'])->name('inspection.check-duplicate');
    
    // Establishment routes for staff
    Route::get('/establishments', [EstablishmentController::class, 'staffIndex'])->name('establishments.index');
    Route::post('/establishments', [EstablishmentController::class, 'store'])->name('establishments.store');
    Route::put('/establishments/{establishment}', [EstablishmentController::class, 'update'])->name('establishments.update');
    
    // Inspection results routes
    Route::get('/inspections', [InspectionResultController::class, 'myInspections'])->name('inspections.index');
    Route::get('/inspections/{inspectionResult}', [InspectionResultController::class, 'show'])->name('inspections.show');
    Route::get('/inspections/{inspectionResult}/edit', [InspectionResultController::class, 'edit'])->name('inspections.edit');
    Route::put('/inspections/{inspectionResult}', [InspectionResultController::class, 'update'])->name('inspections.update');
    
    // Notification routes
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');
    Route::post('/notifications/{id}/mark-read', [NotificationController::class, 'markAsRead'])->name('notifications.mark-read');
    Route::post('/notifications/clear-old', [NotificationController::class, 'clearOld'])->name('notifications.clear-old');
    Route::get('/notifications/count', [NotificationController::class, 'getCount'])->name('notifications.count');
    
    // Profile routes
    Route::get('/profile', [StaffProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [StaffProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/signature', [StaffProfileController::class, 'saveSignature'])->name('profile.signature.save');
    Route::delete('/profile', [StaffProfileController::class, 'destroy'])->name('profile.destroy');
    
    // Add more staff routes here as needed
    // Route::get('/reports', [StaffReportController::class, 'index'])->name('reports');
});

// Utilities routes (outside admin group)
Route::middleware('auth')->group(function () {
    Route::get('/utilities', [UtilityController::class, 'index'])
         ->name('utilities.index');
    Route::post('/utilities', [UtilityController::class, 'store'])
         ->name('utilities.store');
    Route::patch('/utilities/{utility}', [UtilityController::class, 'update'])
         ->name('utilities.update');
    Route::delete('/utilities/{utility}', [UtilityController::class, 'destroy'])
         ->name('utilities.destroy');
});


require __DIR__.'/auth.php';
