<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class InstitutionalAsset extends Model
{
    use HasFactory;

    public const TYPE_LOGO = 'logo';

    public const TYPE_SIGNATURE = 'signature';

    public const TYPE_STAMP = 'stamp';

    public const TYPE_WATERMARK = 'watermark';

    public const TYPE_BACKGROUND = 'background';

    public const TYPE_DECORATIVE = 'decorative';

    protected $fillable = [
        'name',
        'type',
        'file_path',
        'mime_type',
        'metadata',
        'is_mandatory',
        'is_active',
        'organizational_unit_id',
        'is_global',
        'display_order',
        'created_by_user_id',
    ];

    protected $appends = [
        'url',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'is_mandatory' => 'boolean',
            'is_active' => 'boolean',
            'is_global' => 'boolean',
            'display_order' => 'integer',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $visibilityQuery) use ($user): void {
            $visibilityQuery->where('is_global', true)
                ->orWhere('created_by_user_id', $user->id);

            if ($user->organizational_unit_id !== null) {
                $visibilityQuery->orWhere('organizational_unit_id', $user->organizational_unit_id);
            }
        });
    }

    public function canBeDeletedBy(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($this->is_mandatory) {
            return false;
        }

        if ((int) $this->created_by_user_id === (int) $user->id) {
            return true;
        }

        return $user->isAdmin() && ($this->is_global || $this->created_by_user_id === null);
    }

    public function getUrlAttribute(): string
    {
        return route('assets.file', $this);
    }

    public function storageDisk(): string
    {
        return ($this->metadata['storage_disk'] ?? null) === 'local' ? 'local' : 'public';
    }

    /**
     * Retorna el recurso codificado en Data URI Base64 optimizado para DomPDF.
     */
    public function getBase64DataUriAttribute(): ?string
    {
        $extension = strtolower(pathinfo($this->file_path, PATHINFO_EXTENSION));
        $isImage = str_starts_with((string) $this->mime_type, 'image/')
            || in_array($extension, ['svg', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'bmp'], true);

        if (! $isImage) {
            return null;
        }

        if ($this->storageDisk() === 'local') {
            $disk = Storage::disk('local');
            if (! $disk->exists($this->file_path)) {
                return null;
            }

            return 'data:'.($this->mime_type ?? 'image/png').';base64,'.base64_encode($disk->get($this->file_path));
        }

        if (file_exists(public_path($this->file_path))) {
            $content = file_get_contents(public_path($this->file_path));
            $mime = match ($extension) {
                'svg' => 'image/svg+xml',
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
                'bmp' => 'image/bmp',
                default => 'image/png',
            };

            return 'data:'.$mime.';base64,'.base64_encode($content);
        }

        if (Storage::disk('public')->exists($this->file_path)) {
            $content = Storage::disk('public')->get($this->file_path);
            $mime = $this->mime_type ?? 'image/png';

            return 'data:'.$mime.';base64,'.base64_encode($content);
        }

        return null;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('display_order')->orderBy('name');
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }
}
