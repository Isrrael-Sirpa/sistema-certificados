<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\InstitutionalAsset;
use App\Services\AssetManagerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class InstitutionalAssetController extends Controller
{
    public function __construct(
        protected AssetManagerService $assetManager
    ) {}

    public function index(Request $request)
    {
        $type = $request->input('type');
        $visibleAssets = InstitutionalAsset::visibleTo($request->user());
        $query = clone $visibleAssets;

        if ($type) {
            $query->where('type', $type);
        }

        $assets = $query->paginate(12)->withQueryString();
        $counts = [
            'total' => (clone $visibleAssets)->count(),
            'logo' => (clone $visibleAssets)->where('type', InstitutionalAsset::TYPE_LOGO)->count(),
            'signature' => (clone $visibleAssets)->where('type', InstitutionalAsset::TYPE_SIGNATURE)->count(),
            'stamp' => (clone $visibleAssets)->where('type', InstitutionalAsset::TYPE_STAMP)->count(),
            'watermark' => (clone $visibleAssets)->where('type', InstitutionalAsset::TYPE_WATERMARK)->count(),
        ];

        return view('assets.index', compact('assets', 'counts', 'type'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'string', 'in:logo,signature,stamp,watermark,background,decorative'],
            'file' => ['required', 'file', 'mimes:svg,png,jpg,jpeg,webp,gif,bmp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,rtf', 'max:5120'],
            'authority_name' => ['nullable', 'string', 'max:150'],
            'authority_title' => ['nullable', 'string', 'max:150'],
            'institution' => ['nullable', 'string', 'max:150'],
            'is_mandatory' => ['nullable', 'boolean'],
            'display_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $asset = $this->assetManager->storeAsset($request->file('file'), $validated, $request->user());

        AuditLog::log(
            'asset_created',
            "Recurso institucional '{$asset->name}' ({$asset->type}) subido al sistema",
            $asset
        );

        return back()->with('success', "Recurso '{$asset->name}' registrado correctamente en la biblioteca institucional.");
    }

    public function file(Request $request, InstitutionalAsset $asset): Response
    {
        abort_unless(
            InstitutionalAsset::visibleTo($request->user())->whereKey($asset->id)->exists(),
            404,
        );

        $publicPath = public_path($asset->file_path);
        $disk = Storage::disk($asset->storageDisk());

        if ($asset->storageDisk() === 'public' && file_exists($publicPath)) {
            $mimeType = $asset->mime_type ?: File::mimeType($publicPath) ?: 'application/octet-stream';
            $response = response()->file($publicPath, $this->fileHeaders($mimeType));
        } else {
            abort_unless($disk->exists($asset->file_path), 404);

            $mimeType = $asset->mime_type ?: $disk->mimeType($asset->file_path) ?: 'application/octet-stream';
            $response = $disk->response($asset->file_path, basename($asset->file_path), $this->fileHeaders($mimeType), 'inline');
        }

        return $response;
    }

    /**
     * @return array<string, string>
     */
    private function fileHeaders(string $mimeType): array
    {
        $headers = [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ];

        if ($mimeType === 'image/svg+xml') {
            $headers['Content-Security-Policy'] = "default-src 'none'; sandbox";
        }

        return $headers;
    }

    public function toggleStatus(InstitutionalAsset $asset)
    {
        $asset->is_active = ! $asset->is_active;
        $asset->save();

        AuditLog::log(
            'asset_updated',
            "Estado del recurso '{$asset->name}' cambiado a ".($asset->is_active ? 'Activo' : 'Inactivo'),
            $asset
        );

        return back()->with('success', 'Estado del recurso actualizado.');
    }

    public function destroy(Request $request, InstitutionalAsset $asset)
    {
        abort_unless(
            InstitutionalAsset::visibleTo($request->user())->whereKey($asset->id)->exists(),
            404,
        );

        if ($asset->is_mandatory && ! auth()->user()->isSuperAdmin()) {
            return back()->with('error', "No se puede eliminar el recurso '{$asset->name}' porque está marcado como obligatorio para la institución.");
        }

        abort_unless($asset->canBeDeletedBy(auth()->user()), 403);

        $name = $asset->name;
        $filePath = $asset->file_path;

        $disk = Storage::disk($asset->storageDisk());
        if ($filePath && $disk->exists($filePath)) {
            $disk->delete($filePath);
        }

        $asset->delete();

        AuditLog::log('asset_deleted', "Recurso '{$name}' eliminado de la biblioteca", null);

        return back()->with('success', "Recurso '{$name}' eliminado correctamente.");
    }
}
