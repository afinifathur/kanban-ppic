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
}
