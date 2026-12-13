<?php

namespace App\Services;

use App\Models\Convocatoria;
use App\Models\Postulacion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

class OneDriveStoragePaths
{
    public function convocatoriaPdf(Convocatoria $convocatoria): string
    {
        return $this->convocatoriaFolder($convocatoria).'/convocatoria.pdf';
    }

    public function postulacionDocument(
        Postulacion $postulacion,
        int $version,
        string $key,
    ): string {
        return $this->postulacionFolder($postulacion)
            .'/Versiones/'.$this->versionDirectory($version)
            .'/'.Str::slug($key).'.pdf';
    }

    public function postulacionResult(
        Postulacion $postulacion,
        string $resultType,
        string $identifier,
    ): string {
        return $this->postulacionFolder($postulacion)
            .'/Dictamenes/'.$this->segment($resultType)
            .'/'.$this->safeFilename($identifier);
    }

    public function inconformidadDocument(
        Postulacion $postulacion,
        string $identifier,
    ): string {
        return $this->postulacionFolder($postulacion)
            .'/Inconformidades/Escritos/'.$this->safeFilename($identifier);
    }

    public function inconformidadResolution(
        Postulacion $postulacion,
        string $identifier,
    ): string {
        return $this->postulacionFolder($postulacion)
            .'/Inconformidades/Resoluciones/'.$this->safeFilename($identifier);
    }

    public function catalogoExcel(string $type, string $identifier, string $extension): string
    {
        return 'Administracion/Catalogos/'.$this->segment($type)
            .'/Catalogo-'.$this->segment($identifier).'.'.$this->extension($extension);
    }

    public function convocatoriaTemplate(
        string $type,
        string $identifier,
        string $extension = 'docx',
    ): string {
        return 'Administracion/Plantillas/'.$this->segment($type)
            .'/Plantilla-'.$this->segment($identifier).'.'.$this->extension($extension);
    }

    public function legacyFile(string $disk, string $path): string
    {
        $segments = array_values(array_filter(
            explode('/', str_replace('\\', '/', trim($path, '/\\'))),
            static fn (string $segment): bool => $segment !== '' && $segment !== '.' && $segment !== '..',
        ));
        $filename = array_pop($segments);
        $safeSegments = array_map(fn (string $segment): string => $this->segment($segment), $segments);

        return implode('/', [
            'Archivo',
            'Legado',
            $this->segment($disk),
            ...$safeSegments,
            $filename === null ? 'archivo' : $this->safeFilename($filename),
        ]);
    }

    public function upload(UploadedFile $file, string $path, string $disk): string
    {
        $storedPath = $file->storeAs(dirname($path), basename($path), $disk);

        if (! is_string($storedPath) || $storedPath === '') {
            throw new RuntimeException('No fue posible guardar el archivo en OneDrive.');
        }

        return $storedPath;
    }

    public function postulacionFolder(Postulacion $postulacion): string
    {
        $postulacion->loadMissing('convocatoria');

        return 'Expedientes/'.$this->segment($postulacion->convocatoria->tipo_personal)
            .'/'.$this->segment($postulacion->convocatoria->tipo_concurso)
            .'/'.$this->convocatoriaIdentifier($postulacion->convocatoria)
            .'/Usuario-'.$postulacion->user_id
            .'/Postulacion-'.$postulacion->id;
    }

    private function convocatoriaFolder(Convocatoria $convocatoria): string
    {
        return 'Convocatorias/'.$this->segment($convocatoria->tipo_personal)
            .'/'.$this->segment($convocatoria->tipo_concurso)
            .'/'.$this->convocatoriaIdentifier($convocatoria);
    }

    private function convocatoriaIdentifier(Convocatoria $convocatoria): string
    {
        $number = $this->segment($convocatoria->numero_convocatoria ?: 'convocatoria');

        return $number.'-'.$convocatoria->id;
    }

    private function versionDirectory(int $version): string
    {
        return 'v'.str_pad((string) $version, 3, '0', STR_PAD_LEFT);
    }

    private function segment(string $value): string
    {
        return Str::slug($value, '-') ?: 'sin-clasificar';
    }

    private function safeFilename(string $filename): string
    {
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        $name = pathinfo($filename, PATHINFO_FILENAME);
        $safeName = $this->segment($name);

        return $extension === ''
            ? $safeName
            : $safeName.'.'.$this->extension($extension);
    }

    private function extension(string $extension): string
    {
        return Str::lower(preg_replace('/[^a-zA-Z0-9]/', '', $extension) ?? '');
    }
}
