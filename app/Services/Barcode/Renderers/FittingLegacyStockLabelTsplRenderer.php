<?php

namespace App\Services\Barcode\Renderers;

use App\Models\FittingLegacyStock;

class FittingLegacyStockLabelTsplRenderer
{
    public const TEMPLATE_TYPE = 'FITTING_LEGACY_BASKET_LABEL_90X50';

    public const FONT_SMALL = '1'; // 8x12 dots

    public const FONT_NORMAL = '2'; // 12x20 dots

    public const FONT_LARGE = '4'; // 24x32 dots

    public const FONT2_WIDTH = 12;

    public const FONT4_WIDTH = 24;

    public const ITEM_WRAP_LIMIT = 44;

    /**
     * Render TSPL payload (90 x 50 mm, TSC TE200 203 DPI) for a single FittingLegacyStock basket.
     */
    public function render(FittingLegacyStock $stock): string
    {
        $heatNumber = $this->sanitize((string) $stock->heat_number);
        if ($heatNumber === '') {
            $heatNumber = '-';
        }

        $itemLines = $this->wrapText((string) $stock->item_name, self::ITEM_WRAP_LIMIT, 3);
        $qtyText = number_format((int) $stock->qty, 0, ',', '.').' PCS';
        $isCancelled = $stock->status === FittingLegacyStock::STATUS_CANCELLED;

        $cmds = [];

        // 1. Label setup (TSC TE200 203 DPI, 90 x 50 mm)
        $cmds[] = 'SIZE 90 mm, 50 mm';
        $cmds[] = 'GAP 3 mm, 0';
        $cmds[] = 'DIRECTION 1,0';
        $cmds[] = 'REFERENCE 0,0';
        $cmds[] = 'OFFSET 0 mm';
        $cmds[] = 'CLS';
        $cmds[] = 'SET TEAR ON';

        // 2. Outer boundary box (X: 20..700, Y: 10..390)
        $cmds[] = 'BOX 20,10,700,390,3';

        // 3. Header: HEAT NUMBER + optional DIBATALKAN marker
        $cmds[] = 'TEXT 30,18,"'.self::FONT_SMALL.'",0,1,1,"HEAT NUMBER"';
        $cmds[] = 'TEXT 30,36,"'.self::FONT_LARGE.'",0,1,1,"'.$heatNumber.'"';

        if ($isCancelled) {
            $cmds[] = 'BOX 520,18,690,58,3';
            $cmds[] = 'TEXT 539,28,"'.self::FONT_NORMAL.'",0,1,1,"DIBATALKAN"';
        }

        // 4. Header divider
        $cmds[] = 'BAR 20,76,680,3';

        // 5. Compact Item Name section directly below header
        $cmds[] = 'TEXT 30,86,"'.self::FONT_SMALL.'",0,1,1,"NAMA BARANG"';
        $yText = 104;
        foreach ($itemLines as $line) {
            $cmds[] = 'TEXT 30,'.$yText.',"'.self::FONT_NORMAL.'",0,1,1,"'.$line.'"';
            $yText += 24;
        }

        // 6. Footer divider & JUMLAH section (positioned compactly below item name, leaving bottom trim space)
        $yDivider = $yText + 4;
        $cmds[] = 'BAR 20,'.$yDivider.',680,3';

        $yFooter = $yDivider + 12;
        $cmds[] = 'TEXT 30,'.($yFooter + 6).',"'.self::FONT_NORMAL.'",0,1,1,"JUMLAH"';

        $qtyWidth = mb_strlen($qtyText) * self::FONT4_WIDTH;
        $qtyX = max(140, 690 - $qtyWidth);
        $cmds[] = 'TEXT '.$qtyX.','.$yFooter.',"'.self::FONT_LARGE.'",0,1,1,"'.$qtyText.'"';

        // 7. Print 1 copy
        $cmds[] = 'PRINT 1,1';

        return implode("\r\n", $cmds)."\r\n";
    }

    /**
     * Wrap text into at most $maxLines lines based on character limit per line.
     *
     * @return array<int, string>
     */
    public function wrapText(string $text, int $limitPerLine = self::ITEM_WRAP_LIMIT, int $maxLines = 3): array
    {
        $sanitized = $this->sanitize($text);
        if ($sanitized === '') {
            return ['-'];
        }

        if (mb_strlen($sanitized) <= $limitPerLine) {
            return [$sanitized];
        }

        $words = preg_split('/\s+/', $sanitized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $lines = [];
        $currentLine = '';

        foreach ($words as $i => $word) {
            $space = $currentLine === '' ? '' : ' ';
            if (mb_strlen($currentLine.$space.$word) <= $limitPerLine) {
                $currentLine .= $space.$word;
            } else {
                if ($currentLine !== '') {
                    $lines[] = $currentLine;
                } else {
                    $lines[] = mb_substr($word, 0, $limitPerLine);
                    $word = mb_substr($word, $limitPerLine);
                }

                if (count($lines) >= $maxLines - 1) {
                    $remainingWords = array_slice($words, $i);
                    $currentLine = implode(' ', $remainingWords);
                    break;
                } else {
                    $currentLine = $word;
                }
            }
        }

        if ($currentLine !== '' && count($lines) < $maxLines) {
            if (mb_strlen($currentLine) > $limitPerLine) {
                $currentLine = mb_substr($currentLine, 0, $limitPerLine - 2).'..';
            }
            $lines[] = $currentLine;
        }

        return ! empty($lines) ? $lines : [$sanitized];
    }

    /**
     * Sanitize string values for TSPL safe printing.
     */
    public function sanitize(string $value): string
    {
        $value = str_replace('"', ' IN', $value);
        $value = str_replace('\\', '/', $value);
        $value = str_replace(["\r", "\n"], '', $value);
        $value = preg_replace('/[^\x20-\x7E]/', '', $value);

        return trim((string) $value);
    }
}
