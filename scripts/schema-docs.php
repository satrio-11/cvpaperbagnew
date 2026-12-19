<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$technical = ['migrations', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'cache', 'cache_locks', 'password_reset_tokens'];
$tables = DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
$schema = [];
$mermaid = "erDiagram\n";
foreach ($tables as $t) {
    if (in_array($t->name, $technical)) {
        continue;
    }$columns = DB::select('PRAGMA table_info("'.$t->name.'")');
    $fks = DB::select('PRAGMA foreign_key_list("'.$t->name.'")');
    $indexes = [];
    foreach (DB::select('PRAGMA index_list("'.$t->name.'")') as $index) {
        $indexes[] = ['name' => $index->name, 'unique' => (bool) $index->unique, 'columns' => array_column(DB::select('PRAGMA index_info("'.$index->name.'")'), 'name')];
    }$schema[$t->name] = ['columns' => $columns, 'foreign_keys' => $fks, 'indexes' => $indexes];
    $mermaid .= '    '.$t->name." {\n";
    foreach ($columns as $c) {
        $type = preg_replace('/[^a-zA-Z0-9_]/', '_', strtolower($c->type));
        $key = $c->pk ? ' PK' : (in_array($c->name, array_column($fks, 'from')) ? ' FK' : '');
        $mermaid .= '        '.($type ?: 'text').' '.$c->name.$key."\n";
    }$mermaid .= "    }\n";
}
foreach ($schema as $table => $definition) {
    foreach ($definition['foreign_keys'] as $fk) {
        if (! isset($schema[$fk->table])) {
            continue;
        }$column = collect($definition['columns'])->firstWhere('name', $fk->from);
        $unique = collect($definition['indexes'])->contains(fn ($i) => $i['unique'] && $i['columns'] === [$fk->from]);
        $mermaid .= '    '.$fk->table.($column->notnull ? ' ||' : ' |o').'--'.($unique ? 'o|' : 'o{').' '.$table.' : "'.$fk->from.'"'."\n";
    }
}
if (! is_dir(base_path('docs'))) {
    mkdir(base_path('docs'));
}file_put_contents(base_path('docs/schema-aktual.json'), json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
file_put_contents(base_path('docs/ERD-detail.mmd'), $mermaid);
echo 'Schema '.count($schema).' tabel bisnis/otorisasi ditulis ke docs.'.PHP_EOL;
