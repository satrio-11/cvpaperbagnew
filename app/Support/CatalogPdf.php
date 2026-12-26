<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;

class CatalogPdf
{
    public static function render(Collection $items): string
    {
        $disk = Storage::disk('local');
        $illustrations = [];
        $products = $items->map(function ($item) use ($disk, &$illustrations) {
            $photo = $item->photo_path ? $disk->get($item->photo_path) : null;
            $color = $item->color;
            $category = $item->category ?? 'Tas Kertas';
            $key = $color.'|'.$category;
            $illustrations[$key] ??= self::dataImage('svg+xml', Blade::render('<x-bag :color="$color" :category="$category" />', compact('color', 'category')));
            $image = $photo ? self::dataImage(str_ends_with($item->photo_path, '.png') ? 'png' : 'jpeg', $photo) : $illustrations[$key];

            return ['item' => $item, 'image' => $image, 'illustrated' => ! $photo];
        });
        $company = Settings::get('company_name', 'CV Paperbag Abadi');
        $address = Settings::get('company_address', '');
        $longDescriptions = $items->contains(fn ($item) => mb_strlen($item->name) > 44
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
