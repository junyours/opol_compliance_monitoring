<?php

namespace App\Http\Controllers;

use App\Models\ClearanceCertificate;
use App\Models\Establishment;
use App\Models\RenewalCase;
use App\Models\RenewalRequirement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class RenewalMonitoringController extends Controller
{
    private const REQUIREMENT_STATUSES = [
        'not_started',
        'in_progress',
        'submitted',
        'approved',
        'rejected',
        'not_applicable',
    ];

    public function index(Request $request)
    {
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2100'],
        ]);
        $year = (int) ($validated['year'] ?? now()->year);

        $activeEstablishments = Establishment::query()
            ->where('status', 'active')
            ->with([
                'businessType:id,name',
                'clearanceCertificates' => function ($query) use ($year) {
                    $query->whereYear('issued_at', $year)
                        ->orderByDesc('issued_at')
                        ->select('id', 'establishment_id', 'clearance_number', 'issued_at');
                },
                'renewalCases' => function ($query) use ($year) {
                    $query->where('renewal_year', $year)
                        ->with('requirements:id,renewal_case_id,type,name,status,due_at,document_name')
                        ->select('id', 'establishment_id', 'renewal_year');
                },
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'address', 'type_of_business_id']);

        $previousCases = RenewalCase::query()
            ->whereIn('establishment_id', $activeEstablishments->pluck('id'))
            ->where('renewal_year', '<', $year)
            ->with('requirements:id,renewal_case_id,type,name,status')
            ->orderByDesc('renewal_year')
            ->get(['id', 'establishment_id', 'renewal_year'])
            ->groupBy('establishment_id')
            ->map(fn ($cases) => $cases->first());

        $establishments = $activeEstablishments
            ->map(function ($establishment) use ($previousCases) {
                $certificate = $establishment->clearanceCertificates->first();
                $renewalCase = $establishment->renewalCases->first();
                $currentRequirements = $renewalCase?->requirements ?? collect();
                $previousRequirements = $previousCases->get($establishment->id)?->requirements ?? collect();
                $requirements = $currentRequirements->map(fn ($requirement) => [
                    'type' => $requirement->type,
                    'name' => $requirement->name,
                    'status' => $requirement->status,
                ]);
                $currentRequirementKeys = $currentRequirements->map(
                    fn ($requirement) => $this->requirementIdentity($requirement->type, $requirement->name)
                )->all();
                $inheritedRequirements = $previousRequirements
                    ->filter(fn ($requirement) => ! in_array(
                        $this->requirementIdentity($requirement->type, $requirement->name),
                        $currentRequirementKeys,
                        true
                    ))
                    ->map(fn ($requirement) => [
                        'type' => $requirement->type,
                        'name' => $requirement->name,
                        'status' => $requirement->status,
                    ]);
                $requirements = $requirements->concat($inheritedRequirements)->values();
                $complete = $requirements->isNotEmpty()
                    && $requirements->every(fn ($requirement) => in_array(
                        $requirement['status'],
                        ['approved', 'not_applicable'],
                        true
                    ));
                $ongoing = $requirements->contains(fn ($requirement) => in_array(
                    $requirement['status'],
                    ['in_progress', 'submitted'],
                    true
                ));

                return [
                    'id' => $establishment->id,
                    'name' => $establishment->name,
                    'address' => $establishment->address,
                    'business_type' => $establishment->businessType?->name ?? 'Uncategorized',
                    'renewed' => $certificate !== null,
                    'clearance_number' => $certificate?->clearance_number,
                    'certificate_issued_at' => $certificate?->issued_at,
                    'renewal_case_id' => $renewalCase?->id,
                    'renewal_status_key' => $certificate
                        ? 'certificate_issued'
                        : ($renewalCase ? ($complete ? 'ready_to_issue' : 'in_progress') : 'not_started'),
                    'renewal_status' => $certificate
                        ? 'Certificate issued'
                        : ($renewalCase ? ($complete ? 'Ready to issue' : 'In progress') : 'Not started'),
                    'requirements_ongoing' => $ongoing,
                    'requirements' => $requirements,
                ];
            });

        $businessTypes = $establishments
            ->groupBy('business_type')
            ->map(function ($typeEstablishments, $businessType) {
                $renewed = $typeEstablishments->where('renewed', true)->count();

                return [
                    'name' => $businessType,
                    'total' => $typeEstablishments->count(),
                    'renewed' => $renewed,
                    'not_renewed' => $typeEstablishments->count() - $renewed,
                    'establishments' => $typeEstablishments->values(),
                ];
            })
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return Inertia::render('Admin/RenewalMonitoring', [
            'businessTypes' => $businessTypes,
            'summary' => [
                'total_establishments' => $establishments->count(),
                'renewed' => $establishments->where('renewed', true)->count(),
                'not_renewed' => $establishments->count()
                    - $establishments->where('renewed', true)->count(),
                'in_progress' => $establishments->where('renewal_status', 'In progress')->count(),
                'ready_to_issue' => $establishments->where('renewal_status', 'Ready to issue')->count(),
                'requirements_ongoing' => $establishments->where('requirements_ongoing', true)->count(),
            ],
            'filters' => ['year' => $year],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'establishment_id' => ['required', 'exists:establishments,id'],
            'year' => ['required', 'integer', 'between:2000,2100'],
        ]);

        $renewalCase = DB::transaction(function () use ($validated, $request) {
            $renewalCase = RenewalCase::firstOrCreate(
                [
                    'establishment_id' => $validated['establishment_id'],
                    'renewal_year' => $validated['year'],
                ],
                ['created_by' => $request->user()->id]
            );

            $previousCase = RenewalCase::query()
                ->where('establishment_id', $validated['establishment_id'])
                ->where('renewal_year', '<', $validated['year'])
                ->with('requirements')
                ->orderByDesc('renewal_year')
                ->first();

            $existingRequirementKeys = $renewalCase->requirements()
                ->get(['type', 'name'])
                ->map(fn ($requirement) => $this->requirementIdentity($requirement->type, $requirement->name))
                ->all();

            foreach ($previousCase?->requirements ?? [] as $previousRequirement) {
                $identity = $this->requirementIdentity($previousRequirement->type, $previousRequirement->name);
                if (in_array($identity, $existingRequirementKeys, true)) {
                    continue;
                }

                $renewalCase->requirements()->create([
                    'type' => $previousRequirement->type,
                    'name' => $previousRequirement->name,
                    'status' => $previousRequirement->status,
                    'updated_by' => $request->user()->id,
                ]);
                $existingRequirementKeys[] = $identity;
            }

            return $renewalCase;
        });

        return redirect()->route('admin.renewal-cases.show', $renewalCase);
    }

    public function show(RenewalCase $renewalCase)
    {
        $renewalCase->load([
            'establishment.businessType',
            'requirements.updater:id,name',
        ]);

        $certificate = ClearanceCertificate::query()
            ->where('establishment_id', $renewalCase->establishment_id)
            ->whereYear('issued_at', $renewalCase->renewal_year)
            ->orderByDesc('issued_at')
            ->first(['id', 'clearance_number', 'certificate_fee', 'issued_at']);

        return Inertia::render('Admin/RenewalCase', [
            'currentYear' => now()->year,
            'renewalCase' => [
                'id' => $renewalCase->id,
                'year' => $renewalCase->renewal_year,
                'establishment' => $renewalCase->establishment->only([
                    'id',
                    'name',
                    'address',
                    'proponent',
                ]) + [
                    'business_type' => $renewalCase->establishment->businessType?->name,
                ],
                'certificate' => $certificate,
                'requirements' => $renewalCase->requirements->map(fn ($requirement) => [
                    'id' => $requirement->id,
                    'type' => $requirement->type,
                    'name' => $requirement->name,
                    'status' => $requirement->status,
                    'due_at' => $requirement->due_at?->toDateString(),
                    'submitted_at' => $requirement->submitted_at?->toDateString(),
                    'reviewed_at' => $requirement->reviewed_at?->toDateString(),
                    'notes' => $requirement->notes,
                    'document_name' => $requirement->document_name,
                    'updated_by' => $requirement->updater?->name,
                    'updated_at' => $requirement->updated_at?->toDateTimeString(),
                    'is_overdue' => $requirement->due_at
                        && $requirement->due_at->lt(today())
                        && ! in_array($requirement->status, ['approved', 'not_applicable'], true),
                ])->values(),
            ],
            'requirementStatuses' => self::REQUIREMENT_STATUSES,
        ]);
    }

    public function storeRequirement(Request $request, RenewalCase $renewalCase)
    {
        $validated = $request->validate([
            'requirements' => ['required', 'array', 'min:1'],
            'requirements.*.type' => ['required', 'in:ECC,CNC,other'],
            'requirements.*.name' => ['nullable', 'string', 'max:255'],
            'requirements.*.status' => ['required', 'in:' . implode(',', self::REQUIREMENT_STATUSES)],
        ]);

        $selectedTypes = [];
        foreach ($validated['requirements'] as $index => $requirementData) {
            if ($requirementData['type'] === 'other' && trim($requirementData['name'] ?? '') === '') {
                return back()->withErrors([
                    "requirements.{$index}.name" => 'Enter a name for the other requirement.',
                ]);
            }

            if ($requirementData['type'] !== 'other') {
                if (in_array($requirementData['type'], $selectedTypes, true)
                    || $renewalCase->requirements()->where('type', $requirementData['type'])->exists()) {
                    return back()->withErrors([
                        'requirements' => "A {$requirementData['type']} requirement is already on this renewal.",
                    ]);
                }

                $selectedTypes[] = $requirementData['type'];
            }
        }

        $createdCount = DB::transaction(function () use ($validated, $renewalCase, $request) {
            foreach ($validated['requirements'] as $requirementData) {
                $renewalCase->requirements()->create([
                    'type' => $requirementData['type'],
                    'name' => $requirementData['type'] === 'other'
                        ? trim($requirementData['name'])
                        : null,
                    'status' => $requirementData['status'],
                    'submitted_at' => $requirementData['status'] === 'submitted' ? now() : null,
                    'reviewed_at' => in_array($requirementData['status'], ['approved', 'rejected'], true)
                        ? now()
                        : null,
                    'updated_by' => $request->user()->id,
                ]);
            }

            return count($validated['requirements']);
        });

        return back()->with('success', "{$createdCount} renewal requirement(s) added.");
    }

    public function updateRequirement(Request $request, RenewalRequirement $renewalRequirement)
    {
        $validated = $request->validate([
            'status' => ['required', 'in:' . implode(',', self::REQUIREMENT_STATUSES)],
            'due_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'document' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240'],
        ]);

        $oldDocumentPath = $renewalRequirement->document_path;
        $newDocument = $request->file('document');

        $renewalRequirement->fill([
            'status' => $validated['status'],
            'due_at' => $validated['due_at'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'submitted_at' => $validated['status'] === 'submitted'
                ? ($renewalRequirement->submitted_at ?? now())
                : null,
            'reviewed_at' => in_array($validated['status'], ['approved', 'rejected'], true)
                ? ($renewalRequirement->reviewed_at ?? now())
                : null,
            'updated_by' => $request->user()->id,
        ]);

        if ($newDocument) {
            $renewalRequirement->document_path = $newDocument->store(
                "renewal-requirements/{$renewalRequirement->renewal_case_id}",
                'local'
            );
            $renewalRequirement->document_name = $newDocument->getClientOriginalName();
        }

        $renewalRequirement->save();

        if ($newDocument && $oldDocumentPath) {
            Storage::disk('local')->delete($oldDocumentPath);
        }

        return back()->with('success', "{$renewalRequirement->display_name} requirement updated.");
    }

    public function downloadDocument(RenewalRequirement $renewalRequirement)
    {
        abort_unless(
            $renewalRequirement->document_path
                && Storage::disk('local')->exists($renewalRequirement->document_path),
            404
        );

        return Storage::disk('local')->download(
            $renewalRequirement->document_path,
            $renewalRequirement->document_name ?: 'renewal-requirement'
        );
    }

    private function requirementIdentity(string $type, ?string $name): string
    {
        return $type === 'other'
            ? 'other:' . strtolower(trim($name ?? ''))
            : $type;
    }
}
