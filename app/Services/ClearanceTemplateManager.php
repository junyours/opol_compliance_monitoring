<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

class ClearanceTemplateManager
{
    public const ACTIVE_TEMPLATE_PATH = 'clearance-certificates/templates/environmental-clearance-template.docx';

    public const REQUIRED_VARIABLES = [
        'clearance_number',
        'establishment_name',
        'business_type_name',
        'proponent',
        'address',
        'expires_at',
        'issue_day',
        'issue_month',
        'issue_year',
        'issued_at',
    ];

    public function activePath(): string
    {
        if (Storage::disk('local')->exists(self::ACTIVE_TEMPLATE_PATH)) {
            return Storage::disk('local')->path(self::ACTIVE_TEMPLATE_PATH);
        }

        return resource_path('templates/environmental-clearance-template.docx');
    }

    public function hasCustomTemplate(): bool
    {
        return Storage::disk('local')->exists(self::ACTIVE_TEMPLATE_PATH);
    }
}
