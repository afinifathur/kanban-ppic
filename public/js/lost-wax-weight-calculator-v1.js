(function (global) {
    'use strict';

    const SCOPE_FACTORS = {
        FLANGE_STAINLESS: { bruto: 1.20, netto: 1.10 },
        FLANGE_BESI: { bruto: 1.20, netto: 1.10 },
        FITTING_STAINLESS: { bruto: 1.45, netto: 1.10 },
    };

    function normalizeScope(rawScope) {
        const s = String(rawScope || '').trim().toUpperCase();
        return SCOPE_FACTORS[s] ? s : 'UNKNOWN';
    }

    function parseWeight(rawWeight) {
        if (rawWeight === null || rawWeight === undefined || String(rawWeight).trim() === '') {
            return { weight: null, weightStatus: 'BERAT TIDAK TERSEDIA' };
        }
        const num = Number(rawWeight);
        if (!Number.isFinite(num)) {
            return { weight: null, weightStatus: 'BERAT TIDAK TERSEDIA' };
        }
        if (num <= 0) {
            return { weight: num, weightStatus: 'BERAT TIDAK VALID' };
        }
        return { weight: num, weightStatus: 'VALID' };
    }

    function formatQty(value) {
        return Number(value || 0).toLocaleString('en-US');
    }

    function formatWeight(value) {
        const rounded = Math.round((Number(value || 0) + Number.EPSILON) * 100) / 100;
        return rounded.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }

    function computeSummary(items) {
        let totalQty = 0;
        let totalWeightJadi = 0;
        let totalBruto = 0;
        let totalNetto = 0;
        let unknownCount = 0;
        let missingWeightCount = 0;
        let invalidWeightCount = 0;
        let problematicItemCount = 0;

        items.forEach(function (item) {
            if (!item) {
                unknownCount++;
                problematicItemCount++;
                return;
            }

            const qty = Math.max(0, parseInt(item.qty, 10) || 0);
            totalQty += qty;

            const parsed = item.weightStatus
                ? {
                    weight: item.weight !== null && item.weight !== undefined ? Number(item.weight) : null,
                    weightStatus: item.weightStatus,
                }
                : parseWeight(item.weight);

            if (parsed.weight !== null && Number.isFinite(parsed.weight) && parsed.weight > 0) {
                totalWeightJadi += qty * parsed.weight;
            }

            const scope = normalizeScope(item.scope);
            const factors = SCOPE_FACTORS[scope] || null;
            const hasScope = factors !== null;
            const hasValidWeight = parsed.weightStatus === 'VALID' && parsed.weight !== null && parsed.weight > 0;

            if (!hasScope) {
                unknownCount++;
            }
            if (parsed.weightStatus === 'BERAT TIDAK TERSEDIA') {
                missingWeightCount++;
            } else if (parsed.weightStatus === 'BERAT TIDAK VALID') {
                invalidWeightCount++;
            }

            if (hasScope && hasValidWeight) {
                totalBruto += qty * parsed.weight * factors.bruto;
                totalNetto += qty * parsed.weight * factors.netto;
            } else {
                problematicItemCount++;
            }
        });

        const minTuangan = totalBruto > 0 ? Math.ceil(totalBruto / 200) : 0;
        const maxTuangan = totalBruto > 0 ? Math.ceil(totalBruto / 180) : 0;

        return {
            itemCount: items.length,
            totalQty: totalQty,
            totalWeightJadi: totalWeightJadi,
            totalBruto: totalBruto,
            totalNetto: totalNetto,
            minTuangan: minTuangan,
            maxTuangan: maxTuangan,
            unknownCount: unknownCount,
            missingWeightCount: missingWeightCount,
            invalidWeightCount: invalidWeightCount,
            problematicItemCount: problematicItemCount,
        };
    }

    function renderSummaryDom(summary, elements) {
        if (elements.countEl) {
            elements.countEl.textContent = summary.itemCount + (elements.countSuffix || ' item');
        }
        if (elements.qtyEl) {
            elements.qtyEl.textContent = formatQty(summary.totalQty) + ' pcs';
        }
        if (elements.jadiEl) {
            elements.jadiEl.textContent = formatWeight(summary.totalWeightJadi) + ' kg';
        }
        if (elements.brutoEl) {
            elements.brutoEl.textContent = formatWeight(summary.totalBruto) + ' kg';
        }
        if (elements.nettoEl) {
            elements.nettoEl.textContent = formatWeight(summary.totalNetto) + ' kg';
        }
        if (elements.tuanganEl) {
            if (summary.itemCount === 0 || summary.totalBruto <= 0) {
                elements.tuanganEl.textContent = summary.problematicItemCount > 0 ? 'Belum tersedia' : '0 tuangan';
            } else if (summary.minTuangan === summary.maxTuangan) {
                elements.tuanganEl.textContent = summary.minTuangan + ' tuangan';
            } else {
                elements.tuanganEl.textContent = summary.minTuangan + '–' + summary.maxTuangan + ' tuangan';
            }
        }
        if (elements.incompleteBadgeEl && elements.incompleteTextEl) {
            if (summary.problematicItemCount > 0) {
                const reasons = [];
                if (summary.unknownCount > 0) reasons.push(summary.unknownCount + ' UNKNOWN');
                if (summary.missingWeightCount > 0) reasons.push(summary.missingWeightCount + ' BERAT TIDAK TERSEDIA');
                if (summary.invalidWeightCount > 0) reasons.push(summary.invalidWeightCount + ' BERAT TIDAK VALID');
                elements.incompleteTextEl.textContent = 'ESTIMASI BELUM LENGKAP (' + summary.problematicItemCount + ' item: ' + reasons.join(', ') + ')';
                elements.incompleteBadgeEl.classList.remove('hidden');
            } else {
                elements.incompleteBadgeEl.classList.add('hidden');
            }
        }
    }

    global.LostWaxWeightCalculatorV1 = {
        SCOPE_FACTORS: SCOPE_FACTORS,
        normalizeScope: normalizeScope,
        parseWeight: parseWeight,
        formatQty: formatQty,
        formatWeight: formatWeight,
        computeSummary: computeSummary,
        renderSummaryDom: renderSummaryDom,
    };
})(window);
