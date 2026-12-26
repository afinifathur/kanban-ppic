<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DefectType extends Model
{
    use HasFactory;

    /**
     * Canonical 16 standard Sand Casting defect categories.
     *
     * @var list<string>
     */
    public const SAND_CASTING_STANDARD_CATEGORIES = [
        'CEKUNG',
        'ID BLONG',
        'OD BLONG',
        'TEBAL BLONG',
        'KEROPOS',
        'KERIPUT',
        'KOTORAN',
        'OLENG',
        'PASIR JATUH',
        'RETAK',
        'RUSAK BUBUT',
        'RUSAK DRAT',
        'RUSAK BOR',
        'TEBAL SEBELAH',
        'BOCOR',
        'LAINNYA',
    ];

    /**
     * Six canonical department values in `defect_types` for Sand Casting.
     * Note: `finish` is the canonical department for operational stage `qc`.
     *
     * @var list<string>
     */
    public const SAND_CASTING_CANONICAL_DEPARTMENTS = [
        'netto',
        'bubut_od',
        'bubut_cnc',
        'bor',
        'finish',
        'gudang_jadi',
    ];

    /**
     * Approved existing spelling equivalences per standard category.
     *
     * @var array<string, list<string>>
     */
    public const SAND_CASTING_STANDARD_ALIASES = [
        'ID BLONG' => ['ID BLONG', 'ID. BLONG'],
        'OD BLONG' => ['OD BLONG', 'OD. BLONG'],
        'RUSAK DRAT' => ['RUSAK DRAT', 'DRAT RUSAK'],
    ];

    /**
     * Seven legacy Netto categories preserved active alongside standard categories.
     *
     * @var list<string>
     */
    public const SAND_CASTING_NETTO_LEGACY_CATEGORIES = [
        'ID. BUNTU',
        'CEMBUNG',
        'RUSAK POTONG',
        'GELEMBUNG ANGIN',
        'KURANG CAIRAN',
        'CETAKAN RUSAK',
        'RANGKAIAN BOCOR',
    ];

    /**
     * Canonical 17 standard Fitting Production defect categories.
     *
     * @var list<string>
     */
    public const FITTING_STANDARD_CATEGORIES = [
        'KEROPOS',
        'PUTUS COR',
        'RUSAK POTONG',
        'RUSAK GERINDA',
        'RUSAK VIEW - BARANG',
        'RUSAK VIEW - LOGO',
        'RUSAK VIEW - KASAR',
        'BUNGA COR',
        'RUSAK COR',
        'TIDAK SAMBUNG',
        'RUSAK BUBUT',
        'RUSAK DRAT',
        'RUSAK SETTING',
        'BARANG MIRING',
        'OVAL',
        'BOCOR',
        'LAINNYA',
    ];

    public const FITTING_CANONICAL_DEPARTMENT = 'fitting';

    /**
     * Approved historical name equivalences per Fitting standard category.
     *
     * @var array<string, list<string>>
     */
    public const FITTING_STANDARD_ALIASES = [
        'PUTUS COR' => ['PUTUS COR', 'PUTUS'],
        'BOCOR' => ['BOCOR', 'RANGKAIAN BOCOR', 'BOCOR TES'],
        'RUSAK DRAT' => ['RUSAK DRAT', 'DRAT BLONG'],
    ];

    /**
     * Retired legacy Fitting categories preserved for history only (never mapped to canonical input).
     *
     * @var list<string>
     */
    public const FITTING_LEGACY_RETIRED_CATEGORIES = [
        'RUSAK VIEW',
    ];

    protected $fillable = ['department', 'name', 'is_active'];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Accepted exact/alias names for a given standard category.
     *
     * @return list<string>
     */
    public static function aliasesForStandardCategory(string $standardCategory): array
    {
        return self::SAND_CASTING_STANDARD_ALIASES[$standardCategory] ?? [$standardCategory];
    }

    /**
     * Return 0-based canonical index (0..15) if $name matches one of the 16 standard
     * Sand Casting categories (or approved aliases); otherwise null.
     */
    public static function canonicalStandardIndex(?string $name): ?int
    {
        $upper = strtoupper(trim((string) $name));
        if ($upper === '') {
            return null;
        }

        foreach (self::SAND_CASTING_STANDARD_CATEGORIES as $idx => $standardName) {
            foreach (self::aliasesForStandardCategory($standardName) as $alias) {
                if (strtoupper(trim($alias)) === $upper) {
                    return $idx;
                }
            }
        }

        return null;
    }

    /**
     * Isolate query to Fitting department master defect types.
     */
    public function scopeFittingDepartment($query)
    {
        return $query->where('department', self::FITTING_CANONICAL_DEPARTMENT);
    }

    /**
     * Active canonical Fitting defect types for new input selection.
     */
    public function scopeFittingCanonicalActive($query)
    {
        return $query->where('department', self::FITTING_CANONICAL_DEPARTMENT)
            ->where('is_active', true)
            ->whereIn('name', self::FITTING_STANDARD_CATEGORIES);
    }

    /**
     * Accepted exact/alias names for a given Fitting canonical category.
     *
     * @return list<string>
     */
    public static function aliasesForFittingCategory(string $standardCategory): array
    {
        return self::FITTING_STANDARD_ALIASES[$standardCategory] ?? [$standardCategory];
    }

    /**
     * Return 0-based canonical index (0..16) if $name matches one of the 17 Fitting standard
     * categories (or approved historical aliases); otherwise null.
     */
    public static function canonicalFittingIndex(?string $name): ?int
    {
        $upper = strtoupper(trim((string) $name));
        if ($upper === '') {
            return null;
        }

        foreach (self::FITTING_STANDARD_CATEGORIES as $idx => $standardName) {
            foreach (self::aliasesForFittingCategory($standardName) as $alias) {
                if (strtoupper(trim($alias)) === $upper) {
                    return $idx;
                }
            }
        }

        return null;
    }

    /**
     * Resolve a Fitting defect name (or approved alias) to its canonical category name; otherwise null.
     */
    public static function resolveFittingCanonicalName(?string $name): ?string
    {
        $idx = self::canonicalFittingIndex($name);

        return $idx !== null ? self::FITTING_STANDARD_CATEGORIES[$idx] : null;
    }
}
