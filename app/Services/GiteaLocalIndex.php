<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GiteaLocalIndex
{
    private const TABLE = 'gitea_index_snapshots';

    /** @return array{repositories: array, updated_at: string}|null */
    public function read(string $token): ?array
    {
        if (! $this->available()) {
            return null;
        }

        $row = DB::table(self::TABLE)->where('token_hash', hash('sha256', $token))->first();
        if ($row === null) {
            return null;
        }

        return [
            'repositories' => json_decode($row->repositories, true, flags: JSON_THROW_ON_ERROR),
            'updated_at' => Carbon::parse($row->updated_at)->toIso8601String(),
        ];
    }

    /** @return array{repositories: array, updated_at: string}|null */
    public function store(string $token, array $repositories): ?array
    {
        if (! $this->available()) {
            return null;
        }

        DB::table(self::TABLE)->upsert([[
            'token_hash' => hash('sha256', $token),
            'repositories' => json_encode($repositories, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]], ['token_hash'], ['repositories', 'updated_at']);

        return $this->read($token);
    }

    private function available(): bool
    {
        if (! app()->isLocal() || config('database.default') !== 'sqlite') {
            return false;
        }

        $database = (string) config('database.connections.sqlite.database');

        return ($database === ':memory:' || is_file($database)) && Schema::hasTable(self::TABLE);
    }
}
