<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;

class ClearanceCertificatePdfRenderer
{
    public function __construct(
        private ClearanceTemplateManager $templates,
        private LibreOfficePdfConverter $pdfConverter
    ) {
    }

    public function render(array $fields): string
    {
        $templatePath = $this->templates->activePath();
        if (! is_file($templatePath)) {
            throw new RuntimeException('The environmental clearance DOCX template is missing.');
        }

        $temporaryDirectory = tempnam(sys_get_temp_dir(), 'clearance-');
        if ($temporaryDirectory === false) {
            throw new RuntimeException('Unable to prepare temporary files for PDF generation.');
        }

        if (! unlink($temporaryDirectory) || ! mkdir($temporaryDirectory, 0700)) {
            if (is_file($temporaryDirectory)) {
                unlink($temporaryDirectory);
            }

            throw new RuntimeException('Unable to prepare temporary files for PDF generation.');
        }

        try {
            $template = new TemplateProcessor($templatePath);
            $outputEscapingEnabled = Settings::isOutputEscapingEnabled();
            try {
                Settings::setOutputEscapingEnabled(true);
                foreach ($fields as $field => $value) {
                    if (in_array($field, ['establishment_name', 'business_type_name'], true)) {
                        $template->setComplexValue($field, new Text($value, [
                            'name' => 'Times New Roman',
                            'size' => 12,
                        ]));
                    } else {
                        $template->setValue($field, $value);
                    }
                }
                $temporaryDocx = $temporaryDirectory.DIRECTORY_SEPARATOR.'clearance.docx';
                $template->saveAs($temporaryDocx);
                unset($template);
            } finally {
                Settings::setOutputEscapingEnabled($outputEscapingEnabled);
            }

            return $this->pdfConverter->convert($temporaryDocx);
        } finally {
            File::deleteDirectory($temporaryDirectory);
        }
    }
}
