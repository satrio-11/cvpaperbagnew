<?php

namespace App\Console\Commands;

use App\Models\Item;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class FetchProductPhotos extends Command
{
    protected $signature = 'app:fetch-product-photos {--limit=0 : Batasi jumlah unduhan dalam satu kali eksekusi}';

    protected $description = 'Unduh dan perkecil foto produk dari URL sumber TasKainMurah.com ke penyimpanan privat';

    public function handle(): int
    {
        $path = base_path('docs/data/taskainmurah-dody-catalog.json');
        if (! is_file($path)) {
            $this->error('Dataset JSON tidak ditemukan.');

            return self::FAILURE;
        }

        $data = json_decode((string) file_get_contents($path), true);
        $products = collect($data['products'] ?? [])->filter(fn ($p) => ! empty($p['image_url']));
        $limit = (int) $this->option('limit');
        $downloaded = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($products as $p) {
            if ($limit > 0 && $downloaded >= $limit) {
                break;
            }
            $item = Item::where('code', $p['suggested_code'])->where('kind', 'product')->first();
            if (! $item) {
                $skipped++;

                continue;
            }
            if ($item->photo_path && Storage::disk('local')->exists($item->photo_path)) {
                $skipped++;

                continue;
            }

            try {
                $resp = Http::timeout(12)->withHeaders(['User-Agent' => 'PaperbagAbadi-ISCP/1.0'])->get($p['image_url']);
                if (! $resp->successful()) {
                    $failed++;

                    continue;
                }
                $bytes = $resp->body();
                $resized = $this->resizeJpeg($bytes);
                if (! $resized) {
                    $failed++;

                    continue;
                }

                $storagePath = 'product-photos/tkm-'.$item->id.'.jpg';
                Storage::disk('local')->put($storagePath, $resized);
                $item->update(['photo_path' => $storagePath]);
                $downloaded++;
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $this->info("Foto diunduh: $downloaded · Dilewati: $skipped · Gagal/offline: $failed");

        return self::SUCCESS;
    }

    private function resizeJpeg(string $bytes): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return $bytes;
        }
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $max = 1600;
        if ($w > $max || $h > $max) {
            $scale = min($max / $w, $max / $h);
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            $dst = imagecreatetruecolor($nw, $nh);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($src);
            $src = $dst;
        }
        ob_start();
        imagejpeg($src, null, 85);
        $out = ob_get_clean();
        imagedestroy($src);

        return $out ?: null;
    }
}
