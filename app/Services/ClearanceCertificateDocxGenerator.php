<?php

namespace App\Services;

use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;

class ClearanceCertificateDocxGenerator
{
    public function __construct(private ClearanceTemplateManager $templates)
    {
    }

    public function generate(array $fields): string
    {
        $templatePath = $this->templates->activePath();
        if (! is_file($templatePath)) {
            throw new RuntimeException('The environmental clearance DOCX template is missing.');
        }

        $temporaryDocx = tempnam(sys_get_temp_dir(), 'clearance-');
        if ($temporaryDocx === false) {
            throw new RuntimeException('Unable to prepare a temporary DOCX file.');
        }

        try {
            $template = new TemplateProcessor($templatePath);
            $outputEscapingEnabled = Settings::isOutputEscapingEnabled();

            try {
                Settings::setOutputEscapingEnabled(true);
                foreach ($fields as $field => $value) {
                    if (in_array($field, ['establishment_name', 'business_type_name'], true)) {
                        $template->setComplexValue($field, new Text(
                            mb_strtoupper((string) $value, 'UTF-8'),
                            [
                                'name' => 'Times New Roman',
                                'size' => 12,
                            ]
                        ));
                    } else {
                        $template->setValue($field, (string) $value);
                    }
                }

                $template->saveAs($temporaryDocx);
            } finally {
                Settings::setOutputEscapingEnabled($outputEscapingEnabled);
            }

            $docx = file_get_contents($temporaryDocx);
            if ($docx === false) {
                throw new RuntimeException('Unable to read the generated clearance DOCX.');
            }

            return $docx;
        } finally {
            if (is_file($temporaryDocx)) {
                unlink($temporaryDocx);
            }
        }
    }
}
