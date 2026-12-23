<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

class LibreOfficePdfConverter
{
    public function convert(string $docxPath): string
    {
        $outputDirectory = dirname($docxPath);
        $profileParentDirectory = storage_path('app/clearance-certificates');
        $profileDirectory = $profileParentDirectory.DIRECTORY_SEPARATOR.'libreoffice-profile';
        $lockPath = $profileParentDirectory.DIRECTORY_SEPARATOR.'libreoffice-profile.lock';

        if (
            ! is_dir($profileParentDirectory)
            && ! mkdir($profileParentDirectory, 0700, true)
            && ! is_dir($profileParentDirectory)
        ) {
            throw new RuntimeException('Unable to prepare the LibreOffice profile directory.');
        }

        $profileLock = fopen($lockPath, 'c');
        if ($profileLock === false) {
            throw new RuntimeException('Unable to prepare the LibreOffice profile lock.');
        }

        if (! flock($profileLock, LOCK_EX)) {
            fclose($profileLock);
            throw new RuntimeException('Unable to lock the LibreOffice profile for PDF generation.');
        }

        $pdfPath = $outputDirectory.DIRECTORY_SEPARATOR.pathinfo($docxPath, PATHINFO_FILENAME).'.pdf';

        try {
            if (
                ! is_dir($profileDirectory)
                && ! mkdir($profileDirectory, 0700, true)
                && ! is_dir($profileDirectory)
            ) {
                throw new RuntimeException('Unable to prepare LibreOffice for PDF generation.');
            }

            $arguments = [
                config('clearance.libreoffice_binary'),
                '--headless',
                '--nologo',
                '--nodefault',
                '--nolockcheck',
                '--norestore',
                '-env:UserInstallation='.$this->fileUri($profileDirectory),
                '--convert-to',
                'pdf:writer_pdf_Export',
                '--outdir',
                $outputDirectory,
                $docxPath,
            ];

            if (PHP_OS_FAMILY === 'Windows') {
                if (! function_exists('exec')) {
                    throw new RuntimeException('PHP exec must be enabled to run LibreOffice on Windows.');
                }

                $command = implode(' ', array_map('escapeshellarg', $arguments));
                exec($command.' 2>&1', $output, $exitCode);

                if ($exitCode !== 0) {
                    throw new RuntimeException('LibreOffice PDF conversion failed with exit code '.$exitCode.': '.implode("\n", $output));
                }
            } else {
                $process = new Process($arguments, base_path());
                $process->setTimeout(120);
                $process->mustRun();
            }

            $pdf = is_file($pdfPath) ? file_get_contents($pdfPath) : false;

            if ($pdf === false || ! str_starts_with($pdf, '%PDF')) {
                throw new RuntimeException('LibreOffice did not produce a valid clearance PDF.');
            }

            return $pdf;
        } finally {
            if (is_file($pdfPath)) {
                unlink($pdfPath);
            }

            flock($profileLock, LOCK_UN);
            fclose($profileLock);
        }
    }

    private function fileUri(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $segments = array_map('rawurlencode', explode('/', $path));
        $encodedPath = implode('/', $segments);
        $encodedPath = preg_replace('/^([A-Za-z])%3A/', '$1:', $encodedPath);

        return 'file://'.(str_starts_with($path, '/') ? '' : '/').$encodedPath;
    }
}
