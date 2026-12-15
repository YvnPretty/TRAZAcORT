<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ZipArchive;

final class ProjectReferences
{
    public const TYPES = [
        'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    public static function append(Request $request, ?int $requestId, ?int $projectId, bool $required = true): void
    {
        $data = $request->validate([
            'github' => ['nullable', 'string', 'max:230', 'regex:~\Ahttps://github\.com/[a-zA-Z0-9][a-zA-Z0-9-]{0,38}/(?!\.{1,2}/?\z)[a-zA-Z0-9._-]{1,100}/?\z~i'],
            'files' => ['sometimes', 'array', 'list', 'max:3'],
            'files.*' => ['required', 'file', 'max:8192'],
        ], ['github.regex' => 'Usa un enlace como https://github.com/usuario/repositorio sin parámetros ni credenciales.',
            'files.max' => 'Selecciona hasta 3 archivos por envío.', 'files.*.max' => 'Cada archivo puede pesar hasta 8 MB.',
            'files.*.uploaded' => 'No se pudo subir el archivo. Revisa el límite de tamaño del servidor.']);
        $url = rtrim($data['github'] ?? '', '/');
        $files = $data['files'] ?? [];
        $count = count($files) + (int) ($url !== '');
        if (! $count) {
            if ($required) {
                throw ValidationException::withMessages(['files' => 'Añade un enlace o selecciona un archivo.']);
            }

            return;
        }
        $existing = DB::table('project_references')->where($projectId ? 'project_id' : 'request_id', $projectId ?? $requestId);
        if ($existing->count() + $count > 20 || $existing->sum('bytes') + collect($files)->sum(fn ($f) => $f->getSize()) > 40 * 1024 * 1024) {
            throw ValidationException::withMessages(['files' => 'El límite por proyecto es de 20 referencias y 40 MB.']);
        }
        $base = ['request_id' => $requestId, 'project_id' => $projectId, 'customer_id' => $request->user()->customer_id, 'author_id' => $request->user()->id, 'created_at' => now()];
        if ($url !== '') {
            if ((clone $existing)->where('kind', 'github')->where('name', $url)->exists()) {
                throw ValidationException::withMessages(['github' => 'Este repositorio ya está en las referencias.']);
            }
            DB::table('project_references')->insert($base + ['name' => $url, 'kind' => 'github', 'bytes' => 0]);
        }
        foreach ($files as $file) {
            $ext = strtolower($file->getClientOriginalExtension());
            if (! self::valid($file, $ext)) {
                throw ValidationException::withMessages(['files' => 'El contenido debe ser un PDF, PPTX, JPG o PNG válido.']);
            }
            $stem = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $name = mb_substr(preg_replace('/[^\pL\pN _.-]/u', '_', $stem) ?: 'Documento', 0, 150).'.'.$ext;
            DB::table('project_references')->insert($base + ['name' => $name, 'kind' => $ext, 'bytes' => $file->getSize(), 'payload' => base64_encode($file->get())]);
        }
    }

    private static function valid(UploadedFile $file, string $ext): bool
    {
        if (! isset(self::TYPES[$ext])) {
            return false;
        }
        if ($ext === 'pptx') {
            $zip = new ZipArchive;
            if ($zip->open($file->getPathname(), ZipArchive::RDONLY) !== true) {
                return false;
            }
            try {
                return $zip->locateName('[Content_Types].xml') !== false && $zip->locateName('ppt/presentation.xml') !== false && $zip->locateName('ppt/slides/slide1.xml') !== false && $zip->locateName('ppt/vbaProject.bin', ZipArchive::FL_NOCASE) === false;
            } finally {
                $zip->close();
            }
        }
        if ($file->getMimeType() !== self::TYPES[$ext]) {
            return false;
        }

        return $ext === 'pdf' ? file_get_contents($file->getPathname(), false, null, 0, 5) === '%PDF-' && str_contains(file_get_contents($file->getPathname(), false, null, -min(2048, $file->getSize())), '%%EOF') : @getimagesize($file->getPathname()) !== false;
    }
}
