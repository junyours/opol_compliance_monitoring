<?php

namespace App\Http\Controllers;

use App\Models\InspectionResult;
use App\Models\InspectionChecklistResponse;
use App\Models\InspectionUtilityData;
use App\Models\ConditionalFieldResponse;
use App\Models\Inspection;
use App\Models\Establishment;
use App\Models\ChecklistQuestion;
use App\Models\Utility;
use App\Models\InspectionCategory;
use App\Models\Penalty;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use App\Mail\InspectionReportMail;

class InspectionResultController extends Controller
{
    /**
     * Store a newly created inspection result.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'inspection_id' => 'required|exists:inspections,id',
            'establishment_id' => [
                'required',
                'exists:establishments,id',
                function ($attribute, $value, $fail) use ($request) {
                    // Check if this establishment has already been inspected for this inspection
                    $exists = InspectionResult::where('inspection_id', $request->inspection_id)
                        ->where('establishment_id', $value)
                        ->exists();
                    
                    if ($exists) {
                        $fail('This establishment has already been inspected for this inspection schedule.');
                    }
                }
            ],
            'checklist_responses' => 'required|array',
            'compliance_status' => 'nullable|string|in:compliant,not_compliant',
            'automated_recommendations' => 'nullable|array',
            'checklist_responses.*.question_id' => 'required|exists:checklist_questions,id',
            'checklist_responses.*.response' => 'required|string',
            'checklist_responses.*.notes' => 'nullable|string',
            'checklist_responses.*.remarks' => 'nullable|string',
            'utility_data' => 'nullable|array',
            'conditional_fields' => 'nullable|array',
            'other_remarks' => 'nullable|string',
            'recommendations' => 'nullable|string',
            'recommendation_checks' => 'nullable|array',
            'recommendation_checks.comply_lacking_permits' => 'boolean',
            'recommendation_checks.provide_lacking_facilities' => 'boolean',
            'recommendation_checks.others' => 'boolean',
            // Signature validations
            'inspector_signature' => 'required|string',
            'receiver_name' => 'required|string|max:255',
            'receiver_signature' => 'required|string',
        ]);

        try {
            DB::beginTransaction();

            // Create inspection result
            $inspectionResult = InspectionResult::create([
                'inspection_id' => $validated['inspection_id'],
                'establishment_id' => $validated['establishment_id'],
                'staff_id' => auth()->user()->staff?->id,
                'other_remarks' => $validated['other_remarks'] ?? null,
                'recommendations' => $validated['recommendations'] ?? null,
                'comply_lacking_permits' => $validated['recommendation_checks']['comply_lacking_permits'] ?? false,
                'provide_lacking_facilities' => $validated['recommendation_checks']['provide_lacking_facilities'] ?? false,
                'others_recommendation' => $validated['recommendation_checks']['others'] ?? false,
                'status' => 'submitted',
                'compliance_status' => $validated['compliance_status'] ?? null,
                'automated_recommendations' => $validated['automated_recommendations'] ?? null,
                // Add signature fields
                'inspector_signature' => $validated['inspector_signature'],
                'receiver_name' => $validated['receiver_name'],
                'receiver_signature' => $validated['receiver_signature'],
            ]);

            // Store checklist responses
            foreach ($validated['checklist_responses'] as $response) {
                InspectionChecklistResponse::create([
                    'inspection_result_id' => $inspectionResult->id,
                    'checklist_question_id' => $response['question_id'],
                    'response' => $response['response'],
                    'notes' => $response['notes'] ?? null,
                    'remarks' => $response['remarks'] ?? null,
                ]);
            }

            // Store utility data
            if (!empty($validated['utility_data'])) {
                foreach ($validated['utility_data'] as $utilityId => $data) {
                    if (!empty($data)) {
                        InspectionUtilityData::create([
                            'inspection_result_id' => $inspectionResult->id,
                            'utility_id' => $utilityId,
                            'data' => $data,
                        ]);
                    }
                }
            }

            // Store conditional field responses
            if (!empty($validated['conditional_fields'])) {
                foreach ($validated['conditional_fields'] as $questionId => $fields) {
                    foreach ($fields as $fieldName => $fieldValue) {
                        ConditionalFieldResponse::create([
                            'inspection_result_id' => $inspectionResult->id,
                            'checklist_question_id' => $questionId,
                            'field_name' => $fieldName,
                            'field_value' => $fieldValue,
                        ]);
                    }
                }
            }

            DB::commit();

            return redirect()
                ->route('staff.schedule')
                ->with('success', 'Inspection completed successfully!');

        } catch (\Exception $e) {
            DB::rollBack();
            
            return back()
                ->withInput()
                ->with('error', 'Failed to save inspection: ' . $e->getMessage());
        }
    }

    /**
     * Get penalties for an establishment.
     */
    public function getEstablishmentPenalties(Establishment $establishment)
    {
        $penalties = Penalty::where('establishment_id', $establishment->id)
            ->with(['inspection', 'inspectionResult'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'penalties' => $penalties
        ]);
    }

    /**
     * Get previous unpaid penalties for penalty assignment.
     */
    public function getPreviousUnpaidPenalties(Establishment $establishment)
    {
        $unpaidPenalties = Penalty::where('establishment_id', $establishment->id)
            ->where('status', 'unpaid')
            ->with(['inspection', 'inspectionResult'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'unpaid_penalties' => $unpaidPenalties
        ]);
    }

    /**
     * Generate PDF for inspection result.
     */
    public function generatePDF(InspectionResult $inspectionResult)
    {
        // Configure Dompdf
        $options = new Options([
            'defaultFont' => 'Times New Roman',
            'isRemoteEnabled' => false, // Disable remote images
            'isHtml5ParserEnabled' => true,
            'isPhpEnabled' => true,
            'chroot' => public_path(), // Restrict to public directory
        ]);
        
        $dompdf = new Dompdf($options);
        
        // Get HTML content
        $html = $this->getPDFHTML($inspectionResult);
        
        // Load HTML
        $dompdf->loadHtml($html);
        
        // Set paper size and orientation
        $dompdf->setPaper('A4', 'portrait');
        
        // Render PDF
        $dompdf->render();
        
        // Generate filename
        $filename = (Str::slug($inspectionResult->establishment?->name ?? '') ?: 'inspection-result') . '.pdf';
        
        // Download PDF
        return $dompdf->stream($filename, [
            'Attachment' => true
        ]);
    }

    /**
     * Email PDF for inspection result.
     */
    public function emailPDF(Request $request, InspectionResult $inspectionResult)
    {
        $request->validate([
            'email' => 'required|email',
            'subject' => 'nullable|string|max:255',
            'message' => 'nullable|string|max:1000'
        ]);

        try {
            // Configure Dompdf
            $options = new Options([
                'defaultFont' => 'Times New Roman',
                'isRemoteEnabled' => false,
                'isHtml5ParserEnabled' => true,
                'isPhpEnabled' => true,
                'chroot' => public_path(),
            ]);
            
            $dompdf = new Dompdf($options);
            
            // Get HTML content
            $html = $this->getPDFHTML($inspectionResult);
            
            // Load HTML
            $dompdf->loadHtml($html);
            
            // Set paper size and orientation
            $dompdf->setPaper('A4', 'portrait');
            
            // Render PDF
            $dompdf->render();
            
            // Save PDF to temporary file
            $filename = 'inspection-result-' . $inspectionResult->id . '-' . date('Y-m-d') . '.pdf';
            $tempDir = storage_path('app/temp');
            
            // Create temp directory if it doesn't exist
            if (!is_dir($tempDir)) {
                mkdir($tempDir, 0755, true);
            }
            
            $pdfPath = $tempDir . '/' . $filename;
            file_put_contents($pdfPath, $dompdf->output());
            
            // Send email
            Mail::to($request->email)->send(new InspectionReportMail(
                $inspectionResult,
                $pdfPath,
                $request->subject ?? 'Inspection Report',
                $request->message ?? 'Please find attached the inspection report.'
            ));
            
            // Clean up temporary file
            if (file_exists($pdfPath)) {
                unlink($pdfPath);
            }
            
            return response()->json([
                'success' => true,
                'message' => 'PDF successfully sent to ' . $request->email
            ]);
            
        } catch (\Exception $e) {
            // Clean up temporary file if it exists
            if (isset($pdfPath) && file_exists($pdfPath)) {
                unlink($pdfPath);
            }
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to send email: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get HTML content for PDF generation.
     */
    private function getPDFHTML($inspectionResult)
    {
        $establishment = $inspectionResult->establishment;
        $inspection = $inspectionResult->inspection;
        $staff = $inspectionResult->staff;
        $utilityData = $inspectionResult->utilityData;
        
        // Load checklist responses with their relationships
        $checklistResponses = $inspectionResult->checklistResponses()
            ->with('checklistQuestion.category')
            ->get();
            
        // Load conditional field responses with their relationships
        $conditionalFieldResponses = $inspectionResult->conditionalFieldResponses()
            ->with('checklistQuestion')
            ->get();

        // Group responses by category
        $groupedResponses = [];
        foreach ($checklistResponses as $response) {
            // Debug: Check if the relationship is loaded
            $question = $response->checklistQuestion;
            $category = $question?->category;
            
            $categoryName = $category?->name ?? 'Uncategorized';
            $questionText = $question?->question ?? 'Question not available';
            
            if (!isset($groupedResponses[$categoryName])) {
                $groupedResponses[$categoryName] = [];
            }
            $groupedResponses[$categoryName][] = $response;
        }

        // Group conditional field responses by question
        $groupedConditionalFields = [];
        foreach ($conditionalFieldResponses as $conditionalField) {
            $questionId = $conditionalField->checklist_question_id;
            if (!isset($groupedConditionalFields[$questionId])) {
                $groupedConditionalFields[$questionId] = [];
            }
            $groupedConditionalFields[$questionId][$conditionalField->field_name] = $conditionalField->field_value;
        }

        $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Inspection Report</title>
    <style>
        @page {
            size: A4;
            margin: 10mm;
        }
        body { 
            font-family: Times New Roman, serif; 
            margin: 0; 
            padding: 0;
            line-height: 1.0;
            color: #17243a;
            background: #fffdf8;
            font-size: 12px;
        }
        .header { 
            text-align: center; 
            margin-bottom: 10px; 
            border-bottom: 2px double #b79752;
            padding-bottom: 5px;
        }
        .header-content {
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 0 20px;
            gap: 20px;
        }
        .header-text {
            text-align: center;
            flex: 1;
        }
        .header h1 { 
            margin: 0; 
            font-size: 14px;
            font-weight: bold;
        }
        .header h2 { 
            margin: 2px 0; 
            font-size: 12px;
            font-weight: normal;
        }
        .header h2.menro {
            font-size: 14px;
            font-weight: bold;
            margin-top: 5px;
        }
        .logo {
            width: 60px;
            height: 60px;
            flex-shrink: 0;
        }
        .main-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 30px;
        }
        .signature-section {
            margin-top: 40px;
            page-break-inside: avoid;
        }
        .signature-container {
            position: relative;
            height: 60px;
            margin-bottom: 20px;
            text-align: center;
        }
        .signature-content {
            position: absolute;
            bottom: 20px;
            left: 0;
            right: 0;
            height: 25px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .signature-content img {
            max-height: 25px;
            max-width: 100px;
            object-fit: contain;
        }
        .printed-name {
            border-bottom: 1px solid #b79752;
            display: inline-block;
            padding: 0 10px;
            font-size: 14px;
            font-weight: bold;
            min-width: 200px;
            text-align: center;
            position: absolute;
            bottom: 0;
            left: 50%;
            transform: translateX(-50%);
        }
        .signature-info {
            margin-top: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 11px;
        }
        .main-table th, .main-table td {
            border: 1px solid #c5a45e;
            padding: 3px;
            text-align: left;
            vertical-align: top;
        }
        .main-table th {
            background: #edf1f7;
            color: #17365d;
            font-weight: bold;
            text-align: center;
            font-size: 10px;
        }
        .section-header {
            background: #17365d;
            color: #fffdf8;
            border-top: 1px solid #b79752;
            border-bottom: 1px solid #b79752;
            font-weight: bold;
            text-align: center;
            font-size: 11px;
            text-transform: uppercase;
        }
        .main-table th.section-header, .checklist-table th.section-header {
            background: #17365d;
            color: #fffdf8;
        }
        .label {
            color: #17365d;
            font-weight: bold;
            font-size: 10px;
            white-space: nowrap;
            width: 25%;
        }
        .value {
            font-size: 10px;
            width: 25%;
        }
        .checklist-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 9px;
        }
        .checklist-table th, .checklist-table td {
            border: 1px solid #c5a45e;
            padding: 2px;
            text-align: left;
            vertical-align: top;
            font-size: 9px;
        }
        .checklist-table th {
            background: #17365d;
            color: #fffdf8;
            font-weight: bold;
            text-align: center;
            font-size: 9px;
        }
        .response-yes {
            background: #e8f1eb;
            color: #234b36;
            text-align: center;
            font-weight: bold;
        }
        .response-no {
            background: #f4e7e8;
            color: #702b37;
            text-align: center;
            font-weight: bold;
        }
        .response-na {
            background: #f0eee8;
            color: #45413a;
            text-align: center;
            font-weight: bold;
        }
        .remarks-text {
            font-size: 9px;
            font-style: italic;
            color: #555;
        }
        .conditional-fields {
            background: #f8f3e7;
            border: 1px solid #c5a45e;
            padding: 2px;
            margin: 1px 0;
            border-radius: 2px;
        }
        .conditional-label {
            font-weight: bold;
            color: #17365d;
            font-size: 8px;
        }
        .conditional-value {
            color: #263d5b;
            font-size: 8px;
        }
        .footer { 
            margin-top: 15px; 
            text-align: left; 
            font-size: 11px; 
            color: #263d5b;
            border-top: 1px solid #b79752;
            padding-top: 10px;
        }
        .signature-section {
            margin-top: 20px;
            page-break-inside: avoid;
        }
        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .signature-table td {
            border: none;
            padding: 3px;
            text-align: left;
            vertical-align: top;
            font-size: 11px;
        }
        .signature-line {
            border-bottom: 1px solid #b79752;
            height: 25px;
            margin-bottom: 3px;
            width: 200px;
        }
        .no-break {
            page-break-inside: avoid;
        }
        .page-decoration {
            position: fixed;
            top: -8mm;
            right: -8mm;
            bottom: -8mm;
            left: -8mm;
            z-index: -1;
            border: 3px solid #17365d;
            outline: 1px solid #c5a45e;
        }
        .page-decoration .inner-frame {
            position: absolute;
            top: 2mm;
            right: 2mm;
            bottom: 2mm;
            left: 2mm;
            border: 1px solid #d6b866;
        }
        .page-decoration .building-watermark {
            position: absolute;
            left: 10mm;
            bottom: 3mm;
            width: 170mm;
            height: auto;
            opacity: 0.12;
        }
        .page-decoration .corner {
            position: absolute;
            width: 0;
            height: 0;
        }
        .page-decoration .top-left {
            top: 0;
            left: 0;
            border-top: 10mm solid #17365d;
            border-right: 14mm solid transparent;
        }
        .page-decoration .top-right {
            top: 0;
            right: 0;
            border-top: 10mm solid #17365d;
            border-left: 14mm solid transparent;
        }
        .page-decoration .bottom-left {
            bottom: 0;
            left: 0;
            border-bottom: 10mm solid #17365d;
            border-right: 14mm solid transparent;
        }
        .page-decoration .bottom-right {
            right: 0;
            bottom: 0;
            border-bottom: 10mm solid #17365d;
            border-left: 14mm solid transparent;
        }
    </style>
</head>
<body>';

        // Header with logos - using absolute file paths
        $logoPath = public_path('images/logo.png');
        $opolLogoPath = public_path('images/opol-logo.png');
        
        // Convert to base64 for embedding
        $logoBase64 = '';
        $opolLogoBase64 = '';
        
        if (file_exists($logoPath)) {
            $logoData = file_get_contents($logoPath);
            $logoBase64 = 'data:image/png;base64,' . base64_encode($logoData);
        }
        
        if (file_exists($opolLogoPath)) {
            $opolLogoData = file_get_contents($opolLogoPath);
            $opolLogoBase64 = 'data:image/png;base64,' . base64_encode($opolLogoData);
        }

        $buildingImagePath = public_path('images/bagong-opol.jpg');
        $buildingImageData = file_get_contents($buildingImagePath);
        if ($buildingImageData === false) {
            throw new \RuntimeException('Unable to read the Opol background image.');
        }
        $buildingImageBase64 = 'data:image/jpeg;base64,' . base64_encode($buildingImageData);

        $html .= '<div class="page-decoration">
            <div class="inner-frame"></div>
            <img class="building-watermark" src="' . $buildingImageBase64 . '" alt="">
            <span class="corner top-left"></span>
            <span class="corner top-right"></span>
            <span class="corner bottom-left"></span>
            <span class="corner bottom-right"></span>
        </div>';
        
        $html .= '<table style="width: 100%; margin-bottom: 10px; border-bottom: 2px double #b79752; padding-bottom: 5px;">
            <tr>
                <td style="width: 80px; vertical-align: middle; text-align: left;">
                    <img src="' . $opolLogoBase64 . '" alt="Left Logo" width="80">
                </td>
                <td style="text-align: center; vertical-align: middle;">
                    <h3 style="margin: 0; font-size: 14px; font-weight: bold;">Republic of the Philippines</h3>
                    <p style="margin: 2px 0; font-size: 12px;">Province of Misamis Oriental</p>
                    <p style="margin: 2px 0; font-size: 12px;">Municipality of Opol</p>
                    <p style="margin: 2px 0; font-size: 12px;">--o0o--</p>
                    <p style="margin: 5px 0 0 0; font-size: 14px; font-weight: bold; font-family: \"Old English Text MT\", \"Times New Roman\", serif;">
                        Municipal Environmental and Natural Resources Office
                    </p>
                </td>
                <td style="width: 80px; vertical-align: middle; text-align: right;">
                    <img src="' . $logoBase64 . '" alt="Right Logo" width="80">
                </td>
            </tr>
        </table>';

        // Main Information Table
        $html .= '<table class="main-table">
            <tr>
                <th colspan="4" class="section-header">Establishment Information</th>
            </tr>
            <tr>
                <td width="15%" class="label">Business Name:</td>
                <td width="35%" class="value">' . htmlspecialchars($establishment->name ?? 'N/A') . '</td>
                <td width="15%" class="label">Business Type:</td>
                <td width="35%" class="value">' . htmlspecialchars($establishment->businessType->name ?? 'N/A') . '</td>
            </tr>
            <tr>
                <td class="label">Address:</td>
                <td class="value">' . htmlspecialchars($establishment->address ?? 'N/A') . '</td>
                <td class="label">Owner/Manager:</td>
                <td class="value">' . htmlspecialchars($establishment->proponent ?? 'N/A') . '</td>
            </tr>
            <tr>
                <td class="label">Contact No:</td>
                <td class="value">' . htmlspecialchars($establishment->contact_number ?? 'N/A') . '</td>
                <td class="label">Email:</td>
                <td class="value">' . htmlspecialchars($establishment->email ?? 'N/A') . '</td>
            </tr>
            <tr>
                <th colspan="4" class="section-header">Inspection Details</th>
            </tr>
            <tr>
                <td class="label">Inspection Date:</td>
                <td class="value">' . date('M j, Y', strtotime($inspection->inspection_timestamp ?? 'now')) . '</td>
                <td class="label">Quarter:</td>
                <td class="value">' . htmlspecialchars($inspection->quarter ?? 'N/A') . '</td>
            </tr>
            <tr>
                <td class="label">Inspector:</td>
                <td class="value">' . htmlspecialchars(($staff->first_name ?? '') . ' ' . ($staff->last_name ?? '')) . '</td>
                <td class="label">Report Date:</td>
                <td class="value">' . date('M j, Y', strtotime($inspectionResult->created_at)) . '</td>
            </tr>
        </table>';

        // Checklist Results Table
        $html .= '<table class="checklist-table">
            <tr>
                <th width="5%">#</th>
                <th width="45%">Question</th>
                <th width="15%">Response</th>
                <th width="20%">Certificate/Documents Numbers</th>
                <th width="15%">Remarks</th>
            </tr>';

        $questionNumber = 1;
        foreach ($groupedResponses as $category => $responses) {
            // Category row
            $html .= '<tr>
                <td colspan="5" style="background: #f5f0e5; color: #17365d; font-weight: bold; text-align: left; padding-left: 10px;">
                    ' . htmlspecialchars($category) . '
                </td>
            </tr>';
            
            foreach ($responses as $response) {
                $responseClass = $response->response === 'yes' ? 'response-yes' : 
                               ($response->response === 'no' ? 'response-no' : 'response-na');
                $responseText = $response->response === 'N/A' ? 'N/A' : 
                               ucfirst($response->response);
                
                $questionText = $response->checklistQuestion?->question ?? 'Question not available';
                $remarksText = '';
                if ($response->notes) {
                    $remarksText .= 'Notes: ' . $response->notes;
                }
                if ($response->remarks) {
                    if ($remarksText) $remarksText .= ' | ';
                    $remarksText .= 'Remarks: ' . $response->remarks;
                }
                
                // Add conditional fields if they exist
                $conditionalFieldsHtml = '';
                if (isset($groupedConditionalFields[$response->checklist_question_id])) {
                    $conditionalFields = $groupedConditionalFields[$response->checklist_question_id];
                    foreach ($conditionalFields as $fieldName => $fieldValue) {
                        $label = ucwords(str_replace('_', ' ', $fieldName));
                        $conditionalFieldsHtml .= '<div>';
                        $conditionalFieldsHtml .= '<span class="conditional-label">' . htmlspecialchars($label) . ':</span> ';
                        $conditionalFieldsHtml .= '<span class="conditional-value">' . htmlspecialchars($fieldValue ?: 'N/A') . '</span>';
                        $conditionalFieldsHtml .= '</div>';
                    }
                }
                
                $html .= '<tr>
                    <td style="text-align: center;">' . $questionNumber . '</td>
                    <td>' . htmlspecialchars($questionText) . '</td>
                    <td class="' . $responseClass . '">' . $responseText . '</td>
                    <td class="conditional-fields">' . $conditionalFieldsHtml . '</td>
                    <td class="remarks-text">' . htmlspecialchars($remarksText) . '</td>
                </tr>';
                $questionNumber++;
            }
        }

        $html .= '</table>';

        // Utility Data (if exists)
        if ($utilityData && $utilityData->count() > 0) {
            foreach ($utilityData as $utility) {
                $formName = $utility->utility->form_name ?? 'Utility Form';
                $rows = is_array($utility->utility->rows) ? $utility->utility->rows : [];
                $columns = is_array($utility->utility->columns) ? $utility->utility->columns : [];
                $data = is_array($utility->data) ? $utility->data : [];
                
                if (!empty($rows) && !empty($columns)) {
                    $html .= '<table class="checklist-table no-break">
                        <tr>
                            <th colspan="' . (count($columns) + 1) . '" class="section-header">' . htmlspecialchars($formName) . '</th>
                        </tr>
                        <tr>
                            <th>Item</th>';
                    
                    foreach ($columns as $column) {
                        $columnName = is_array($column) ? ($column['name'] ?? 'Unknown') : $column->name ?? 'Unknown';
                        $html .= '<th>' . htmlspecialchars($columnName) . '</th>';
                    }
                    
                    $html .= '</tr>';
                    
                    foreach ($rows as $row) {
                        $rowName = is_array($row) ? ($row['name'] ?? 'Unknown') : $row->name ?? 'Unknown';
                        $html .= '<tr>
                            <td style="font-weight: bold;">' . htmlspecialchars($rowName) . '</td>';
                        
                        foreach ($columns as $column) {
                            $columnName = is_array($column) ? ($column['name'] ?? 'Unknown') : $column->name ?? 'Unknown';
                            $key = $rowName . '_' . $columnName;
                            $value = $data[$key] ?? '';
                            $html .= '<td>' . htmlspecialchars($value) . '</td>';
                        }
                        
                        $html .= '</tr>';
                    }
                    
                    $html .= '</table>';
                }
            }
        }

        // Remarks and Recommendations
        $html .= '<table class="main-table no-break">
            <tr>
                <th colspan="4" class="section-header">Remarks and Recommendations</th>
            </tr>
            <tr>
                <td class="label">Other Remarks:</td>
                <td colspan="3" class="value">' . nl2br(htmlspecialchars($inspectionResult->other_remarks ?: 'No remarks')) . '</td>
            </tr>
            <tr>
                <td class="label">Recommendations:</td>
                <td colspan="3" class="value">
                    <input type="checkbox" ' . ($inspectionResult->comply_lacking_permits ? 'checked' : '') . ' disabled> Comply lacking permits
                    <input type="checkbox" ' . ($inspectionResult->provide_lacking_facilities ? 'checked' : '') . ' disabled> Provide lacking facilities
                    <input type="checkbox" ' . ($inspectionResult->others_recommendation ? 'checked' : '') . ' disabled> Others
                </td>
            </tr>
            </table>';

        // Footer with signatures - matching the image format
        $html .= '<div class="signature-section">
            <table class="signature-table">
                <tr>
                    <td>
                        <div style="display: flex; align-items: center; gap: 15px; margin-bottom: 5px;">
                            <strong>INSPECTOR SIGNATURE :</strong>
                            <span style="position: relative; display: inline-block; border-bottom: 1px solid #b79752; padding: 0 5px;">
                                ' . htmlspecialchars(($staff->first_name ?? '') . ' ' . ($staff->last_name ?? '')) . '
                                ';
                        
                        // Add inspector signature image if available
                        if ($inspectionResult->inspector_signature) {
                            $html .= '<img src="' . $inspectionResult->inspector_signature . '" style="position: absolute; top: -50px; left: 50%; transform: translateX(-50%); height: 50px; max-width: 200px;" alt="Inspector Signature" />';
                        }
                        
                        $html .= '</span>
                        </div>
                    </td>
                </tr>
                <tr>
                    <td style="padding-top: 20px;">
                        <div style="display: flex; align-items: center; gap: 15px; margin-bottom:5px;">
                            <strong>RECEIVER NAME & SIGNATURE:</strong>
                            <span style="position: relative; display: inline-block; border-bottom: 1px solid #b79752; padding: 0 5px;">
                                ' . htmlspecialchars($inspectionResult->receiver_name) . '
                                ';
                        
                        // Add receiver signature image if available
                        if ($inspectionResult->receiver_signature) {
                            $html .= '<img src="' . $inspectionResult->receiver_signature . '" style="position: absolute; top: -50px; left: 50%; transform: translateX(-50%); height: 50px; max-width: 200px;" alt="Receiver Signature" />';
                        }
                        
                        $html .= '</span>
                            <span style="position: relative; display: inline-block; border-bottom: 1px solid #b79752; padding: 0 5px;">
                                <strong>DATE :</strong> ' . ($inspectionResult->updated_at ? date('M d, Y', strtotime($inspectionResult->updated_at)) : '___________') . '
                            </span>
                            <span style="position: relative; display: inline-block; border-bottom: 1px solid #b79752; padding: 0 5px;">
                                <strong>TIME:</strong> ' . ($inspectionResult->updated_at ? date('h:i A', strtotime($inspectionResult->updated_at)) : '___________') . '
                            </span>
                        </div>
                    </td>
                </tr>
            </table>
        </div>';

        $html .= '<div class="footer">
            <strong>Republic of the Philippines</strong><br>
            Province of Misamis Oriental - Municipality of Opol<br>
            Report ID: #' . $inspectionResult->id . ' | Generated: ' . date('M j, Y') . '
        </div>';

        $html .= '</body>
</html>';

        return $html;
    }
    public function show(InspectionResult $inspectionResult)
    {
        $inspectionResult->load([
            'inspection',
            'establishment.businessType',
            'staff',
            'checklistResponses.checklistQuestion.category',
            'utilityData.utility',
            'conditionalFieldResponses.checklistQuestion',
            'penalties'
        ]);

        // Group conditional field responses by question for easier display
        $groupedConditionalFields = [];
        foreach ($inspectionResult->conditionalFieldResponses as $conditionalField) {
            $questionId = $conditionalField->checklist_question_id;
            if (!isset($groupedConditionalFields[$questionId])) {
                $groupedConditionalFields[$questionId] = [];
            }
            $groupedConditionalFields[$questionId][$conditionalField->field_name] = $conditionalField->field_value;
        }

        // Group penalties by type for easier display
        $groupedPenalties = [];
        foreach ($inspectionResult->penalties as $penalty) {
            $groupedPenalties[$penalty->penalty_type] = [
                'description' => $penalty->description,
                'amount' => $penalty->amount,
                'status' => $penalty->status,
                'document' => $penalty->document_path ? [
                    'path' => $penalty->document_path,
                    'name' => $penalty->document_name,
                    'url' => $penalty->document_url,
                ] : null,
            ];
        }

        // Get previous unpaid penalties for this establishment
        $previousUnpaidPenalties = Penalty::where('establishment_id', $inspectionResult->establishment_id)
            ->where('status', 'unpaid')
            ->where('inspection_result_id', '!=', $inspectionResult->id) // Exclude current inspection penalties
            ->with(['inspection', 'inspectionResult'])
            ->orderBy('created_at', 'desc')
            ->get();

        return Inertia::render('Admin/InspectionResultView', [
            'inspectionResult' => $inspectionResult,
            'groupedConditionalFields' => $groupedConditionalFields,
            'penalties' => $groupedPenalties,
            'previousUnpaidPenalties' => $previousUnpaidPenalties,
        ]);
    }

    /**
     * Show the form for editing the specified inspection result.
     */
    public function edit(InspectionResult $inspectionResult)
    {
        // Check if the user can edit this inspection
        if ($inspectionResult->staff_id !== auth()->user()->staff?->id && $inspectionResult->status !== 'draft') {
            abort(403, 'You cannot edit this inspection.');
        }

        $inspectionResult->load([
            'checklistResponses.checklistQuestion.category',
            'utilityData.utility'
        ]);

        // Get all necessary data for the form
        $inspection = Inspection::findOrFail($inspectionResult->inspection_id);
        $establishments = Establishment::where('status', 'active')
            ->whereDoesntHave('inspectionResults', function ($query) use ($inspectionResult) {
                $query->where('inspection_id', $inspectionResult->inspection_id)
                      ->where('id', '!=', $inspectionResult->id); // Exclude current inspection result
            })
            ->get();
        $checklistQuestions = ChecklistQuestion::with('category')
            ->orderBy('category_id')
            ->orderBy('id')
            ->get();
        $groupedQuestions = $checklistQuestions->groupBy('category.name');
        $utilities = Utility::where('is_active', true)->get();
        $categories = InspectionCategory::orderBy('name')->get();

        return Inertia::render('Staffs/InspectionForm', [
            'inspectionResult' => $inspectionResult,
            'inspection' => $inspection,
            'establishments' => $establishments,
            'checklistQuestions' => $checklistQuestions,
            'groupedQuestions' => $groupedQuestions,
            'utilities' => $utilities,
            'categories' => $categories,
            'isEditing' => true,
        ]);
    }

    /**
     * Update the specified inspection result.
     */
    public function update(Request $request, InspectionResult $inspectionResult)
    {
        // Check if the user can edit this inspection
        $isAdmin = auth()->user()->role === 'admin';
        if (!$isAdmin && $inspectionResult->staff_id !== auth()->user()->staff?->id && $inspectionResult->status !== 'draft') {
            abort(403, 'You cannot edit this inspection.');
        }

        // Different validation for admin vs staff
        if ($isAdmin) {
            $validated = $request->validate([
                'compliance_status' => 'nullable|string|in:compliant,not_compliant',
                'automated_recommendations' => 'nullable|array',
                'checklist_responses' => 'nullable|array',
                'checklist_responses.*.id' => 'required|exists:inspection_checklist_responses,id',
                'checklist_responses.*.response' => 'nullable|string',
                'checklist_responses.*.notes' => 'nullable|string',
                'checklist_responses.*.remarks' => 'nullable|string',
                'conditional_fields' => 'nullable|array',
                'other_remarks' => 'nullable|string',
                'recommendations' => 'nullable|string',
                'penalties' => 'nullable|array',
            ]);
            
            // Get penalties data separately
            $penaltiesData = $request->input('penalties', []);
        } else {
            $validated = $request->validate([
                'establishment_id' => 'required|exists:establishments,id',
                'checklist_responses' => 'required|array',
                'checklist_responses.*.question_id' => 'required|exists:checklist_questions,id',
                'checklist_responses.*.response' => 'required|string',
                'checklist_responses.*.notes' => 'nullable|string',
                'checklist_responses.*.remarks' => 'nullable|string',
                'utility_data' => 'nullable|array',
                'other_remarks' => 'nullable|string',
                'recommendations' => 'nullable|string',
                'recommendation_checks' => 'nullable|array',
                'recommendation_checks.comply_lacking_permits' => 'boolean',
                'recommendation_checks.provide_lacking_facilities' => 'boolean',
                'recommendation_checks.others' => 'boolean',
            ]);
        }

        try {
            DB::beginTransaction();

            if ($isAdmin) {
                // Admin update logic
                $inspectionResult->update([
                    'compliance_status' => $validated['compliance_status'] ?? $inspectionResult->compliance_status,
                    'automated_recommendations' => $validated['automated_recommendations'] ?? $inspectionResult->automated_recommendations,
                    'other_remarks' => $validated['other_remarks'] ?? $inspectionResult->other_remarks,
                    'recommendations' => $validated['recommendations'] ?? $inspectionResult->recommendations,
                ]);

                // Update checklist responses if provided
                if (isset($validated['checklist_responses'])) {
                    foreach ($validated['checklist_responses'] as $responseData) {
                        $response = InspectionChecklistResponse::find($responseData['id']);
                        if ($response && $response->inspection_result_id === $inspectionResult->id) {
                            $updateData = [
                                'notes' => array_key_exists('notes', $responseData) ? $responseData['notes'] : $response->notes,
                                'remarks' => $responseData['remarks'] ?? $response->remarks,
                            ];
                            
                            // Update response if provided
                            if (isset($responseData['response'])) {
                                $updateData['response'] = $responseData['response'];
                            }
                            
                            $response->update($updateData);
                        }
                    }
                }

                // Update conditional fields if provided
                if (isset($validated['conditional_fields'])) {
                    // First, get all existing conditional field responses for this inspection result
                    $existingConditionalFields = ConditionalFieldResponse::where('inspection_result_id', $inspectionResult->id)->get();
                    
                    // Create a set of existing field identifiers for comparison
                    $existingFields = [];
                    foreach ($existingConditionalFields as $field) {
                        $existingFields[] = $field->checklist_question_id . '_' . $field->field_name;
                    }
                    
                    // Track fields that should be kept
                    $fieldsToKeep = [];
                    
                    // Update or create new conditional fields
                    foreach ($validated['conditional_fields'] as $questionId => $fields) {
                        foreach ($fields as $fieldName => $fieldValue) {
                            ConditionalFieldResponse::updateOrCreate(
                                [
                                    'inspection_result_id' => $inspectionResult->id,
                                    'checklist_question_id' => $questionId,
                                    'field_name' => $fieldName,
                                ],
                                [
                                    'field_value' => $fieldValue,
                                ]
                            );
                            
                            // Mark this field as to be kept
                            $fieldsToKeep[] = $questionId . '_' . $fieldName;
                        }
                    }
                    
                    // Remove fields that are no longer needed (when response changed away from trigger)
                    $fieldsToRemove = array_diff($existingFields, $fieldsToKeep);
                    foreach ($fieldsToRemove as $fieldIdentifier) {
                        list($questionId, $fieldName) = explode('_', $fieldIdentifier, 2);
                        ConditionalFieldResponse::where('inspection_result_id', $inspectionResult->id)
                            ->where('checklist_question_id', $questionId)
                            ->where('field_name', $fieldName)
                            ->delete();
                    }
                }

                // Update penalties if provided
                if (!empty($penaltiesData)) {
                    foreach ($penaltiesData as $penaltyType => $penaltyData) {
                        if (is_array($penaltyData) && (isset($penaltyData['description']) || isset($penaltyData['amount']))) {
                            // Check if this penalty should be created (only if previous penalty is paid or this is first_penalty)
                            $canCreatePenalty = true;
                            
                            if ($penaltyType === 'second_penalty') {
                                // Check if first_penalty exists and is paid
                                $firstPenalty = Penalty::where('inspection_result_id', $inspectionResult->id)
                                    ->where('penalty_type', 'first_penalty')
                                    ->first();
                                
                                if ($firstPenalty && $firstPenalty->status !== 'paid') {
                                    $canCreatePenalty = false;
                                }
                            } elseif ($penaltyType === 'third_penalty') {
                                // Check if second_penalty exists and is paid
                                $secondPenalty = Penalty::where('inspection_result_id', $inspectionResult->id)
                                    ->where('penalty_type', 'second_penalty')
                                    ->first();
                                
                                if ($secondPenalty && $secondPenalty->status !== 'paid') {
                                    $canCreatePenalty = false;
                                }
                            }
                            
                            if ($canCreatePenalty) {
                                Penalty::updateOrCreate(
                                    [
                                        'inspection_result_id' => $inspectionResult->id,
                                        'penalty_type' => $penaltyType,
                                    ],
                                    [
                                        'establishment_id' => $inspectionResult->establishment_id,
                                        'inspection_id' => $inspectionResult->inspection_id,
                                        'description' => $penaltyData['description'] ?? null,
                                        'amount' => $penaltyData['amount'] ?? 0,
                                        'status' => 'unpaid', // Default status for new penalties
                                    ]
                                );
                            }
                        }
                    }
                }
            } else {
                // Staff update logic - UPDATE existing responses instead of deleting and recreating
                $inspectionResult->update([
                    'establishment_id' => $validated['establishment_id'],
                    'other_remarks' => $validated['other_remarks'] ?? null,
                    'recommendations' => $validated['recommendations'] ?? null,
                    'comply_lacking_permits' => $validated['recommendation_checks']['comply_lacking_permits'] ?? false,
                    'provide_lacking_facilities' => $validated['recommendation_checks']['provide_lacking_facilities'] ?? false,
                    'others_recommendation' => $validated['recommendation_checks']['others'] ?? false,
                ]);

                // Update existing checklist responses instead of deleting and recreating
                if (isset($validated['checklist_responses'])) {
                    foreach ($validated['checklist_responses'] as $responseData) {
                        $response = InspectionChecklistResponse::where('inspection_result_id', $inspectionResult->id)
                            ->where('checklist_question_id', $responseData['question_id'])
                            ->first();
                        
                        if ($response) {
                            // Update existing response - handle explicit null values
                            $updateData = [
                                'response' => $responseData['response'] ?? $response->response,
                            ];
                            
                            // Only include notes if explicitly provided in request
                            if (array_key_exists('notes', $responseData)) {
                                $updateData['notes'] = $responseData['notes'];
                            }
                            
                            // Only include remarks if explicitly provided in request
                            if (array_key_exists('remarks', $responseData)) {
                                $updateData['remarks'] = $responseData['remarks'];
                            }
                            
                            $response->update($updateData);
                        } else {
                            // Create new response if it doesn't exist
                            InspectionChecklistResponse::create([
                                'inspection_result_id' => $inspectionResult->id,
                                'checklist_question_id' => $responseData['question_id'],
                                'response' => $responseData['response'],
                                'notes' => $responseData['notes'] ?? null,
                                'remarks' => $responseData['remarks'] ?? null,
                            ]);
                        }
                    }
                }

                // Update conditional fields if provided
                if (isset($validated['conditional_fields'])) {
                    foreach ($validated['conditional_fields'] as $questionId => $fields) {
                        foreach ($fields as $fieldName => $fieldValue) {
                            ConditionalFieldResponse::updateOrCreate(
                                [
                                    'inspection_result_id' => $inspectionResult->id,
                                    'checklist_question_id' => $questionId,
                                    'field_name' => $fieldName,
                                ],
                                [
                                    'field_value' => $fieldValue,
                                ]
                            );
                        }
                    }
                }

                // Update utility data if provided
                if (!empty($validated['utility_data'])) {
                    // Delete existing utility data for this inspection result
                    $inspectionResult->utilityData()->delete();
                    
                    foreach ($validated['utility_data'] as $utilityId => $data) {
                        if (!empty($data)) {
                            InspectionUtilityData::create([
                                'inspection_result_id' => $inspectionResult->id,
                                'utility_id' => $utilityId,
                                'data' => $data,
                            ]);
                        }
                    }
                }
            }

            DB::commit();

            $redirectRoute = $isAdmin 
                ? route('admin.inspection-results.show', $inspectionResult)
                : route('staff.inspection.results.show', $inspectionResult);

            return redirect($redirectRoute)->with('success', 'Inspection updated successfully!');

        } catch (\Exception $e) {
            DB::rollBack();
            
            return back()
                ->withInput()
                ->with('error', 'Failed to update inspection: ' . $e->getMessage());
        }
    }

    /**
     * Get completed inspections for a specific inspection schedule.
     */
    public function getCompletedByInspection(Inspection $inspection)
    {
        $completedInspections = InspectionResult::with([
            'establishment',
            'staff',
            'inspection'
        ])
        ->where('inspection_id', $inspection->id)
        ->orderBy('created_at', 'desc')
        ->get()
        ->map(function ($result) {
            return [
                'id' => $result->id,
                'establishment' => $result->establishment,
                'staff' => $result->staff,
                'status' => $result->status,
                'status_color' => $result->status_color,
                'compliance_status' => $result->compliance_status,
                'created_at' => $result->created_at,
                'inspection' => $result->inspection,
            ];
        });

        return response()->json([
            'completedInspections' => $completedInspections
        ]);
    }

    /**
     * Get inspection results for the authenticated staff.
     */
    public function myInspections()
    {
        $inspectionResults = InspectionResult::with([
            'inspection',
            'establishment',
            'checklistResponses'
        ])
        ->where('staff_id', auth()->user()->staff?->id)
        ->orderBy('created_at', 'desc')
        ->paginate(10);

        return Inertia::render('Staffs/MyInspections', [
            'inspectionResults' => $inspectionResults,
        ]);
    }

    /**
     * Show establishment monitoring dashboard grouped by barangay.
     */
    public function monitoring(Request $request)
    {
        try {
            $quarter = $request->get('quarter');
            $year = $request->get('year', date('Y'));
            $fromDate = $request->get('from_date');
            $toDate = $request->get('to_date');

            // Get all establishments grouped by barangay
            $establishmentsByBarangay = Establishment::selectRaw('Barangay, COUNT(*) as total_establishments')
                ->where('status', 'active')
                ->groupBy('Barangay')
                ->orderBy('Barangay')
                ->get();

            // Get inspection results grouped by barangay and quarter
            $inspectionQuery = InspectionResult::with([
                'establishment.businessType',
                'inspection'
            ])
            ->whereHas('establishment', function ($query) {
                $query->where('status', 'active');
            });

            // Apply date filters
            if ($fromDate && $toDate) {
                // Use date range if both from and to dates are provided
                $inspectionQuery->whereHas('inspection', function ($query) use ($fromDate, $toDate) {
                    $query->whereBetween('inspection_timestamp', [$fromDate, $toDate]);
                });
            } elseif ($year) {
                // Use year filter if no date range is provided
                $inspectionQuery->whereHas('inspection', function ($query) use ($year) {
                    $query->whereYear('inspection_timestamp', $year);
                });
            }

            if ($quarter) {
                $inspectionQuery->whereHas('inspection', function ($query) use ($quarter) {
                    $query->where('quarter', $quarter);
                });
            }

            $inspectionResults = $inspectionQuery->get();
            
            $inspectionsByBarangay = $inspectionResults
                ->groupBy('establishment.Barangay')
                ->map(function ($inspections, $barangay) use ($quarter, $year) {
                    // Get all establishments in this barangay with business type relationship
                    $allEstablishments = Establishment::with('businessType')
                        ->where('Barangay', $barangay)
                        ->where('status', 'active')
                        ->get();

                    // Get inspected establishment IDs for this quarter/year
                    $inspectedEstablishmentIds = $inspections->pluck('establishment_id')->unique();
                    
                    // Separate inspected and pending establishments
                    $inspectedEstablishments = $allEstablishments->filter(function ($establishment) use ($inspectedEstablishmentIds) {
                        return $inspectedEstablishmentIds->contains($establishment->id);
                    });

                    $pendingEstablishments = $allEstablishments->filter(function ($establishment) use ($inspectedEstablishmentIds) {
                        return !$inspectedEstablishmentIds->contains($establishment->id);
                    });

                    return [
                        'barangay' => $barangay,
                        'total_establishments' => $allEstablishments->count(),
                        'inspected_establishments' => $inspectedEstablishments->count(),
                        'pending_establishments' => $pendingEstablishments->count(),
                        'inspection_percentage' => $allEstablishments->count() > 0 
                            ? round(($inspectedEstablishments->count() / $allEstablishments->count()) * 100, 1) 
                            : 0,
                        'inspected_details' => $inspectedEstablishments->map(function ($establishment) use ($inspections) {
                            $inspection = $inspections->firstWhere('establishment_id', $establishment->id);
                            return [
                                'id' => $establishment->id,
                                'name' => $establishment->name,
                                'address' => $establishment->address,
                                'type_of_business' => $establishment->type_of_business,
                                'business_type' => $establishment->businessType,
                                'inspection_id' => $inspection->id,
                                'quarter' => $inspection->inspection->quarter,
                                'inspection_date' => $inspection->inspection->inspection_timestamp,
                                'status' => $inspection->status,
                                'compliance_status' => $inspection->compliance_status,
                                'inspector' => $inspection->staff ? 
                                    $inspection->staff->first_name . ' ' . $inspection->staff->last_name : 
                                    'N/A'
                            ];
                        })->values(),
                        'pending_details' => $pendingEstablishments->map(function ($establishment) {
                            return [
                                'id' => $establishment->id,
                                'name' => $establishment->name,
                                'address' => $establishment->address,
                                'type_of_business' => $establishment->type_of_business,
                                'business_type' => $establishment->businessType,
                                'status' => 'pending'
                            ];
                        })->values(),
                        'inspections' => $inspections->map(function ($inspection) {
                            return [
                                'id' => $inspection->id,
                                'establishment_name' => $inspection->establishment->name,
                                'quarter' => $inspection->inspection->quarter,
                                'inspection_date' => $inspection->inspection->inspection_timestamp,
                                'status' => $inspection->status,
                                'inspector' => $inspection->staff ? 
                                    $inspection->staff->first_name . ' ' . $inspection->staff->last_name : 
                                    'N/A'
                            ];
                        })->values()
                    ];
                })
                ->sortBy('barangay')
                ->values();

            // Ensure all barangays are included even if no inspections
            $allBarangays = $establishmentsByBarangay->map(function ($item) use ($inspectionsByBarangay) {
                $barangay = $item->Barangay;
                $existingData = $inspectionsByBarangay->firstWhere('barangay', $barangay);
                
                if ($existingData) {
                    return $existingData;
                }
                
                // Get all establishments for this barangay (all are pending since no inspections)
                $allEstablishments = Establishment::where('Barangay', $barangay)
                    ->where('status', 'active')
                    ->get();
                
                return [
                    'barangay' => $barangay,
                    'total_establishments' => $item->total_establishments,
                    'inspected_establishments' => 0,
                    'pending_establishments' => $item->total_establishments,
                    'inspection_percentage' => 0,
                    'inspected_details' => collect([]),
                    'pending_details' => $allEstablishments->map(function ($establishment) {
                        return [
                            'id' => $establishment->id,
                            'name' => $establishment->name,
                            'address' => $establishment->address,
                            'type_of_business' => $establishment->type_of_business,
                            'status' => 'pending'
                        ];
                    })->values(),
                    'inspections' => collect([])
                ];
            })->sortBy('barangay')->values();

            // Get available quarters for filtering - include all standard quarters
            $existingQuarters = Inspection::select('quarter')
                ->whereYear('inspection_timestamp', $year)
                ->distinct()
                ->pluck('quarter')
                ->sort()
                ->values();
            
            // Always include standard quarters Q1-Q4
            $standardQuarters = ['Q1', 'Q2', 'Q3', 'Q4'];
            $availableQuarters = collect($standardQuarters)
                ->merge($existingQuarters)
                ->unique()
                ->sort()
                ->values();

            // Get summary statistics
            $totalEstablishments = $allBarangays->sum('total_establishments');
            $totalInspected = $allBarangays->sum('inspected_establishments');
            $totalPending = $allBarangays->sum('pending_establishments');
            $overallPercentage = $totalEstablishments > 0 
                ? round(($totalInspected / $totalEstablishments) * 100, 1) 
                : 0;

            return Inertia::render('Admin/EstablishmentMonitoring', [
                'barangays' => $allBarangays,
                'summary' => [
                    'total_establishments' => $totalEstablishments,
                    'total_inspected' => $totalInspected,
                    'total_pending' => $totalPending,
                    'overall_percentage' => $overallPercentage
                ],
                'filters' => [
                    'quarter' => $quarter,
                    'year' => $year,
                    'from_date' => $fromDate,
                    'to_date' => $toDate,
                    'available_quarters' => $availableQuarters
                ]
            ]);

        } catch (\Exception $e) {
            // Log the error and return a response with error message
            \Log::error('Error in monitoring method: ' . $e->getMessage());
            
            return Inertia::render('Admin/EstablishmentMonitoring', [
                'barangays' => collect([]),
                'summary' => [
                    'total_establishments' => 0,
                    'total_inspected' => 0,
                    'total_pending' => 0,
                    'overall_percentage' => 0
                ],
                'filters' => [
                    'quarter' => $request->get('quarter'),
                    'year' => $request->get('year', date('Y')),
                    'from_date' => $request->get('from_date'),
                    'to_date' => $request->get('to_date'),
                    'available_quarters' => collect([])
                ],
                'error' => 'An error occurred while loading the monitoring data. Please try again.'
            ]);
        }
    }

    /**
     * Get inspection history for a specific establishment.
     */
    public function getEstablishmentInspectionHistory(Establishment $establishment)
    {
        $inspectionResults = InspectionResult::with([
            'inspection',
            'staff.user',
            'checklistResponses.checklistQuestion',
            'conditionalFieldResponses.checklistQuestion'
        ])
        ->where('establishment_id', $establishment->id)
        ->orderBy('created_at', 'desc')
        ->get();

        return response()->json([
            'establishment' => $establishment,
            'inspection_results' => $inspectionResults->map(function ($result) {
                return [
                    'id' => $result->id,
                    'inspection' => [
                        'id' => $result->inspection->id,
                        'title' => $result->inspection->quarter . ' Inspection', // Use quarter as title since there's no title field
                        'inspection_timestamp' => $result->inspection->inspection_timestamp 
                            ? \Carbon\Carbon::parse($result->inspection->inspection_timestamp)->format('Y-m-d H:i:s')
                            : null,
                        'quarter' => $result->inspection->quarter,
                        'notes' => $result->inspection->notes
                    ],
                    'staff' => $result->staff ? [
                        'id' => $result->staff->id,
                        'name' => $result->staff->user->name,
                        'email' => $result->staff->user->email
                    ] : null,
                    'compliance_status' => $result->compliance_status,
                    'overall_score' => $result->overall_score,
                    'status' => $result->status,
                    'created_at' => $result->created_at->format('Y-m-d H:i:s'),
                    'updated_at' => $result->updated_at->format('Y-m-d H:i:s'),
                    'total_questions' => $result->checklistResponses->count(),
                    'responses_summary' => $this->summarizeResponses($result->checklistResponses),
                    'conditional_field_responses' => $this->groupConditionalFieldResponses($result->conditionalFieldResponses)
                ];
            })
        ]);
    }

    /**
     * Summarize checklist responses.
     */
    private function summarizeResponses($responses)
    {
        $summary = [
            'compliant' => 0,
            'non_compliant' => 0,
            'na' => 0,
            'total' => $responses->count()
        ];

        foreach ($responses as $response) {
            $responseStr = strtolower(trim($response->response));
            
            // Check for N/A responses first
            if (empty($responseStr) || $responseStr === 'n/a' || str_contains($responseStr, 'not applicable')) {
                $summary['na']++;
            }
            // Check for explicitly negative responses
            elseif (in_array($responseStr, ['no', 'non_compliant', 'fail', 'negative', 'not', 'disapproved', 'unsatisfactory', 'poor', 'incomplete', 'pending', 'false', '0', 'violated', 'violation', 'issue', 'problem', 'deficiency', 'non-present', 'absent', 'unavailable', 'not installed', 'non-functional', 'broken', 'malfunctioning'])) {
                $summary['non_compliant']++;
            }
            // Everything else is considered compliant
            else {
                $summary['compliant']++;
            }
        }

        return $summary;
    }

    /**
     * Group conditional field responses by question.
     */
    private function groupConditionalFieldResponses($conditionalFieldResponses)
    {
        $grouped = [];
        
        foreach ($conditionalFieldResponses as $response) {
            $questionId = $response->checklist_question_id;
            
            if (!isset($grouped[$questionId])) {
                // Get the checklist response to check for expiration notes
                $checklistResponse = $response->inspectionResult->checklistResponses
                    ->where('checklist_question_id', $questionId)
                    ->first();
                
                // Check if expired based on notes
                $isExpired = false;
                $expiredNotes = '';
                
                if ($checklistResponse && !empty($checklistResponse->notes)) {
                    // Check if notes contain expiration keywords
                    $notes = strtolower($checklistResponse->notes);
                    if (str_contains($notes, 'expire') || str_contains($notes, 'expired') || 
                        str_contains($notes, 'expir') || str_contains($notes, 'expiry')) {
                        $isExpired = true;
                        $expiredNotes = $checklistResponse->notes;
                    }
                }
                
                $grouped[$questionId] = [
                    'question_text' => $response->checklistQuestion->question_text ?? '',
                    'question_name' => $response->checklistQuestion->question ?? '',
                    'response' => '',
                    'is_expired' => $isExpired,
                    'expired_notes' => $expiredNotes,
                    'fields' => []
                ];
            }
            
            $grouped[$questionId]['fields'][$response->field_name] = $response->field_value;
        }
        
        return $grouped;
    }

    /**
     * Check if conditional field is expired
     */
    private function isConditionalFieldExpired($fieldValue, $inspectionDate)
    {
        if (empty($fieldValue) || $fieldValue === 'N/A') {
            return null; // Not applicable
        }

        try {
            $expiryDate = \Carbon\Carbon::parse($fieldValue);
            $inspectionDate = \Carbon\Carbon::parse($inspectionDate);
            
            return $expiryDate->lt($inspectionDate);
        } catch (\Exception $e) {
            return null; // Not a date field
        }
    }

    public function uploadPhotos(Request $request, InspectionResult $inspectionResult)
    {
        $request->validate([
            'photos' => 'required|array|max:10',
            'photos.*' => 'image|mimes:jpeg,png,jpg,gif|max:10240', // 10MB max per file
        ]);

        try {
            $uploadedPhotos = [];

            foreach ($request->file('photos') as $photo) {
                if ($photo->isValid()) {
                    // Generate unique filename
                    $filename = time() . '_' . uniqid() . '.' . $photo->getClientOriginalExtension();
                    
                    // Store photo in storage
                    $relativePath = 'inspection-photos/' . $inspectionResult->id . '/' . $filename;
                    $path = $photo->storeAs('inspection-photos/' . $inspectionResult->id, $filename, 'public');
                    
                    // Add to uploaded photos array
                    $uploadedPhotos[] = [
                        'name' => $photo->getClientOriginalName(),
                        'path' => $relativePath,
                        'url' => url('storage/' . $relativePath),
                        'size' => $photo->getSize(),
                        'mime_type' => $photo->getMimeType(),
                        'uploaded_at' => now()->toISOString(),
                    ];
                }
            }

            // Get existing photos
            $existingPhotos = $inspectionResult->photos ?? [];
            
            // Merge with new photos
            $allPhotos = array_merge($existingPhotos, $uploadedPhotos);
            
            // Update inspection result with all photos
            $inspectionResult->update([
                'photos' => $allPhotos
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Photos uploaded successfully',
                'photos' => $uploadedPhotos
            ]);

        } catch (\Exception $e) {
            \Log::error('Error uploading photos: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Error uploading photos: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Check for duplicate inspection for the same establishment, quarter, and year.
     */
    public function checkDuplicate(Request $request)
    {
        $establishmentId = $request->get('establishment_id');
        $quarter = $request->get('quarter');
        $year = $request->get('year');
        
        \Log::info('=== Staff Duplicate Check ===');
        \Log::info('Parameters:', [
            'establishment_id' => $establishmentId,
            'quarter' => $quarter,
            'year' => $year
        ]);
        
        try {
            // Query for existing inspections for the same establishment, quarter, and year
            $existingInspection = InspectionResult::with(['inspection', 'staff', 'establishment'])
                ->whereHas('inspection', function ($query) use ($quarter, $year) {
                    $query->where('quarter', 'Q' . $quarter)
                          ->whereRaw('YEAR(inspection_timestamp) = ?', [$year]);
                })
                ->where('establishment_id', $establishmentId)
                ->where('status', 'submitted')
                ->first();
            
            \Log::info('Query result:', ['found' => $existingInspection ? true : false]);
            
            if ($existingInspection) {
                \Log::info('Duplicate found:', [
                    'inspection_id' => $existingInspection->inspection_id,
                    'inspection_timestamp' => $existingInspection->inspection->inspection_timestamp,
                    'staff_name' => $existingInspection->staff->first_name . ' ' . $existingInspection->staff->last_name,
                    'establishment_name' => $existingInspection->establishment->name
                ]);
                
                return response()->json([
                    'hasDuplicate' => true,
                    'duplicateInspection' => [
                        'inspection_timestamp' => $existingInspection->inspection->inspection_timestamp->toISOString(),
                        'inspector_name' => $existingInspection->staff->first_name . ' ' . $existingInspection->staff->last_name,
                        'establishment_name' => $existingInspection->establishment->name,
                        'quarter' => $existingInspection->inspection->quarter,
                        'year' => $existingInspection->inspection->inspection_timestamp->year
                    ]
                ]);
            }
            
            \Log::info('No duplicate found');
            return response()->json([
                'hasDuplicate' => false
            ]);
            
        } catch (\Exception $e) {
            \Log::error('Duplicate check error: ' . $e->getMessage());
            return response()->json([
                'hasDuplicate' => false,
                'error' => 'Failed to check for duplicates'
            ], 500);
        }
    }
}
