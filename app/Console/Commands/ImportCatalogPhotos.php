<?php

namespace App\Console\Commands;

use App\Models\AuditEvent;
use App\Models\Item;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class ImportCatalogPhotos extends Command
{
    protected $signature = 'catalog:photos {--apply : Unduh foto katalog yang diizinkan ke storage lokal} {--actor= : ID Admin Sistem} {--limit=12 : Maksimal foto; 1-109}';

    protected $description = 'Pratinjau/unduh foto publik katalog tanpa hotlink runtime; tidak mengganti foto internal';

    public function handle(): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 109]]);
        if (! $limit) {
            $this->error('Batas foto harus 1 sampai 109.');

            return self::FAILURE;
        }
        $items = Item::whereNotNull('catalog_source_id')->whereNull('photo_path')->orderBy('id')->limit($limit)->get();
        if (! $this->option('apply')) {
            $this->info($items->count().' kandidat foto; DRY RUN, tidak mengakses jaringan. Gunakan --apply untuk foto yang diizinkan perusahaan.');

            return self::SUCCESS;
        }
        $actor = User::where('active', true)->where('role', 'admin')->find($this->option('actor'));
        if (! $actor) {
            $this->error('Gunakan --actor=ID Admin Sistem aktif.');

            return self::FAILURE;
        }
        $saved = 0;
        $failed = 0;
        $placeholders = 0;
        foreach ($items as $item) {
            $url = $item->catalog_metadata['image_url'] ?? '';
            if (str_contains($url, 'woocommerce-placeholder')) {
                $placeholders++;

                continue;
            }
            if (! preg_match('~^https://taskainmurah\.com/wp-content/uploads/[^?#]+\.(?:jpg|jpeg|png)$~i', $url)) {
                $this->warn($item->code.': URL di luar direktori gambar sumber yang diizinkan.');
                $failed++;

                continue;
            }
            try {
                $response = Http::timeout(20)->withOptions(['allow_redirects' => false])->get($url)->throw();
                $bytes = $response->body();
                $info = @getimagesizefromstring($bytes);
                if ($response->status() !== 200 || strlen($bytes) > 5 * 1024 * 1024 || ! $info || ! in_array($info['mime'], ['image/jpeg', 'image/png'], true)) {
                    throw new \RuntimeException('File bukan gambar JPG/PNG valid maksimal 5 MB.');
                }
                $path = 'catalog-photos/'.$item->id.'-'.hash('sha256', $bytes).($info['mime'] === 'image/png' ? '.png' : '.jpg');
                if (! Storage::disk('local')->put($path, $bytes)) {
                    throw new \RuntimeException('Foto gagal disimpan.');
                }
                // A manually uploaded image takes precedence even if changed during download.
                if (! Item::whereKey($item->id)->whereNull('photo_path')->update(['photo_path' => $path])) {
                    Storage::disk('local')->delete($path);

                    continue;
                }
                AuditEvent::create(['subject_type' => 'item', 'subject_id' => $item->id, 'action' => 'Foto katalog sumber disimpan lokal',
                    'data' => ['source_url' => $url], 'user_id' => $actor->id]);
                $saved++;
            } catch (\Throwable $e) {
                $failed++;
                $this->warn($item->code.': '.$e->getMessage());
            }
        }
        $this->info('Foto tersimpan: '.$saved.'; placeholder sumber: '.$placeholders.'; gagal: '.$failed.'. Foto tidak mengubah stok atau harga.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
