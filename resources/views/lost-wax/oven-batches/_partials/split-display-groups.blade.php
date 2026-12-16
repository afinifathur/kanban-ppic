@php
if (! function_exists('lwOvenBatchSplitDisplayGroups')) {
    /**
     * Split existing 3-category Oven Batch rows into 5 canonical material groups (A-E)
     * plus an explicit fallback group when an item's AISI cannot be classified as 304/316.
     * Presentation-only helper shared exclusively by oven-batches/preview and oven-batches/print.
     *
     * @param  array<string, array<string, mixed>>  $categories
     * @return array{groups: array<string, array<string, mixed>>, total_tanjek: int, total_pcs: int}
     */
    function lwOvenBatchSplitDisplayGroups(array $categories): array
    {
        $groups = [
            'FITTING_304' => [
                'key' => 'FITTING_304',
                'letter' => 'A',
                'label' => 'FITTING 304',
                'short_label' => 'FITTING 304',
                'rows' => [],
                'tanjek_total' => 0,
                'pcs_total' => 0,
            ],
            'FITTING_316' => [
                'key' => 'FITTING_316',
                'letter' => 'B',
                'label' => 'FITTING 316',
                'short_label' => 'FITTING 316',
                'rows' => [],
                'tanjek_total' => 0,
                'pcs_total' => 0,
            ],
            'FLANGE_304' => [
                'key' => 'FLANGE_304',
                'letter' => 'C',
                'label' => 'FLANGE 304',
                'short_label' => 'FLANGE 304',
                'rows' => [],
                'tanjek_total' => 0,
                'pcs_total' => 0,
            ],
            'FLANGE_316' => [
                'key' => 'FLANGE_316',
                'letter' => 'D',
                'label' => 'FLANGE 316',
                'short_label' => 'FLANGE 316',
                'rows' => [],
                'tanjek_total' => 0,
                'pcs_total' => 0,
            ],
            'FLANGE_BESI' => [
                'key' => 'FLANGE_BESI',
                'letter' => 'E',
                'label' => 'FLANGE BESI',
                'short_label' => 'FLANGE BESI',
                'rows' => [],
                'tanjek_total' => 0,
                'pcs_total' => 0,
            ],
        ];

        $unclassified = [
            'key' => 'UNCLASSIFIED',
            'letter' => 'F',
            'label' => 'MATERIAL BELUM TERKLASIFIKASI',
            'short_label' => 'BELUM TERKLASIFIKASI',
            'rows' => [],
            'tanjek_total' => 0,
            'pcs_total' => 0,
        ];

        $totalTanjek = 0;
        $totalPcs = 0;

        foreach ($categories as $catKey => $cat) {
            $sourceKey = (string) ($cat['key'] ?? $catKey);
            foreach (($cat['rows'] ?? []) as $row) {
                $rowCategory = (string) ($row['category'] ?? $sourceKey);
                $rawAisi = strtoupper(trim((string) ($row['aisi'] ?? '')));

                $normalizedAisi = null;
                if (preg_match('/^(?:(?:AISI|SS|SUS)\s*[-:]?\s*)?(304|316)$/i', $rawAisi, $matches)) {
                    $normalizedAisi = $matches[1];
                }

                if ($rowCategory === \App\Models\LostWaxOvenBatchItem::CATEGORY_FITTING) {
                    $targetKey = match ($normalizedAisi) {
                        '304' => 'FITTING_304',
                        '316' => 'FITTING_316',
                        default => 'UNCLASSIFIED',
                    };
                } elseif ($rowCategory === \App\Models\LostWaxOvenBatchItem::CATEGORY_FLANGE_STAINLESS) {
                    $targetKey = match ($normalizedAisi) {
                        '304' => 'FLANGE_304',
                        '316' => 'FLANGE_316',
                        default => 'UNCLASSIFIED',
                    };
                } elseif ($rowCategory === \App\Models\LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI) {
                    $targetKey = 'FLANGE_BESI';
                } else {
                    $targetKey = 'UNCLASSIFIED';
                }

                $tanjek = (int) ($row['tanjek_count'] ?? 0);
                $pcs = (int) ($row['total_pcs'] ?? 0);

                if ($targetKey === 'UNCLASSIFIED') {
                    $unclassified['rows'][] = $row;
                    $unclassified['tanjek_total'] += $tanjek;
                    $unclassified['pcs_total'] += $pcs;
                } else {
                    $groups[$targetKey]['rows'][] = $row;
                    $groups[$targetKey]['tanjek_total'] += $tanjek;
                    $groups[$targetKey]['pcs_total'] += $pcs;
                }

                $totalTanjek += $tanjek;
                $totalPcs += $pcs;
            }
        }

        if (! empty($unclassified['rows'])) {
            $groups['UNCLASSIFIED'] = $unclassified;
        }

        return [
            'groups' => $groups,
            'total_tanjek' => $totalTanjek,
            'total_pcs' => $totalPcs,
        ];
    }
}
@endphp
