<?php

namespace App\Console\Commands;

use App\Models\Item;
use Illuminate\Console\Command;
use RuntimeException;

class PreviewCatalogImport extends Command
{
    protected $signature = 'catalog:preview {file : Lokasi snapshot CSV} {--json : Tampilkan rincian dan ringkasan JSON}';

    protected $description = 'Tinjau katalog sumber dan konflik dengan master sebelum impor';

    public function handle(): int
    {
        try {
            $rows = $this->readSnapshot($this->argument('file'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $master = Item::query()->where('kind', 'product')->get(['id', 'code', 'name', 'price'])
            ->groupBy(fn (Item $item) => $this->normalizeName($item->name));
        $names = collect($rows)->where('fokus_paperbag', '1')->countBy(fn (array $row) => $this->normalizeName($row['nama_sumber']));

        $report = collect($rows)->map(function (array $row) use ($master, $names) {
            $name = $this->normalizeName($row['nama_sumber']);
            $matches = $master->get($name, collect());
            $status = match (true) {
                $row['fokus_paperbag'] !== '1' => 'di_luar_fokus',
                $row['grup_mirip'] !== '' || ($names[$name] ?? 0) > 1 => 'cek_duplikat',
                $row['harga_web_idr'] === '' => 'tanpa_harga',
                default => 'kandidat',
            };

            return [
                'id_baris' => $row['id_baris'],
                'nama_sumber' => $row['nama_sumber'],
                'kategori_sumber' => $row['kategori_sumber'],
                'custom_di_sumber' => $row['custom_di_sumber'] === '1',
                'harga_web_idr' => $row['harga_web_idr'] === '' ? null : (int) $row['harga_web_idr'],
                'dimensi_web_cm' => $row['dimensi_web_cm'] ?: null,
                'berat_web_g' => $row['berat_web_g'] ?: null,
                'grup_mirip' => $row['grup_mirip'] ?: null,
                'url_produk' => $row['url_produk'],
                'tanggal_akses' => $row['tanggal_akses'],
                'tinjauan' => $status,
                'master_nama_sama' => $status === 'di_luar_fokus' ? [] : $matches->map->only(['id', 'code', 'name', 'price'])->values()->all(),
            ];
        });
        $summary = [
            'total' => $report->count(),
            'kandidat' => $report->where('tinjauan', 'kandidat')->count(),
            'cek_duplikat' => $report->where('tinjauan', 'cek_duplikat')->count(),
            'tanpa_harga' => $report->where('tinjauan', 'tanpa_harga')->count(),
            'di_luar_fokus' => $report->where('tinjauan', 'di_luar_fokus')->count(),
            'nama_sama_di_master' => $report->filter(fn (array $row) => $row['master_nama_sama'] !== [])->count(),
        ];

        if ($this->option('json')) {
            $this->line(json_encode(['ringkasan' => $summary, 'baris' => $report], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } else {
            $this->table(['Pemeriksaan', 'Jumlah'], collect($summary)->map(fn ($count, $name) => [$name, $count])->values()->all());
            $this->line('Pratinjau selesai. Tidak ada transaksi persediaan atau perubahan master.');
        }

        return self::SUCCESS;
    }

    private function readSnapshot(string $filename): array
    {
        if (! is_file($filename) || ! is_readable($filename)) {
            throw new RuntimeException('Berkas CSV tidak dapat dibaca.');
        }
        $stream = fopen($filename, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Berkas CSV gagal dibuka.');
        }

        $required = ['id_baris', 'nama_sumber', 'kategori_sumber', 'fokus_paperbag', 'custom_di_sumber', 'harga_web_idr',
            'dimensi_web_cm', 'berat_web_g', 'grup_mirip', 'url_produk', 'tanggal_akses'];
        $rows = [];
        try {
            $headers = fgetcsv($stream, escape: '');
            if ($headers === false) {
                throw new RuntimeException('Berkas CSV kosong.');
            }
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
            if (array_diff($required, $headers) || count(array_unique($headers)) !== count($headers)) {
                throw new RuntimeException('Kolom snapshot tidak lengkap atau memiliki nama ganda.');
            }
            for ($line = 2; ($fields = fgetcsv($stream, escape: '')) !== false; $line++) {
                if ($fields === [null]) {
                    continue;
                }
                if (count($fields) !== count($headers)) {
                    throw new RuntimeException('Jumlah kolom tidak sesuai pada baris '.$line.'.');
                }
                $row = array_map(trim(...), array_combine($headers, $fields));
                $url = $row['url_produk'];
                if (! preg_match('~^https://taskainmurah\.com/product/[^/?#]+/?$~D', $url)
                    || $row['nama_sumber'] === '' || ! in_array($row['fokus_paperbag'], ['0', '1'], true)
                    || ($row['harga_web_idr'] !== '' && ! ctype_digit($row['harga_web_idr']))) {
                    throw new RuntimeException('URL, nama, penanda fokus, atau harga referensi tidak valid pada baris '.$line.'.');
                }
                $key = rtrim($url, '/');
                if (isset($rows[$key])) {
                    throw new RuntimeException('URL sumber berulang pada baris '.$line.'.');
                }
                $rows[$key] = $row;
            }
        } finally {
            fclose($stream);
        }

        return array_values($rows);
    }

    private function normalizeName(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }
}
