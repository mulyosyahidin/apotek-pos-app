<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A pharmacist (apoteker) working at the pharmacy, with their practice
 * license (SIPA). At most one is the responsible pharmacist (Apoteker
 * Penanggung Jawab), and that one is always active.
 *
 * @property \Illuminate\Support\Carbon|null $license_expires_at Cast by casts(); Larastan 2 does not read casts().
 */
class Pharmacist extends Model
{
    /** Days before the license expiry it is shown as running out. */
    public const LICENSE_WARNING_DAYS = 30;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'license_number',
        'license_expires_at',
        'phone_number',
        'is_responsible',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'license_expires_at' => 'date:Y-m-d',
            'is_responsible' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Only the pharmacists that can be chosen.
     *
     * @param  Builder<Pharmacist>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * The responsible pharmacist first, then by name.
     *
     * @param  Builder<Pharmacist>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderByDesc('is_responsible')->orderBy('name');
    }

    /**
     * The state of the practice license: "expired", "expiring" (within
     * LICENSE_WARNING_DAYS) or "valid"; null when no expiry date is known.
     */
    public function licenseStatus(): ?string
    {
        if ($this->license_expires_at === null) {
            return null;
        }

        $today = today();

        if ($this->license_expires_at->lt($today)) {
            return 'expired';
        }

        if ($this->license_expires_at->lte($today->copy()->addDays(self::LICENSE_WARNING_DAYS))) {
            return 'expiring';
        }

        return 'valid';
    }
}
