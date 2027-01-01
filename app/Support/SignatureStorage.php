<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SignatureStorage
{
    public static function storeBase64Png(?string $dataUrl, string $directory): ?string
    {
        $trimmed = trim((string) $dataUrl);
        if ($trimmed === '') {
            return null;
        }
        if (! preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/=\r\n]+)$/i', $trimmed, $match)) {
            throw ValidationException::withMessages(['signature_data' => 'Format tanda tangan digital harus berupa gambar PNG yang valid.']);
        }
        $binary = base64_decode(str_replace(["\r", "\n", ' '], '', $match[1]), true);
        if ($binary === false || strlen($binary) === 0 || strlen($binary) > 2 * 1024 * 1024) {
            throw ValidationException::withMessages(['signature_data' => 'Ukuran tanda tangan melebihi batas atau rusak.']);
        }
        $info = @getimagesizefromstring($binary);
        if (! $info || ($info[2] ?? null) !== IMAGETYPE_PNG) {
            throw ValidationException::withMessages(['signature_data' => 'Isi berkas tanda tangan digital tidak valid.']);
        }
        $path = trim($directory, '/').'/'.Str::uuid().'.png';
        if (! Storage::disk('local')->put($path, $binary)) {
            throw ValidationException::withMessages(['signature_data' => 'Gagal menyimpan tanda tangan digital.']);
        }

        return $path;
    }

    public static function dataUri(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            return null;
        }
        $mime = $disk->mimeType($path);
        if (! in_array($mime, ['image/png', 'image/jpeg'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($disk->get($path));
    }

    public static function generateHandwrittenPng(string $label = 'Paraf'): string
    {
        $w = 360;
        $h = 110;
        $img = imagecreatetruecolor($w, $h);
        imagesavealpha($img, true);
        $trans = imagecolorallocatealpha($img, 255, 255, 255, 127);
        imagefill($img, 0, 0, $trans);
        $ink = imagecolorallocate($img, 24, 42, 66);
        $accent = imagecolorallocate($img, 36, 84, 67);
        imagesetthickness($img, 3);

        $seed = crc32($label);
        $prevX = 48;
        $prevY = 64;
        for ($i = 0; $i < 8; $i++) {
            $nextX = 68 + $i * 32 + (($seed >> ($i % 5)) & 7);
            $nextY = ($i % 2 === 0 ? 32 : 76) + (($seed >> (($i + 2) % 7)) & 9);
            imageline($img, $prevX, $prevY, $nextX, $nextY, $ink);
            $prevX = $nextX;
            $prevY = $nextY;
        }
        imagesetthickness($img, 2);
        imageline($img, 42, 88, 305, 84, $accent);
        imagestring($img, 2, 46, 92, iconv('UTF-8', 'ASCII//TRANSLIT', mb_substr($label, 0, 28)), $ink);

        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }
}
