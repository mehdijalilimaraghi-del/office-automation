<?php

declare(strict_types=1);

namespace App\Shared\Support;

use Illuminate\Support\Facades\Schema;

final class RequestSchema
{
    public static function hasTable(string $table): bool
    {
        return RequestMemo::remember('schema:table:'.$table, fn () => Schema::hasTable($table));
    }

    public static function hasColumn(string $table, string $column): bool
    {
        return RequestMemo::remember('schema:column:'.$table.':'.$column, fn () => Schema::hasColumn($table, $column));
    }
}
