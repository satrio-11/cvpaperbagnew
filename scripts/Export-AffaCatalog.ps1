param(
    [string]$OutputDirectory = (Join-Path $PSScriptRoot '..\docs\katalog')
)

$ErrorActionPreference = 'Stop'
$source = 'https://taskainmurah.com/produk-kami/'
$rows = [System.Collections.Generic.List[object]]::new()
$pages = [System.Collections.Generic.List[object]]::new()
$seen = @{}
$advertisedTotal = $null

function ConvertTo-PlainText([string]$Html) {
    return [System.Net.WebUtility]::HtmlDecode(([regex]::Replace($Html, '<[^>]+>', ' '))).Trim()
}

# Only public catalog GET requests. No application/database writes or image downloads.
for ($page = 1; $page -le 6; $page++) {
    $url = if ($page -eq 1) { $source } else { $source + '?product-page=' + $page }
    $response = Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 45
    $html = $response.Content
    $count = [regex]::Match($html, 'Showing\s+(\d+)[\s\S]{0,15}?(\d+)\s+of\s+(\d+)\s+results')
    if (-not $count.Success) { throw "Cannot verify pagination: $url" }
    $total = [int]$count.Groups[3].Value
    if ($null -eq $advertisedTotal) { $advertisedTotal = $total }
    if ($advertisedTotal -ne $total) { throw 'Catalog total changed during export; retry.' }
    $entries = [regex]::Matches($html, '<li\s+class="[^"]*\bproduct\b[^"]*"[\s\S]*?</li>')
    $expected = [int]$count.Groups[2].Value - [int]$count.Groups[1].Value + 1
    if ($entries.Count -ne $expected) { throw "Product count mismatch: $url" }
    foreach ($entry in $entries) {
        $block = $entry.Value
        $link = [regex]::Match($block, '<a\s+href="(https://taskainmurah\.com/product/[^"?#]+/)"')
        $title = [regex]::Match($block, '<h2\b[^>]*>([\s\S]*?)</h2>')
        if (-not $link.Success -or -not $title.Success) { throw "Missing product URL/title: $url" }
        $productUrl = $link.Groups[1].Value
        if ($seen.ContainsKey($productUrl)) { throw "Repeated product URL: $productUrl" }
        $seen[$productUrl] = $true
        $price = [regex]::Match($block, '<bdi>([\s\S]*?)</bdi>')
        $priceText = if ($price.Success) { ConvertTo-PlainText $price.Groups[1].Value } else { $null }
        $priceNumber = if ($priceText) { [long]([regex]::Replace($priceText, '[^0-9]', '')) } else { $null }
        $image = [regex]::Match($block, '<img\b[^>]*\ssrc="([^"]+)"')
        $categories = @([regex]::Matches($block, '\bproduct_cat-([^\s"]+)') | ForEach-Object { $_.Groups[1].Value } | Sort-Object -Unique)
        $name = ConvertTo-PlainText $title.Groups[1].Value
        $rows.Add([pscustomobject][ordered]@{
            source_url = $productUrl
            source_listing_url = $url
            source_product_id = [regex]::Match($block, '\bpost-(\d+)\b').Groups[1].Value
            name = $name
            category_slugs = $categories
            listed_price_idr = $priceNumber
            listed_price_text = $priceText
            price_verification = 'unverified_public_reference'
            image_url = if ($image.Success) { [System.Net.WebUtility]::HtmlDecode($image.Groups[1].Value) } else { $null }
            image_kind = if ($image.Value -match 'woocommerce-placeholder') { 'source_placeholder' } else { 'product_photo_unverified' }
            public_availability_label = if ($block -match '\binstock\b') { 'instock' } elseif ($block -match '\boutofstock\b') { 'outofstock' } else { 'unknown' }
            warehouse_quantity = $null
            warehouse_quantity_verification = 'requires_physical_count'
            internal_sku = $null
            unit = $null
            dimensions = $null
            material = $null
            bom = $null
            data_gaps = @('internal_sku', 'unit', 'dimensions', 'material', 'bom', 'physical_stock', 'approved_price')
        })
    }
    $pages.Add([pscustomobject]@{ url = $url; http_status = [int]$response.StatusCode; count = $entries.Count })
    Start-Sleep -Milliseconds 350
}
if ($rows.Count -ne $advertisedTotal) { throw 'Incomplete catalog: pagination may have changed. No snapshot written.' }
$nameGroups = @($rows | Group-Object { $_.name.ToLowerInvariant() } | Where-Object Count -gt 1 | ForEach-Object {
    [pscustomobject]@{ normalized_name = $_.Name; urls = @($_.Group.source_url) }
})
$snapshot = [ordered]@{
    schema_version = 1
    captured_at = [DateTimeOffset]::Now.ToString('o')
    source = $source
    scope = 'Public listing metadata only; not an inventory import or verified operational master.'
    advertised_total = $advertisedTotal
    extracted_count = $rows.Count
    unique_source_urls = $seen.Count
    missing_public_price = @($rows | Where-Object { $null -eq $_.listed_price_idr }).Count
    missing_image_url = @($rows | Where-Object { -not $_.image_url }).Count
    placeholder_image_count = @($rows | Where-Object { $_.image_kind -eq 'source_placeholder' }).Count
    candidate_product_image_count = @($rows | Where-Object { $_.image_kind -eq 'product_photo_unverified' }).Count
    pages = $pages.ToArray()
    duplicate_name_candidates = $nameGroups
    products = $rows.ToArray()
}
New-Item -ItemType Directory -Path $OutputDirectory -Force | Out-Null
$jsonPath = Join-Path $OutputDirectory 'taskainmurah-catalog.snapshot.json'
$csvPath = Join-Path $OutputDirectory 'taskainmurah-catalog.snapshot.csv'
$snapshot | ConvertTo-Json -Depth 12 | Set-Content -LiteralPath $jsonPath -Encoding UTF8
$rows | Select-Object source_url, source_listing_url, source_product_id, name,
    @{Name='category_slugs'; Expression={$_.category_slugs -join '|'}},
    listed_price_idr, listed_price_text, price_verification, image_url, image_kind, public_availability_label,
    warehouse_quantity, warehouse_quantity_verification, internal_sku, unit, dimensions, material, bom |
    Export-Csv -LiteralPath $csvPath -NoTypeInformation -Encoding UTF8
Write-Output ([pscustomobject]$snapshot | Select-Object captured_at, extracted_count, unique_source_urls, missing_public_price, missing_image_url | ConvertTo-Json)
Write-Output "Snapshot files: $jsonPath ; $csvPath"
