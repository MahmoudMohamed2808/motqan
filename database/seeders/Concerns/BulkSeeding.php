<?php

namespace Database\Seeders\Concerns;

use Carbon\Carbon;
use Database\Seeders\Data\EgyptianNames;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Shared helpers for the Arvil* bulk seeders: chunked inserts with ID capture,
| bulk CASE updates, deterministic RNG, Egyptian phones/emails/dates.
| Bulk DB::table inserts never fire Eloquent events — sub-ledger accounts,
| journals, stock and balances are maintained explicitly by the seeders.
*/
trait BulkSeeding
{
    protected int $chunk = 800;

    protected string $tz = 'Africa/Cairo';

    /** @var array<string,int> per-table sequential phone counters (11-digit EG mobiles) */
    protected array $phoneSeq = [];

    /** @var array<string,bool> used emails guard */
    protected array $usedEmails = [];

    protected function initBulk(): void
    {
        $this->chunk = (int) config('seeding.chunk', 800);
        mt_srand((int) config('seeding.fake_seed', 12345) + $this->seedOffset());
    }

    /** Each seeder overrides this so RNG streams don't overlap. */
    protected function seedOffset(): int
    {
        return 0;
    }

    // ── RNG ────────────────────────────────────────────────────────────────

    protected function pick(array $arr): mixed
    {
        return $arr[mt_rand(0, count($arr) - 1)];
    }

    /** Weighted pick: [['value', weight], ...] */
    protected function wpick(array $pairs): mixed
    {
        $total = 0;
        foreach ($pairs as [, $w]) {
            $total += $w;
        }
        $r = mt_rand(1, $total);
        foreach ($pairs as [$v, $w]) {
            $r -= $w;
            if ($r <= 0) {
                return $v;
            }
        }

        return $pairs[0][0];
    }

    protected function chance(int $percent): bool
    {
        return mt_rand(1, 100) <= $percent;
    }

    // ── Dates (Africa/Cairo, created_at == updated_at) ─────────────────────

    protected function dayAgo(int $daysAgo, int $hMin = 9, int $hMax = 23): Carbon
    {
        return Carbon::now($this->tz)->subDays($daysAgo)
            ->setTime(mt_rand($hMin, $hMax), mt_rand(0, 59), mt_rand(0, 59));
    }

    /** Recent-biased random date within the trade window. */
    protected function tradeDate(int $maxDays): Carbon
    {
        $r = mt_rand() / mt_getrandmax();
        $daysAgo = (int) ($maxDays * pow($r, 1.5));

        return $this->dayAgo($daysAgo);
    }

    protected function fmt(?Carbon $d): ?string
    {
        return $d?->format('Y-m-d H:i:s');
    }

    // ── Egyptian phones / emails ───────────────────────────────────────────

    protected function egPhone(string $scope = 'default'): string
    {
        $prefixes = ['010', '011', '012', '015'];
        if (! isset($this->phoneSeq[$scope])) {
            $this->phoneSeq[$scope] = mt_rand(10000000, 39999999);
        }
        $this->phoneSeq[$scope] += mt_rand(7919, 104729);
        if ($this->phoneSeq[$scope] > 99999999) {
            $this->phoneSeq[$scope] = mt_rand(10000000, 19999999);
        }

        return $prefixes[mt_rand(0, 3)].str_pad((string) $this->phoneSeq[$scope], 8, '0', STR_PAD_LEFT);
    }

    protected function egIntlPhone(string $local11): string
    {
        return '+20'.substr($local11, 1);
    }

    protected function egEmail(string $firstAr, string $familyAr, string $scope = 'mail'): string
    {
        $base = EgyptianNames::transliterate($firstAr).'.'.EgyptianNames::transliterateFamily($familyAr);
        $base = strtolower(preg_replace('/[^a-z.]/', '', $base));
        if ($base === '' || $base === '.') {
            $base = 'customer';
        }
        $domain = $this->pick(EgyptianNames::EMAIL_DOMAINS);
        $email = "{$base}@{$domain}";
        $n = 1;
        while (isset($this->usedEmails[$email])) {
            $n++;
            $email = "{$base}{$n}@{$domain}";
        }
        $this->usedEmails[$email] = true;

        return $email;
    }

    // ── Bulk DB ops ────────────────────────────────────────────────────────

    /**
     * Chunked bulk insert. Returns the inserted IDs in order.
     * Relies on MySQL returning the FIRST auto-increment id of a multi-row
     * INSERT via LAST_INSERT_ID() plus contiguous assignment (InnoDB).
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<int> inserted ids in row order
     */
    protected function chunkInsertIds(string $table, array $rows, ?int $size = null): array
    {
        $ids = [];
        foreach (array_chunk($rows, $size ?? $this->chunk) as $chunkRows) {
            DB::table($table)->insert($chunkRows);
            $first = (int) DB::getPdo()->lastInsertId();
            for ($id = $first; $id < $first + count($chunkRows); $id++) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** @param array<int,array<string,mixed>> $rows */
    protected function chunkInsert(string $table, array $rows, ?int $size = null): void
    {
        foreach (array_chunk($rows, $size ?? $this->chunk) as $chunkRows) {
            DB::table($table)->insert($chunkRows);
        }
    }

    /**
     * Bulk UPDATE one column for many ids via CASE. $map = [id => value].
     */
    protected function bulkUpdate(string $table, string $column, array $map, string $idCol = 'id'): void
    {
        foreach (array_chunk($map, $this->chunk, true) as $slice) {
            $cases = '';
            $bindings = [];
            $ids = [];
            foreach ($slice as $id => $val) {
                $cases .= "WHEN ? THEN ? ";
                $bindings[] = $id;
                $bindings[] = $val;
                $ids[] = $id;
            }
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $bindings = array_merge($bindings, $ids);
            DB::update("UPDATE `{$table}` SET `{$column}` = CASE `{$idCol}` {$cases}ELSE `{$column}` END WHERE `{$idCol}` IN ({$placeholders})", $bindings);
        }
    }

    /** Bulk UPDATE several columns for many ids. $map = [id => [col => val]] (ragged allowed). */
    protected function bulkUpdateMany(string $table, array $map, string $idCol = 'id'): void
    {
        if ($map === []) {
            return;
        }
        $cols = [];
        foreach ($map as $row) {
            foreach (array_keys($row) as $c) {
                $cols[$c] = true;
            }
        }
        foreach (array_keys($cols) as $col) {
            $sub = [];
            foreach ($map as $id => $row) {
                if (array_key_exists($col, $row)) {
                    $sub[$id] = $row[$col];
                }
            }
            $this->bulkUpdate($table, $col, $sub, $idCol);
        }
    }

    protected function tableCount(string $table): int
    {
        return Schema::hasTable($table) ? (int) DB::table($table)->count() : 0;
    }
}
