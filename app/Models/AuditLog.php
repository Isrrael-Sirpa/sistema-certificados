<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use HasFactory, MassPrunable;

    private const ACTION_PRESENTATIONS = [
        'activity_created' => ['label' => 'Actividad creada', 'badge_class' => 'bg-emerald-100 text-emerald-800'],
        'activity_updated' => ['label' => 'Actividad actualizada', 'badge_class' => 'bg-sky-100 text-sky-800'],
        'activity_deleted' => ['label' => 'Actividad eliminada', 'badge_class' => 'bg-rose-100 text-rose-800'],
        'activity_config_updated' => ['label' => 'Configuración de actividad actualizada', 'badge_class' => 'bg-sky-100 text-sky-800'],
        'activity_bulk_certified' => ['label' => 'Emisión masiva de certificados', 'badge_class' => 'bg-emerald-100 text-emerald-800'],
        'activity_participants_enrolled' => ['label' => 'Participantes inscritos', 'badge_class' => 'bg-emerald-100 text-emerald-800'],
        'activity_participant_removed' => ['label' => 'Participante retirado', 'badge_class' => 'bg-rose-100 text-rose-800'],
        'participant_academic_record_updated' => ['label' => 'Datos académicos actualizados', 'badge_class' => 'bg-sky-100 text-sky-800'],
        'participant_payment_confirmation_updated' => ['label' => 'Confirmación de pago actualizada', 'badge_class' => 'bg-sky-100 text-sky-800'],
        'certificate_issued' => ['label' => 'Certificado emitido', 'badge_class' => 'bg-emerald-100 text-emerald-800'],
        'certificate_revoked' => ['label' => 'Certificado revocado', 'badge_class' => 'bg-rose-100 text-rose-800'],
        'certificate_download' => ['label' => 'Certificado descargado', 'badge_class' => 'bg-slate-100 text-slate-700'],
        'beneficiaries_bulk_imported' => ['label' => 'Beneficiarios importados', 'badge_class' => 'bg-emerald-100 text-emerald-800'],
        'beneficiary_created' => ['label' => 'Beneficiario creado', 'badge_class' => 'bg-emerald-100 text-emerald-800'],
        'beneficiary_reused_registration_number_added' => ['label' => 'Beneficiario vinculado a otro RU', 'badge_class' => 'bg-sky-100 text-sky-800'],
        'beneficiary_updated' => ['label' => 'Beneficiario actualizado', 'badge_class' => 'bg-sky-100 text-sky-800'],
        'beneficiary_deleted' => ['label' => 'Beneficiario eliminado', 'badge_class' => 'bg-rose-100 text-rose-800'],
        'template_created' => ['label' => 'Plantilla creada', 'badge_class' => 'bg-emerald-100 text-emerald-800'],
        'template_updated' => ['label' => 'Plantilla actualizada', 'badge_class' => 'bg-sky-100 text-sky-800'],
        'template_duplicated' => ['label' => 'Plantilla duplicada', 'badge_class' => 'bg-amber-100 text-amber-800'],
        'template_deleted' => ['label' => 'Plantilla eliminada', 'badge_class' => 'bg-rose-100 text-rose-800'],
        'template_layout_improved' => ['label' => 'Diseño de plantilla mejorado', 'badge_class' => 'bg-sky-100 text-sky-800'],
        'asset_created' => ['label' => 'Recurso institucional creado', 'badge_class' => 'bg-emerald-100 text-emerald-800'],
        'asset_updated' => ['label' => 'Recurso institucional actualizado', 'badge_class' => 'bg-sky-100 text-sky-800'],
        'asset_deleted' => ['label' => 'Recurso institucional eliminado', 'badge_class' => 'bg-rose-100 text-rose-800'],
        'organizational_unit_created' => ['label' => 'Unidad organizativa creada', 'badge_class' => 'bg-emerald-100 text-emerald-800'],
        'organizational_unit_updated' => ['label' => 'Unidad organizativa actualizada', 'badge_class' => 'bg-sky-100 text-sky-800'],
        'organizational_unit_status_toggled' => ['label' => 'Estado de unidad actualizado', 'badge_class' => 'bg-amber-100 text-amber-800'],
        'settings_updated' => ['label' => 'Configuración institucional actualizada', 'badge_class' => 'bg-sky-100 text-sky-800'],
        'certificate_type_created' => ['label' => 'Tipo de certificado creado', 'badge_class' => 'bg-emerald-100 text-emerald-800'],
        'certificate_type_updated' => ['label' => 'Tipo de certificado actualizado', 'badge_class' => 'bg-sky-100 text-sky-800'],
        'certificate_type_toggled' => ['label' => 'Estado de tipo de certificado actualizado', 'badge_class' => 'bg-amber-100 text-amber-800'],
        'user_created' => ['label' => 'Usuario creado', 'badge_class' => 'bg-emerald-100 text-emerald-800'],
        'user_updated' => ['label' => 'Usuario actualizado', 'badge_class' => 'bg-sky-100 text-sky-800'],
        'user_status_toggled' => ['label' => 'Estado de usuario actualizado', 'badge_class' => 'bg-amber-100 text-amber-800'],
        'user_deactivated_historic' => ['label' => 'Usuario desactivado para preservar historial', 'badge_class' => 'bg-amber-100 text-amber-800'],
        'user_deleted' => ['label' => 'Usuario eliminado', 'badge_class' => 'bg-rose-100 text-rose-800'],
        'login' => ['label' => 'Inicio de sesión', 'badge_class' => 'bg-slate-100 text-slate-700'],
        'logout' => ['label' => 'Cierre de sesión', 'badge_class' => 'bg-slate-100 text-slate-700'],
    ];

    protected $fillable = [
        'user_id',
        'action',
        'entity_type',
        'entity_id',
        'description',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    /**
     * @return array{label: string, badge_class: string}
     */
    public static function actionPresentation(string $action): array
    {
        $normalizedAction = strtolower($action);

        return self::ACTION_PRESENTATIONS[$normalizedAction] ?? [
            'label' => ucwords(str_replace(['_', '-'], ' ', $normalizedAction)),
            'badge_class' => 'bg-slate-100 text-slate-700',
        ];
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(180));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function log(
        string $action,
        ?string $description = null,
        ?Model $entity = null,
        ?array $oldValues = null,
        ?array $newValues = null
    ): self {
        return self::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'description' => $description,
            'entity_type' => $entity ? get_class($entity) : null,
            'entity_id' => $entity ? $entity->getKey() : null,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }
}
