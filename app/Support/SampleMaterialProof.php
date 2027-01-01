<?php

namespace App\Support;

use App\Models\MaterialAddition;
use App\Models\MaterialDelivery;
use App\Models\MaterialRequirement;
use App\Models\MaterialTransfer;
use App\Models\User;
use App\Models\WorkOrder;

final class SampleMaterialProof
{
    public static function enabled(): bool
    {
        return SampleDeliveryProof::enabled();
    }

    public static function filename(string $kind, string $docNumber): string
    {
        $clean = preg_replace('/[^A-Za-z0-9\-]/', '', $docNumber);

        return match ($kind) {
            'issue' => 'contoh-serah-bahan-'.$clean.'.png',
            default => 'contoh-terima-bahan-'.$clean.'.png',
        };
    }

    public static function forMaterialIssue(
        MaterialRequirement $material,
        float $quantity,
        string $issuerName,
        ?MaterialAddition $addition = null
    ): string {
        $material->loadMissing(['item', 'workOrder.operator', 'workOrder.productionRequest.item']);
        $work = $material->workOrder;
        $qty = $quantity > 0 ? $quantity : ($addition ? (float) $addition->remaining : (float) $material->initial_remaining);
        $subtitle = $addition
            ? 'Serah bahan tambahan ('.(MaterialAddition::REASONS[$addition->reason] ?? $addition->reason).')'
            : 'Bukti pengeluaran fisik bahan Gudang ke Produksi';

        $lines = [[
            'name' => $material->item->name,
            'code' => $material->item->code,
            'unit' => $material->item->unit ?: 'pcs',
            'issued' => $qty,
            'received' => $qty,
            'transit' => 0.0,
        ]];

        return self::render(
            'SERAH TERIMA BAHAN (STB)',
            $subtitle,
            'STB-CONTOH-'.$work->number,
            $work,
            $issuerName,
            $work->operator?->name ?? 'Operator Produksi',
            $lines
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    public static function forWorkOrderIssue(WorkOrder $work, array $entries, string $issuerName): string
    {
        $work->loadMissing(['operator', 'productionRequest.item', 'materials.item', 'materialAdditions.requirement.item']);
        $reqs = $work->materials->keyBy('id');
        $adds = $work->materialAdditions->keyBy('id');

        $entryMap = [];
        foreach ($entries as $row) {
            $qty = (float) ($row['quantity'] ?? 0);
            if (! empty($row['addition_id'])) {
                $entryMap['add:'.(int) $row['addition_id']] = $qty;
            } elseif (! empty($row['requirement_id'])) {
                $entryMap['req:'.(int) $row['requirement_id']] = $qty;
            }
        }

        $lines = [];
        foreach ($reqs as $req) {
            if ($req->initial_remaining > 0) {
                $key = 'req:'.$req->id;
                $qty = array_key_exists($key, $entryMap) ? $entryMap[$key] : (float) $req->initial_remaining;
                if ($qty > 0) {
                    $lines[] = [
                        'name' => $req->item->name,
                        'code' => $req->item->code,
                        'unit' => $req->item->unit ?: 'pcs',
                        'issued' => $qty,
                        'received' => $qty,
                        'transit' => 0.0,
                    ];
                }
            }
        }
        foreach ($adds as $add) {
            if (! $add->cancelled_at && $add->remaining > 0) {
                $key = 'add:'.$add->id;
                $qty = array_key_exists($key, $entryMap) ? $entryMap[$key] : (float) $add->remaining;
                if ($qty > 0) {
                    $item = $add->requirement->item;
                    $lines[] = [
                        'name' => $item->name.' (Tambahan)',
                        'code' => $item->code,
                        'unit' => $item->unit ?: 'pcs',
                        'issued' => $qty,
                        'received' => $qty,
                        'transit' => 0.0,
                    ];
                }
            }
        }

        if (empty($lines)) {
            foreach ($reqs as $req) {
                $lines[] = [
                    'name' => $req->item->name,
                    'code' => $req->item->code,
                    'unit' => $req->item->unit ?: 'pcs',
                    'issued' => (float) $req->quantity,
                    'received' => (float) $req->quantity,
                    'transit' => 0.0,
                ];
            }
        }

        return self::render(
            'SERAH TERIMA BAHAN (STB)',
            'Bukti pengeluaran fisik bahan Gudang ke Produksi',
            'STB-CONTOH-'.$work->number,
            $work,
            $issuerName,
            $work->operator?->name ?? 'Operator Produksi',
            $lines
        );
    }

    public static function forTransferDispatch(MaterialTransfer $transfer, string $issuerName): string
    {
        $transfer->loadMissing(['workOrder.operator', 'workOrder.productionRequest.item', 'lines.requirement.item']);
        $work = $transfer->workOrder;
        $lines = $transfer->lines->map(fn ($line) => [
            'name' => $line->requirement->item->name,
            'code' => $line->requirement->item->code,
            'unit' => $line->requirement->item->unit ?: 'pcs',
            'issued' => (float) $line->quantity,
            'received' => (float) $line->quantity,
            'transit' => 0.0,
        ])->values()->all();

        return self::render(
            'SERAH TERIMA BAHAN (STB)',
            'Bukti pengeluaran fisik bahan Gudang ke Produksi',
            $transfer->number,
            $work,
            $issuerName,
            $work->operator?->name ?? 'Operator Produksi',
            $lines
        );
    }

    public static function forTransferReceipt(MaterialTransfer $transfer, string $receiverName, ?array $entries = null): string
    {
        $transfer->loadMissing(['workOrder.operator', 'workOrder.productionRequest.item', 'issuer', 'lines.requirement.item', 'lines.receipts']);
        $work = $transfer->workOrder;

        $entryMap = [];
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                if (isset($entry['line_id'])) {
                    $entryMap[(int) $entry['line_id']] = (float) ($entry['quantity'] ?? 0);
                }
            }
        }

        $lines = $transfer->lines->map(function ($line) use ($entryMap) {
            $issued = (float) $line->quantity;
            $remaining = (float) $line->remaining;
            $incoming = array_key_exists($line->id, $entryMap) ? max(0.0, $entryMap[$line->id]) : $remaining;
            $received = min($issued, round((float) $line->accepted + $incoming, 3));
            $transit = max(0.0, round($issued - $received - (float) $line->discrepancy_quantity, 3));

            return [
                'name' => $line->requirement->item->name,
                'code' => $line->requirement->item->code,
                'unit' => $line->requirement->item->unit ?: 'pcs',
                'issued' => $issued,
                'received' => $received,
                'transit' => $transit,
            ];
        })->values()->all();

        return self::render(
            'SERAH TERIMA BAHAN (STB)',
            'Bukti serah terima fisik bahan di Produksi',
            $transfer->number,
            $work,
            $transfer->issuer?->name ?? 'Petugas Gudang',
            $receiverName ?: ($work->operator?->name ?? 'Operator Produksi'),
            $lines
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    public static function forMaterialDelivery(MaterialDelivery $delivery, string $issuerName, array $entries = []): string
    {
        $delivery->loadMissing(['items.workOrder.operator', 'items.requirement.item', 'assignee']);
        $qtyMap = [];
        foreach ($entries as $entry) {
            if (isset($entry['delivery_item_id'])) {
                $qtyMap[(int) $entry['delivery_item_id']] = (float) ($entry['quantity'] ?? 0);
            }
        }

        $grouped = $delivery->items->groupBy(fn ($r) => $r->requirement->item_id);
        $lines = $grouped->map(function ($rows) use ($qtyMap) {
            $item = $rows->first()->requirement->item;
            $qty = round((float) $rows->sum(fn ($r) => array_key_exists($r->id, $qtyMap) ? max(0.0, $qtyMap[$r->id]) : (float) ($r->dispatched_quantity ?? $r->planned_quantity)), 3);

            return [
                'name' => $item->name,
                'code' => $item->code,
                'unit' => $item->unit ?: 'pcs',
                'issued' => $qty,
                'received' => $qty,
                'transit' => 0.0,
            ];
        })->filter(fn ($l) => $l['issued'] > 0)->values()->all();

        $spkNumbers = $delivery->items->map(fn ($r) => $r->workOrder?->number)->filter()->unique()->values();
        $operators = $delivery->items->map(fn ($r) => $r->workOrder?->operator?->name)->filter()->unique()->values();

        return self::render(
            'PENGIRIMAN BAHAN KOLEKTIF',
            'Bukti pengeluaran gabungan Gudang ke Area Produksi',
            $delivery->number,
            null,
            $issuerName,
            $operators->isNotEmpty() ? $operators->implode(', ') : 'Operator Produksi',
            $lines,
            'Jadwal: '.$delivery->scheduled_date->format('d/m/Y').' '.$delivery->scheduled_time.' WIB · '.$spkNumbers->count().' SPK',
            mb_strimwidth('SPK: '.$spkNumbers->implode(', '), 0, 56, '...')
        );
    }

    public static function forMaterialDeliveryReceipt(MaterialDelivery $delivery, User $operator): string
    {
        $delivery->loadMissing(['dispatcher', 'assignee', 'transfers.workOrder.operator', 'transfers.lines.requirement.item', 'transfers.lines.receipts']);
        $opTransfers = $delivery->transfers->filter(fn ($t) => ! $t->cancelled_at && (int) ($t->workOrder?->operator_id) === (int) $operator->id);
        $lines = $opTransfers->flatMap->lines->map(function ($line) {
            $issued = (float) $line->quantity;

            return [
                'name' => $line->requirement->item->name,
                'code' => $line->requirement->item->code,
                'unit' => $line->requirement->item->unit ?: 'pcs',
                'issued' => $issued,
                'received' => $issued,
                'transit' => 0.0,
            ];
        })->values()->all();

        $spkNumbers = $opTransfers->map(fn ($t) => $t->workOrder?->number)->filter()->unique()->values();

        return self::render(
            'SERAH TERIMA BAHAN (STB)',
            'Bukti penerimaan bahan kiriman kolektif '.$delivery->number,
            $delivery->number,
            null,
            $delivery->dispatcher?->name ?? $delivery->assignee?->name ?? 'Petugas Gudang',
            $operator->name,
            $lines,
            'SPK: '.$spkNumbers->implode(', '),
            'Diterima dari '.$delivery->number
        );
    }

    /**
     * @param  array<int, array{name: string, code: ?string, unit: string, issued: float, received: float, transit: float}>  $lines
     */
    private static function render(
        string $title,
        string $subtitle,
        string $docNumber,
        ?WorkOrder $work,
        string $issuerName,
        string $receiverName,
        array $lines,
        ?string $recipientSub1 = null,
        ?string $recipientSub2 = null
    ): string {
        $scale = 3;
        $rowH = 54;
        $totalRowHeight = max(54, count($lines) * $rowH);
        $w = 880;
        $ty = 236;
        $h = $ty + 34 + $totalRowHeight + 34 + 18 + 34 + 22 + 132 + 34 + 54;

        $img = imagecreatetruecolor($w * $scale, $h * $scale);
        imagealphablending($img, true);
        imageantialias($img, true);

        $white = imagecolorallocate($img, 255, 255, 255);
        $canvas = imagecolorallocate($img, 244, 246, 243);
        $green = imagecolorallocate($img, 36, 84, 67);
        $ink = imagecolorallocate($img, 28, 49, 41);
        $slate = imagecolorallocate($img, 78, 95, 86);
        $muted = imagecolorallocate($img, 108, 124, 115);
        $line = imagecolorallocate($img, 219, 227, 221);
        $headLine = imagecolorallocate($img, 194, 208, 199);
        $sage = imagecolorallocate($img, 238, 243, 235);
        $noteBg = imagecolorallocate($img, 243, 247, 241);
        $inkSig = imagecolorallocate($img, 32, 74, 59);
        $watermark = imagecolorallocatealpha($img, 155, 58, 62, 115);

        $fontRegular = 'C:/Windows/Fonts/segoeui.ttf';
        $fontBold = 'C:/Windows/Fonts/segoeuib.ttf';
        $hasTtf = is_file($fontRegular) && is_file($fontBold);

        $rect = fn (int $x1, int $y1, int $x2, int $y2, int $c) => imagefilledrectangle($img, $x1 * $scale, $y1 * $scale, $x2 * $scale, $y2 * $scale, $c);
        $box = function (int $x1, int $y1, int $x2, int $y2, int $c, int $thick = 1) use ($img, $scale): void {
            imagesetthickness($img, $thick * $scale);
            imagerectangle($img, $x1 * $scale, $y1 * $scale, $x2 * $scale, $y2 * $scale, $c);
            imagesetthickness($img, 1);
        };
        $hline = function (int $x1, int $y, int $x2, int $c, int $thick = 1) use ($img, $scale): void {
            imagesetthickness($img, $thick * $scale);
            imageline($img, $x1 * $scale, $y * $scale, $x2 * $scale, $y * $scale, $c);
            imagesetthickness($img, 1);
        };
        $draw = function (float $size, int $x, int $y, int $color, string $text, bool $bold = false) use ($img, $hasTtf, $fontRegular, $fontBold, $scale): void {
            if ($hasTtf) {
                imagettftext($img, $size * $scale, 0, $x * $scale, $y * $scale, $color, $bold ? $fontBold : $fontRegular, $text);
            } else {
                imagestring($img, $bold ? 5 : 4, $x * $scale, ($y - 12) * $scale, $text, $color);
            }
        };
        $drawRight = function (float $size, int $rightX, int $y, int $color, string $text, bool $bold = false) use ($img, $hasTtf, $fontRegular, $fontBold, $scale): void {
            if ($hasTtf) {
                $bbox = imagettfbbox($size * $scale, 0, $bold ? $fontBold : $fontRegular, $text);
                $tw = abs($bbox[4] - $bbox[0]);
                imagettftext($img, $size * $scale, 0, ($rightX * $scale) - $tw, $y * $scale, $color, $bold ? $fontBold : $fontRegular, $text);
            } else {
                imagestring($img, $bold ? 5 : 4, ($rightX - strlen($text) * 8) * $scale, ($y - 12) * $scale, $text, $color);
            }
        };

        $rect(0, 0, $w, $h, $canvas);
        $rect(20, 20, $w - 20, $h - 20, $white);
        $box(20, 20, $w - 20, $h - 20, $line, 1);

        $companyName = Settings::get('company_name', 'CV Paperbag Abadi');
        $companyAddress = trim((string) Settings::get('company_address', ''));
        $companyPhone = trim((string) Settings::get('company_phone', ''));
        $textX = 48;
        $logoFile = CompanyLogo::absolutePath();
        if ($logoFile) {
            $logo = @imagecreatefrompng($logoFile);
            if ($logo) {
                $srcW = imagesx($logo);
                $srcH = imagesy($logo);
                $dstH = 58 * $scale;
                $dstW = (int) round($srcW * ($dstH / max(1, $srcH)));
                imagecopyresampled($img, $logo, 48 * $scale, 42 * $scale, 0, 0, $dstW, $dstH, $srcW, $srcH);
                imagedestroy($logo);
                $textX = 48 + (int) round($dstW / $scale) + 14;
            }
        }
        $draw(16.5, $textX, 66, $green, $companyName, true);
        if ($companyAddress !== '') {
            $draw(9.5, $textX, 85, $slate, mb_strimwidth($companyAddress, 0, 62, '...'), false);
        }
        if ($companyPhone !== '') {
            $draw(9.5, $textX, 100, $slate, $companyPhone, false);
        }

        $drawRight(14.5, $w - 48, 66, $ink, $title, true);
        $drawRight(10, $w - 48, 86, $slate, $docNumber, true);
        $drawRight(9, $w - 48, 102, $muted, $subtitle, false);

        $rect(48, 120, $w - 48, 122, $green);

        $productName = $work?->productionRequest?->item?->name ?? 'Area Produksi';
        $sub1 = $recipientSub1 ?? ($work ? 'SPK: '.$work->number.' · '.$work->quantity.' pcs' : '');
        $sub2 = $recipientSub2 ?? mb_strimwidth($productName, 0, 56, '...');
        $y = 152;
        $draw(8.5, 48, $y, $muted, 'PENERIMA PRODUKSI', true);
        $draw(11.5, 48, $y + 20, $ink, mb_strimwidth($receiverName, 0, 42, '...'), true);
        $draw(9.2, 48, $y + 39, $slate, $sub1, false);
        $draw(9.2, 48, $y + 56, $slate, $sub2, false);

        $drawRight(8.5, $w - 48, $y, $muted, 'PENYERAH GUDANG', true);
        $drawRight(11.5, $w - 48, $y + 20, $ink, $issuerName, true);
        $drawRight(9.2, $w - 48, $y + 39, $slate, now()->format('d/m/Y H:i').' WIB', false);
        $drawRight(9.2, $w - 48, $y + 56, $slate, 'Gudang Bahan Baku -> Meja Produksi', false);

        // Table header
        $rect(48, $ty, $w - 48, $ty + 34, $sage);
        $hline(48, $ty + 34, $w - 48, $headLine);
        $draw(9, 62, $ty + 21, $ink, 'BAHAN BAKU', true);
        $drawRight(9, 556, $ty + 21, $ink, 'KELUAR', true);
        $drawRight(9, 686, $ty + 21, $ink, 'DITERIMA', true);
        $drawRight(9, 816, $ty + 21, $ink, 'TRANSIT', true);

        $ry = $ty + 34;
        foreach ($lines as $item) {
            $unit = trim((string) ($item['unit'] ?? 'pcs')) ?: 'pcs';
            $rect(48, $ry, $w - 48, $ry + $rowH, $white);
            $hline(48, $ry + $rowH, $w - 48, $line);

            $draw(10.5, 62, $ry + 24, $ink, mb_strimwidth((string) $item['name'], 0, 52, '...'), true);
            $subParts = array_filter([! empty($item['code']) ? 'Kode: '.$item['code'] : null, 'Satuan: '.$unit]);
            $draw(8.8, 62, $ry + 42, $muted, implode(' · ', $subParts), false);

            $drawRight(10.5, 556, $ry + 30, $ink, Format::qty((float) $item['issued']).' '.$unit, true);
            $drawRight(10.5, 686, $ry + 30, $green, Format::qty((float) $item['received']).' '.$unit, true);
            $drawRight(10.5, 816, $ry + 30, $slate, Format::qty((float) $item['transit']).' '.$unit, false);

            $ry += $rowH;
        }

        // Summary row
        $rect(48, $ry, $w - 48, $ry + 34, $sage);
        $hline(48, $ry + 34, $w - 48, $headLine);
        $draw(9.5, 62, $ry + 21, $ink, 'Total · '.count($lines).' jenis bahan baku', true);
        $drawRight(9.5, 816, $ry + 21, $green, 'Terverifikasi dua pihak', true);
        $ry += 34;

        $ny = $ry + 18;
        $rect(48, $ny, $w - 48, $ny + 34, $noteBg);
        $rect(48, $ny, 51, $ny + 34, $green);
        $draw(9.2, 64, $ny + 21, $slate, 'Fisik bahan baku telah diperiksa dan diserahterimakan antara Gudang dan Produksi.', false);

        // Two signed signature blocks (Penyerah Gudang & Penerima Produksi)
        $sy = $ny + 56;
        $sigBlocks = [
            ['Penyerah Gudang', $issuerName],
            ['Penerima Produksi', $receiverName],
        ];
        $colW = (int) (($w - 96) / 2);
        foreach ($sigBlocks as $idx => [$role, $name]) {
            $bx = 48 + $idx * $colW;
            $bw = ($idx === 1) ? ($w - 48 - $bx) : $colW;
            $rect($bx, $sy, $bx + $bw, $sy + 28, $sage);
            $box($bx, $sy, $bx + $bw, $sy + 28, $line);
            $box($bx, $sy + 28, $bx + $bw, $sy + 128, $line);
            $draw(9.2, $bx + 14, $sy + 18, $ink, $role, true);

            imagesetthickness($img, $scale);
            $sx = $bx + (int) (($bw - 110) / 2);
            $pts = $idx === 0
                ? [[$sx, $sy + 72], [$sx + 18, $sy + 48], [$sx + 34, $sy + 74], [$sx + 56, $sy + 52], [$sx + 78, $sy + 68], [$sx + 106, $sy + 56]]
                : [[$sx, $sy + 68], [$sx + 20, $sy + 46], [$sx + 40, $sy + 72], [$sx + 62, $sy + 50], [$sx + 84, $sy + 70], [$sx + 108, $sy + 52]];
            for ($i = 0; $i < count($pts) - 1; $i++) {
                imageline($img, $pts[$i][0] * $scale, $pts[$i][1] * $scale, $pts[$i + 1][0] * $scale, $pts[$i + 1][1] * $scale, $inkSig);
            }
            imagesetthickness($img, 1);
            $draw(7.8, $bx + 14, $sy + 94, $muted, '(tanda tangan fiktif)', false);
            $hline($bx + 14, $sy + 101, $bx + $bw - 14, $headLine);
            $draw(9.2, $bx + 14, $sy + 118, $ink, mb_strimwidth($name, 0, 34, '...'), true);
        }

        if ($hasTtf) {
            imagettftext($img, 36 * $scale, 19, 200 * $scale, (int) ($h * 0.65) * $scale, $watermark, $fontBold, 'CONTOH - SIMULASI');
        }

        $fy = $h - 54;
        $hline(48, $fy, $w - 48, $line);
        $draw(9, 48, $fy + 21, $muted, 'Dokumen simulasi untuk pengujian.', false);
        $drawRight(9, $w - 48, $fy + 21, $muted, $companyName.' · ISCP', false);

        ob_start();
        imagepng($img, null, 3);
        $binary = (string) ob_get_clean();
        imagedestroy($img);

        return $binary;
    }
}
