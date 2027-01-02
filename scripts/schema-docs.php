<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$technical = ['migrations', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'cache', 'cache_locks', 'password_reset_tokens'];
$driver = DB::getDriverName();
$schema = [];
$mermaid = "erDiagram\n";

if ($driver === 'sqlite') {
    $tables = DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
    foreach ($tables as $t) {
        if (in_array($t->name, $technical, true)) {
            continue;
        }
        $columns = DB::select('PRAGMA table_info("'.$t->name.'")');
        $fks = DB::select('PRAGMA foreign_key_list("'.$t->name.'")');
        $indexes = [];
        foreach (DB::select('PRAGMA index_list("'.$t->name.'")') as $index) {
            $indexes[] = ['name' => $index->name, 'unique' => (bool) $index->unique, 'columns' => array_column(DB::select('PRAGMA index_info("'.$index->name.'")'), 'name')];
        }
        $schema[$t->name] = ['columns' => $columns, 'foreign_keys' => $fks, 'indexes' => $indexes];
    }
} else {
    $dbName = DB::getDatabaseName();
    $tables = DB::select(
        'SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = \'BASE TABLE\' ORDER BY TABLE_NAME',
        [$dbName]
    );
    foreach ($tables as $t) {
        if (in_array($t->name, $technical, true)) {
            continue;
        }
        $rawCols = DB::select(
            'SELECT ORDINAL_POSITION, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$dbName, $t->name]
        );
        $columns = array_map(fn ($c, $idx) => (object) [
            'cid' => $idx,
            'name' => $c->COLUMN_NAME,
            'type' => $c->COLUMN_TYPE,
            'notnull' => $c->IS_NULLABLE === 'NO' ? 1 : 0,
            'dflt_value' => $c->COLUMN_DEFAULT,
            'pk' => $c->COLUMN_KEY === 'PRI' ? 1 : 0,
        ], $rawCols, array_keys($rawCols));

        $rawFks = DB::select(
            'SELECT k.CONSTRAINT_NAME, k.ORDINAL_POSITION, k.REFERENCED_TABLE_NAME, k.COLUMN_NAME, k.REFERENCED_COLUMN_NAME, r.UPDATE_RULE, r.DELETE_RULE
             FROM information_schema.KEY_COLUMN_USAGE k
             JOIN information_schema.REFERENTIAL_CONSTRAINTS r
               ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
             WHERE k.TABLE_SCHEMA = ? AND k.TABLE_NAME = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL
             ORDER BY k.CONSTRAINT_NAME, k.ORDINAL_POSITION',
            [$dbName, $t->name]
        );
        $fks = array_map(fn ($fk, $idx) => (object) [
            'id' => $idx,
            'seq' => max(0, ((int) $fk->ORDINAL_POSITION) - 1),
            'table' => $fk->REFERENCED_TABLE_NAME,
            'from' => $fk->COLUMN_NAME,
            'to' => $fk->REFERENCED_COLUMN_NAME,
            'on_update' => $fk->UPDATE_RULE,
            'on_delete' => $fk->DELETE_RULE,
            'constraint' => $fk->CONSTRAINT_NAME,
        ], $rawFks, array_keys($rawFks));

        $rawIndexes = DB::select(
            'SELECT INDEX_NAME, NON_UNIQUE, COLUMN_NAME, SEQ_IN_INDEX FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME <> \'PRIMARY\' ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [$dbName, $t->name]
        );
        $idxGroups = [];
        foreach ($rawIndexes as $ix) {
            $idxGroups[$ix->INDEX_NAME]['name'] = $ix->INDEX_NAME;
            $idxGroups[$ix->INDEX_NAME]['unique'] = ((int) $ix->NON_UNIQUE) === 0;
            $idxGroups[$ix->INDEX_NAME]['columns'][] = $ix->COLUMN_NAME;
        }
        $indexes = array_values($idxGroups);
        $schema[$t->name] = ['columns' => $columns, 'foreign_keys' => $fks, 'indexes' => $indexes];
    }
}

foreach ($schema as $tableName => $def) {
    $mermaid .= '    '.$tableName." {\n";
    foreach ($def['columns'] as $c) {
        $type = preg_replace('/[^a-zA-Z0-9_]/', '_', strtolower((string) $c->type));
        $key = $c->pk ? ' PK' : (in_array($c->name, array_column($def['foreign_keys'], 'from'), true) ? ' FK' : '');
        $mermaid .= '        '.($type ?: 'text').' '.$c->name.$key."\n";
    }
    $mermaid .= "    }\n";
}

foreach ($schema as $table => $definition) {
    foreach ($definition['foreign_keys'] as $fk) {
        if (! isset($schema[$fk->table])) {
            continue;
        }
        $column = collect($definition['columns'])->firstWhere('name', $fk->from);
        $unique = collect($definition['indexes'])->contains(fn ($i) => $i['unique'] && $i['columns'] === [$fk->from]);
        $mermaid .= '    '.$fk->table.($column->notnull ? ' ||' : ' |o').'--'.($unique ? 'o|' : 'o{').' '.$table.' : "'.$fk->from.'"'."\n";
    }
}

foreach (['docs/data', 'docs/diagram'] as $folder) {
    if (! is_dir(base_path($folder))) {
        mkdir(base_path($folder), 0755, true);
    }
}
file_put_contents(base_path('docs/data/schema-aktual.json'), json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
file_put_contents(base_path('docs/diagram/ERD-detail.mmd'), $mermaid);
echo 'Schema '.count($schema).' tabel bisnis/otorisasi ditulis ke docs (driver: '.$driver.').'.PHP_EOL;
