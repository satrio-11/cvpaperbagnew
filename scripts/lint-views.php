<?php

use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$bad = [];
$count = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $file) {
    if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
        continue;
    }
    $compiled = app('blade.compiler')->compileString(file_get_contents($file->getPathname()));
    $temp = tempnam(storage_path('framework/views'), 'lint');
    file_put_contents($temp, $compiled);
    exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($temp).' 2>&1', $out, $code);
    unlink($temp);
    $count++;
    if ($code !== 0) {
        $bad[] = ['view' => $file->getPathname(), 'errors' => $out];
    }$out = [];
}
echo json_encode(['views' => $count, 'failures' => $bad], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($bad ? 1 : 0);
