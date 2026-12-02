<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class LibreOfficeDocxPdfConverter
{
    public function convert(string $docxContents): string
    {
        $temporaryBasePath = tempnam(storage_path('app'), 'convocatoria-docx-');
        $originalExecutionTimeLimit = (int) ini_get('max_execution_time');
        $executionTimeLimitExtended = false;

        if ($temporaryBasePath === false) {
            throw new RuntimeException('No fue posible preparar el DOCX para convertirlo a PDF.');
        }

        $temporaryDocxPath = $temporaryBasePath.'.docx';
        $temporaryPdfPath = $temporaryBasePath.'.pdf';
        $profilePath = $temporaryBasePath.'-profile';

        if (! rename($temporaryBasePath, $temporaryDocxPath)) {
            $this->deleteTemporaryFile($temporaryBasePath);

            throw new RuntimeException('No fue posible preparar el DOCX para convertirlo a PDF.');
        }

        $pdfCreated = false;

        try {
            if (file_put_contents($temporaryDocxPath, $docxContents) !== strlen($docxContents)) {
                throw new RuntimeException('No fue posible guardar el DOCX temporal para convertirlo a PDF.');
            }

            $processEnvironment = PHP_OS_FAMILY === 'Windows'
                ? [
                    'TMP' => storage_path('app'),
                    'TEMP' => storage_path('app'),
                    'TMPDIR' => storage_path('app'),
                ]
                : null;
            $process = new Process([
                $this->binaryPath(),
                '--headless',
                '--nologo',
                '--nodefault',
                '--norestore',
                '--nolockcheck',
                '-env:UserInstallation='.$this->fileUrl($profilePath),
                '--convert-to',
                'pdf',
                '--outdir',
                dirname($temporaryDocxPath),
                $temporaryDocxPath,
            ], null, $processEnvironment);
            $process->setTimeout(120);
            if (PHP_OS_FAMILY === 'Windows') {
                $process->disableOutput();
            }
            if ($originalExecutionTimeLimit > 0) {
                $executionTimeLimitExtended = set_time_limit(max($originalExecutionTimeLimit, 130));
                if (! $executionTimeLimitExtended) {
                    throw new RuntimeException('No fue posible ampliar el tiempo para generar el PDF.');
                }
            }
            $process->run();

            if (! $process->isSuccessful()) {
                $errorOutput = '';
                if (! $process->isOutputDisabled()) {
                    $errorOutput = trim($process->getErrorOutput());
                    if ($errorOutput === '') {
                        $errorOutput = trim($process->getOutput());
                    }
                }
                $exitCode = $process->getExitCode();

                throw new RuntimeException(
                    'LibreOffice no pudo convertir la plantilla DOCX a PDF.'
                    .($errorOutput !== '' ? ' '.$errorOutput : '')
                    .($exitCode !== null ? ' Código de salida: '.$exitCode.'.' : ''),
                );
            }

            $pdfSignature = file_get_contents($temporaryPdfPath, false, null, 0, 5);
            if ($pdfSignature !== '%PDF-') {
                throw new RuntimeException('LibreOffice no generó un PDF válido para la plantilla DOCX.');
            }

            $pdfCreated = true;

            return $temporaryPdfPath;
        } finally {
            $this->deleteTemporaryFile($temporaryDocxPath);
            $this->deleteTemporaryFile($temporaryBasePath);
            $this->deleteTemporaryDirectory($profilePath);

            if (
                $executionTimeLimitExtended
                && ! set_time_limit($originalExecutionTimeLimit)
            ) {
                Log::warning('No se pudo restaurar el límite de ejecución después de convertir un DOCX.');
            }

            if (! $pdfCreated) {
                $this->deleteTemporaryFile($temporaryPdfPath);
            }
        }
    }

    private function binaryPath(): string
    {
        $finder = new ExecutableFinder;
        $configuredBinary = config('services.libreoffice.binary');

        if (is_string($configuredBinary) && trim($configuredBinary) !== '') {
            $binary = $finder->find(trim($configuredBinary));

            if ($binary === null) {
                throw new RuntimeException('No se encontró el ejecutable configurado en LIBREOFFICE_BINARY.');
            }

            return $binary;
        }

        foreach (['soffice.com', 'soffice', 'libreoffice'] as $name) {
            $binary = $finder->find($name);

            if ($binary !== null) {
                return $binary;
            }
        }

        if (PHP_OS_FAMILY === 'Windows') {
            foreach ([getenv('ProgramW6432'), getenv('ProgramFiles'), getenv('ProgramFiles(x86)')] as $programFiles) {
                if (! is_string($programFiles) || trim($programFiles) === '') {
                    continue;
                }

                $binary = rtrim($programFiles, '\\/')
                    .DIRECTORY_SEPARATOR.'LibreOffice'
                    .DIRECTORY_SEPARATOR.'program'
                    .DIRECTORY_SEPARATOR.'soffice.com';

                if (is_file($binary)) {
                    return $binary;
                }
            }

            foreach ([
                'C:\\Program Files\\LibreOffice\\program\\soffice.com',
                'C:\\Program Files (x86)\\LibreOffice\\program\\soffice.com',
            ] as $binary) {
                if (is_file($binary)) {
                    return $binary;
                }
            }
        }

        throw new RuntimeException(
            'No se encontró LibreOffice. Instálalo o configura LIBREOFFICE_BINARY para convertir DOCX a PDF.',
        );
    }

    private function fileUrl(string $path): string
    {
        $normalizedPath = str_replace('\\', '/', $path);
        $encodedPath = str_replace(['%2F', '%3A'], ['/', ':'], rawurlencode($normalizedPath));
        $urlPrefix = str_starts_with($normalizedPath, '/') ? 'file://' : 'file:///';

        return $urlPrefix.$encodedPath;
    }

    private function deleteTemporaryFile(string $path): void
    {
        if (is_file($path) && ! unlink($path)) {
            Log::warning('No se pudo limpiar un archivo temporal de conversión DOCX a PDF.', [
                'path' => $path,
            ]);
        }
    }

    private function deleteTemporaryDirectory(string $path): void
    {
        if (is_dir($path) && ! File::deleteDirectory($path)) {
            Log::warning('No se pudo limpiar el perfil temporal de LibreOffice.', [
                'path' => $path,
            ]);
        }
    }
}
