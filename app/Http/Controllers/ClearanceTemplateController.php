<?php

namespace App\Http\Controllers;

use App\Services\ClearanceCertificateDocxGenerator;
use App\Services\ClearanceTemplateManager;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;
use Throwable;

class ClearanceTemplateController extends Controller
{
    public function sample(ClearanceCertificateDocxGenerator $docxGenerator)
    {
        $issuedAt = now();
        $expiresAt = Carbon::create($issuedAt->year, 12, 31, 0, 0, 0, config('app.timezone'));
        $docx = $docxGenerator->generate([
            'clearance_number' => $issuedAt->format('Y').'-0001',
            'establishment_name' => 'SAMPLE ESTABLISHMENT',
            'business_type_name' => 'SAMPLE LINE OF BUSINESS',
            'proponent' => 'Sample Proponent',
            'address' => 'Sample address, Opol, Misamis Oriental',
            'issued_at' => $issuedAt->format('F j, Y'),
            'issue_day' => $issuedAt->format('jS'),
            'issue_month' => $issuedAt->format('F'),
            'issue_year' => $issuedAt->format('Y'),
            'expires_at' => $expiresAt->format('F j, Y'),
        ]);

        return response($docx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="clearance-template-sample.docx"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }

    public function upload(Request $request, ClearanceTemplateManager $templates): JsonResponse
    {
        $validated = $request->validate([
            'template' => 'required|file|mimes:docx|max:10240',
        ]);

        try {
            $processor = new TemplateProcessor($validated['template']->getRealPath());
            $availableVariables = $processor->getVariables();
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'template' => 'The uploaded file is not a readable DOCX template.',
            ]);
        }

        $missingVariables = array_diff(ClearanceTemplateManager::REQUIRED_VARIABLES, $availableVariables);
        if ($missingVariables !== []) {
            throw ValidationException::withMessages([
                'template' => 'The DOCX is missing these required placeholders: '
                    .implode(', ', $missingVariables).'.',
            ]);
        }

        $storedPath = Storage::disk('local')->putFileAs(
            dirname(ClearanceTemplateManager::ACTIVE_TEMPLATE_PATH),
            $validated['template'],
            basename(ClearanceTemplateManager::ACTIVE_TEMPLATE_PATH)
        );

        if ($storedPath === false) {
            throw new RuntimeException('Unable to save the uploaded clearance template.');
        }

        return response()->json([
            'message' => 'The clearance template was updated. Future renewals will use it.',
            'using_custom_template' => $templates->hasCustomTemplate(),
        ]);
    }

    public function reset(ClearanceTemplateManager $templates): JsonResponse
    {
        if (
            $templates->hasCustomTemplate()
            && ! Storage::disk('local')->delete(ClearanceTemplateManager::ACTIVE_TEMPLATE_PATH)
        ) {
            throw new RuntimeException('Unable to restore the bundled clearance template.');
        }

        return response()->json([
            'message' => 'The bundled clearance template is active again.',
            'using_custom_template' => false,
        ]);
    }
}
