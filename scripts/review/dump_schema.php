<?php

/*
 * Dumps the live schema (tables, columns, foreign keys, indexes) and the seeded roles and
 * permissions of the database Laravel is pointed at, as JSON to the path in $OUT.
 * Run through tinker by scripts/review/generate_review.py against a freshly migrated SQLite file.
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$tables = [];
foreach (Schema::getTables() as $table) {
    $name = $table['name'];
    if (str_starts_with($name, 'sqlite_')) {
        continue;
    }
    $tables[$name] = [
        // array_values: a list with gaps would otherwise encode as a JSON object.
        'columns' => array_values(Schema::getColumns($name)),
        'foreign' => array_values(Schema::getForeignKeys($name)),
        'indexes' => array_values(Schema::getIndexes($name)),
    ];
}

$roles = [];
foreach (DB::table('roles')->orderBy('id')->get() as $role) {
    $roles[$role->name] = DB::table('role_has_permissions')
        ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
        ->where('role_has_permissions.role_id', $role->id)
        ->orderBy('permissions.id')
        ->pluck('permissions.name')
        ->all();
}

file_put_contents(getenv('OUT'), json_encode([
    'tables' => $tables,
    'permissions' => DB::table('permissions')->orderBy('id')->pluck('name')->all(),
    'roles' => $roles,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
