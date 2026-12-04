<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Certificate extends Model
{
    use HasFactory;

    public const STATUS_VIGENTE = 'VIGENTE';

    public const STATUS_EXPIRADO = 'EXPIRADO';

    public const STATUS_REVOCADO = 'REVOCADO';

    public const VALIDITY_PERMANENT = 'permanent';

    public const VALIDITY_YEARS = 'years';

    public const VALIDITY_CUSTOM = 'custom_date';

    protected $fillable = [
        'certificate_code',
        'verification_token',
        'beneficiary_id',
        'activity_id',
        'organizational_unit_id',
        'certificate_type_id',
        'certificate_template_id',
        'template_version_id',
        'generated_by_user_id',
        'issue_date',
        'expiration_date',
        'validity_type',
        'status',
        'is_public',
        'revoked_at',
        'revocation_reason',
        'revoked_by_user_id',
        'pdf_path',
        'qr_path',
        'integrity_hash',
        'score',
        'score_label',
        'snapshot_data',
        'custom_fields_data',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'expiration_date' => 'date',
            'revoked_at' => 'datetime',
            'score' => 'float',
            'is_public' => 'boolean',
            'snapshot_data' => 'array',
            'custom_fields_data' => 'array',
        ];
    }

    public function scopeNotRevoked(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('revoked_at'))
            ->where($this->qualifyColumn('status'), '!=', self::STATUS_REVOCADO);
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_public'), true);
    }

    public function scopeForListing(Builder $query): Builder
    {
        return $query->select(array_map(fn (string $column): string => $this->qualifyColumn($column), [
            'id', 'certificate_code', 'verification_token', 'beneficiary_id', 'activity_id',
            'organizational_unit_id', 'certificate_type_id', 'certificate_template_id',
            'template_version_id', 'generated_by_user_id', 'issue_date', 'expiration_date',
            'validity_type', 'status', 'is_public', 'revoked_at', 'revoked_by_user_id', 'score', 'score_label',
        ]));
    }

    protected static function booted(): void
    {
        static::creating(function (Certificate $certificate) {
            if (empty($certificate->verification_token)) {
                $certificate->verification_token = (string) Str::uuid();
            }

            if (empty($certificate->issue_date)) {
                $certificate->issue_date = now()->toDateString();
            }

            if (empty($certificate->validity_type)) {
                $certificate->validity_type = self::VALIDITY_YEARS;
            }

            // Si es permanente, la fecha de vencimiento es nula
            if ($certificate->validity_type === self::VALIDITY_PERMANENT) {
                $certificate->expiration_date = null;
            } elseif (empty($certificate->expiration_date)) {
                $issueCarbon = Carbon::parse($certificate->issue_date);
                $certificate->expiration_date = $issueCarbon->copy()->addYears(3)->toDateString();
            }

            if (empty($certificate->certificate_code)) {
                $certificate->certificate_code = self::generateUniqueCode($certificate->issue_date);
            }

            if (empty($certificate->status)) {
                $certificate->status = self::STATUS_VIGENTE;
            }

            if (empty($certificate->organizational_unit_id) && $certificate->activity_id) {
                $certificate->organizational_unit_id = $certificate->activity?->organizational_unit_id;
            }
        });
    }

    /**
     * Generador de código institucional único: CERT-YYYY-XXXXXX
     */
    public static function generateUniqueCode(?string $issueDate = null): string
    {
        $year = (int) ($issueDate ? Carbon::parse($issueDate)->year : now()->year);
        $prefix = sprintf('CERT-%04d-', $year);

        return DB::transaction(function () use ($year, $prefix): string {
            $sequences = DB::table('certificate_sequences');
            $sequences->upsert([['year' => $year, 'last_number' => 0]], ['year'], ['year']);
            $sequence = $sequences->where('year', $year);
            $lastNumber = (int) (clone $sequence)->lockForUpdate()->value('last_number');

            if ($lastNumber === 0) {
                $codes = self::where('certificate_code', 'like', $prefix.'%')->select('certificate_code')->cursor();
                foreach ($codes as $certificate) {
                    $suffix = substr($certificate->certificate_code, strlen($prefix));
                    if (ctype_digit($suffix)) {
                        $lastNumber = max($lastNumber, (int) $suffix);
                    }
                }
            }

            do {
                $code = sprintf('%s%06d', $prefix, ++$lastNumber);
            } while (self::where('certificate_code', $code)->lockForUpdate()->value('id'));

            $sequence->update(['last_number' => $lastNumber]);

            return $code;
        }, attempts: 3);
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class)->withTrashed();
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class)->withTrashed();
    }

    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'organizational_unit_id');
    }

    public function certificateType(): BelongsTo
    {
        return $this->belongsTo(CertificateType::class);
    }

    public function certificateTemplate(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class);
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplateVersion::class, 'template_version_id');
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by_user_id');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(CertificateVerification::class);
    }

    /**
     * Cálculo de estado dinámico y seguro según las reglas de negocio
     */
    public function getCalculatedStatusAttribute(): string
    {
        if ($this->revoked_at !== null || $this->status === self::STATUS_REVOCADO) {
            return self::STATUS_REVOCADO;
        }

        // Si el certificado es permanente (sin vencimiento), siempre está vigente
        if ($this->isPermanent()) {
            return self::STATUS_VIGENTE;
        }

        if ($this->expiration_date && Carbon::now()->startOfDay()->greaterThan($this->expiration_date)) {
            return self::STATUS_EXPIRADO;
        }

        return self::STATUS_VIGENTE;
    }

    public function isPermanent(): bool
    {
        return $this->validity_type === self::VALIDITY_PERMANENT || empty($this->expiration_date);
    }

    public function hasScore(): bool
    {
        return $this->score !== null || ! empty($this->score_label);
    }

    public function getFormattedScoreAttribute(): ?string
    {
        if (! $this->hasScore()) {
            return null;
        }

        if (! empty($this->score_label)) {
            return $this->score_label;
        }

        return $this->score !== null ? ($this->score.' pts') : null;
    }

    public function isRevoked(): bool
    {
        return $this->calculated_status === self::STATUS_REVOCADO;
    }

    public function isExpired(): bool
    {
        return $this->calculated_status === self::STATUS_EXPIRADO;
    }

    public function isValid(): bool
    {
        return $this->calculated_status === self::STATUS_VIGENTE;
    }

    public function verificationSignature(): string
    {
        return hash_hmac('sha256', (string) $this->verification_token, (string) config('app.key'));
    }

    public function getVerificationUrlAttribute(): string
    {
        return rtrim((string) config('app.url'), '/').'/verificar/'.$this->verification_token.'?signature='.$this->verificationSignature();
    }

    public function revoke(User $user, string $reason): bool
    {
        $this->status = self::STATUS_REVOCADO;
        $this->revoked_at = now();
        $this->revoked_by_user_id = $user->id;
        $this->revocation_reason = $reason;

        return $this->save();
    }
}
