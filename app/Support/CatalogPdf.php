<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class CatalogPdf
{
    public static function render(Collection $items): string
    {
        $disk = Storage::disk('local');
        $products = $items->map(function ($item) use ($disk) {
            $photo = $item->photo_path ? $disk->get($item->photo_path) : null;
            $image = $photo ? self::dataImage(str_ends_with($item->photo_path, '.png') ? 'png' : 'jpeg', $photo) : null;

            return ['item' => $item, 'image' => $image];
        });
        $company = Settings::get('company_name', 'CV Paperbag Abadi');
        $address = Settings::get('company_address', '');
        $longDescriptions = $items->contains(fn ($item) => mb_strlen($item->name) > 68
            || mb_strlen($item->material ?? '') > 38 || mb_strlen($item->dimensions ?? '') > 38);
        $perPage = $longDescriptions || mb_strlen($address) > 150 || mb_strlen($company) > 48 ? 2 : 4;
        $html = view('documents.catalog', ['pages' => $products->chunk($perPage), 'company' => $company,
            'address' => $address, 'logo' => self::dataImage('svg+xml', file_get_contents(public_path('favicon.svg')))])->render();
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']));
        $pdf->setPaper('A4');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }

    private static function dataImage(string $format, string $contents): string
    {
        return 'data:image/'.$format.';base64,'.base64_encode($contents);
    }
}
