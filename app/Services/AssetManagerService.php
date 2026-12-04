<?php

namespace App\Services;

use App\Models\InstitutionalAsset;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AssetManagerService
{
    /**
     * Sube y registra un recurso institucional en disco y base de datos.
     * Admite imágenes vectoriales y documentos institucionales permitidos por el controlador.
     */
    public function storeAsset(UploadedFile $file, array $data, ?User $user = null): InstitutionalAsset
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $safeName = Str::slug($data['name']).'-'.Str::random(6).'.'.$extension;
        $path = $file->storeAs('assets/institutional', $safeName, 'local');
        abort_unless(is_string($path), 500, 'No fue posible almacenar el recurso institucional.');

        if ($extension === 'svg') {
            $svg = Storage::disk('local')->get($path);
            $svg = preg_replace('~<\s*(script|foreignObject|image)\b[^>]*>.*?<\s*/\s*\1\s*>|<\s*(script|foreignObject|image)\b[^>]*/\s*>~is', '', $svg) ?? '';
            $svg = preg_replace_callback('/\s(?:href|xlink:href)\s*=\s*(["\'])(.*?)\1/is', static function (array $match): string {
                return str_starts_with(trim($match[2]), '#') ? $match[0] : '';
            }, $svg) ?? '';
            Storage::disk('local')->put($path, $svg);
        }

        $metadata = $data['metadata'] ?? [];
        $metadata['storage_disk'] = 'local';

        // Extraer dimensiones de la imagen para respetar proporciones en el lienzo
        if (in_array($extension, ['png', 'jpg', 'jpeg', 'webp', 'gif', 'bmp']) && file_exists($file->getRealPath())) {
            $imgSize = @getimagesize($file->getRealPath());
            if ($imgSize) {
                $metadata['width'] = $imgSize[0];
                $metadata['height'] = $imgSize[1];
                $metadata['aspect_ratio'] = round($imgSize[0] / max($imgSize[1], 1), 3);
            }
        }

        if ($data['type'] === InstitutionalAsset::TYPE_SIGNATURE) {
            $metadata['authority_name'] = $data['authority_name'] ?? '';
            $metadata['authority_title'] = $data['authority_title'] ?? '';
            $metadata['institution'] = $data['institution'] ?? '';
        }

        try {
            return InstitutionalAsset::create([
                'name' => $data['name'],
                'type' => $data['type'],
                'file_path' => $path,
                'mime_type' => $file->getMimeType(),
                'metadata' => $metadata,
                'is_mandatory' => ($user?->isAdmin() ?? false) && ! empty($data['is_mandatory']),
                'is_active' => true,
                'display_order' => $data['display_order'] ?? 0,
                'created_by_user_id' => $user?->id,
                'organizational_unit_id' => $user?->isAdmin() ? null : $user?->organizational_unit_id,
                'is_global' => $user?->isAdmin() ?? true,
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);

            throw $exception;
        }
    }

    /**
     * Retorna el contenido de un recurso en Data URI Base64 para incrustación segura y nítida en DomPDF.
     * Acepta un ID numérico de InstitutionalAsset o una ruta de archivo relativa.
     */
    public function getAssetBase64(string|int|null $pathOrId): ?string
    {
        if (empty($pathOrId)) {
            return null;
        }

        // Si es un ID numérico de InstitutionalAsset
        if (is_numeric($pathOrId)) {
            $asset = InstitutionalAsset::find($pathOrId);

            return $asset ? $this->visibleAssetDataUri($asset) : null;
        }

        $cleanPath = str_replace('\\', '/', ltrim($pathOrId, '/\\'));
        if (in_array('..', explode('/', $cleanPath), true) || str_contains($cleanPath, ':')) {
            return null;
        }
        $storagePath = preg_replace('/^storage\//', '', $cleanPath);
        $asset = InstitutionalAsset::where('file_path', $storagePath)->first();
        if ($asset) {
            return $this->visibleAssetDataUri($asset);
        }

        // 1. Verificar en disco public de Storage
        if (Storage::disk('public')->exists($storagePath)) {
            $mime = Storage::disk('public')->mimeType($storagePath) ?? $this->detectMimeByExtension($storagePath);
            if (! str_starts_with($mime, 'image/')) {
                return null;
            }
            $content = Storage::disk('public')->get($storagePath);

            return 'data:'.$mime.';base64,'.base64_encode($content);
        }

        // 2. Verificar en public_path() directo
        $publicPath = public_path($cleanPath);
        if (File::exists($publicPath)) {
            $mime = File::mimeType($publicPath) ?? $this->detectMimeByExtension($cleanPath);
            if (! str_starts_with($mime, 'image/')) {
                return null;
            }
            $content = File::get($publicPath);

            return 'data:'.$mime.';base64,'.base64_encode($content);
        }

        // 3. Verificar en public/storage/
        $publicStoragePath = public_path('storage/'.$storagePath);
        if (File::exists($publicStoragePath)) {
            $mime = File::mimeType($publicStoragePath) ?? $this->detectMimeByExtension($storagePath);
            if (! str_starts_with($mime, 'image/')) {
                return null;
            }
            $content = File::get($publicStoragePath);

            return 'data:'.$mime.';base64,'.base64_encode($content);
        }

        return null;
    }

    private function visibleAssetDataUri(InstitutionalAsset $asset): ?string
    {
        $user = auth()->user();
        if ($user && ! InstitutionalAsset::visibleTo($user)->whereKey($asset->id)->exists()) {
            return null;
        }

        return $asset->base64_data_uri;
    }

    /**
     * Detección auxiliar de tipo MIME por extensión de archivo.
     */
    protected function detectMimeByExtension(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($ext) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'svg' => 'image/svg+xml',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'bmp' => 'image/bmp',
            default => 'application/octet-stream',
        };
    }
}
