<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Beneficiary extends Model
{
    use HasFactory, SoftDeletes;

    public const DOCUMENT_TYPE_CI = 'CI';

    public const DOCUMENT_TYPE_EXTRANJERIA = 'EXTRANJERIA';

    protected $fillable = [
        'document_type',
        'document_number',
        'first_name',
        'last_name',
        'academic_title',
        'email',
        'phone',
        'institution_or_department',
        'primary_organizational_unit_id',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    public static function documentTypes(): array
    {
        return [
            self::DOCUMENT_TYPE_CI => 'Cédula de identidad (CI)',
            self::DOCUMENT_TYPE_EXTRANJERIA => 'Cédula de extranjería',
        ];
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    public function registrationNumbers(): HasMany
    {
        return $this->hasMany(BeneficiaryRegistrationNumber::class);
    }

    public function primaryOrganizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'primary_organizational_unit_id');
    }

    public function activities(): BelongsToMany
    {
        return $this->belongsToMany(Activity::class, 'activity_participants')
            ->withPivot(['id', 'role', 'status'])
            ->withTimestamps();
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function getFullTitleNameAttribute(): string
    {
        $prefix = $this->academic_title ? "{$this->academic_title} " : '';

        return trim("{$prefix}{$this->first_name} {$this->last_name}");
    }

    public function getFormattedDocumentAttribute(): string
    {
        return "{$this->document_type}: {$this->document_number}";
    }
}
