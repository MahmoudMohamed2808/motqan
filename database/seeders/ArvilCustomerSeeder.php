<?php

namespace Database\Seeders;

use App\Enums\AccountType;
use App\Enums\NormalBalance;
use App\Models\Team;
use App\Support\ChartAccountCodes;
use Database\Seeders\Concerns\BulkSeeding;
use Database\Seeders\Data\EgyptianNames;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/*
| Step 4/10 – Merchant customers per team with 1241.xxxx sub-ledger leaves
| and portal-user links (user_id) for a subset.
*/
class ArvilCustomerSeeder extends Seeder
{
    use BulkSeeding;

    protected function seedOffset(): int
    {
        return 44;
    }

    public function run(): void
    {
        $this->initBulk();
        $vol = config('seeding.volumes');

        foreach (Team::all() as $team) {
            DB::transaction(function () use ($team, $vol) {
                $this->seedTeam($team, $vol['customers_per_team']);
            });
            $this->command->info("customers: {$team->slug} OK");
        }
    }

    protected function seedTeam(Team $team, int $count): void
    {
        $tid = $team->id;
        $date = $this->fmt($this->dayAgo(mt_rand(200, 900), 9, 12));
        $used = [];

        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $female = mt_rand(1, 100) <= 35;
            $first = $female
                ? $this->pick(EgyptianNames::FEMALE_FIRST)
                : $this->pick(EgyptianNames::MALE_FIRST);
            $name = $first.' '.$this->pick(EgyptianNames::FATHERS).' '.$this->pick(EgyptianNames::FAMILIES);
            if (isset($used[$name])) {
                $name .= ' '.($i + 1);
            }
            $used[$name] = true;

            $rows[] = [
                'team_id' => $tid,
                'name' => $name,
                'phone' => $this->egPhone('cust-'.$tid),
                'email' => mt_rand(1, 100) <= 30 ? $this->egEmail($first, $this->pick(EgyptianNames::FAMILIES), 'cust') : null,
                'balance' => 0, 'credit_balance' => 0,
                'is_active' => $this->chance(95),
                'created_at' => $date, 'updated_at' => $date,
            ];
        }
        $ids = $this->chunkInsertIds('merchant_customers', $rows);

        // Sub-ledger leaves under 1241.
        $parent = DB::table('accounts')->where('team_id', $tid)->where('code', ChartAccountCodes::CUSTOMERS_PARENT)->first();
        $r = (int) $parent->_rgt;
        $k = count($ids);
        $shift = 2 * $k;
        DB::update('UPDATE `accounts` SET `_lft` = `_lft` + ? WHERE `team_id` = ? AND `_lft` > ?', [$shift, $tid, $r]);
        DB::update('UPDATE `accounts` SET `_rgt` = `_rgt` + ? WHERE `team_id` = ? AND `_rgt` >= ?', [$shift, $tid, $r]);

        $leaves = [];
        foreach ($ids as $i => $cid) {
            $leaves[] = [
                'team_id' => $tid, 'parent_id' => $parent->id,
                'code' => '1241'.str_pad((string) $cid, 4, '0', STR_PAD_LEFT),
                'name' => $rows[$i]['name'],
                'type' => AccountType::ASSET->value, 'normal_balance' => NormalBalance::DEBIT->value,
                'is_system' => true, 'is_active' => true,
                '_lft' => $r + 2 * $i, '_rgt' => $r + 2 * $i + 1,
                'created_at' => $date, 'updated_at' => $date,
            ];
        }
        $acctIds = $this->chunkInsertIds('accounts', $leaves);
        $this->bulkUpdate('merchant_customers', 'account_id', array_combine($ids, $acctIds));

        // Portal links: attach team users (role=user) to a subset of customers.
        $portalUsers = DB::table('users')
            ->join('team_user', 'team_user.user_id', '=', 'users.id')
            ->where('team_user.team_id', $tid)
            ->where('users.role', 'user')
            ->whereNotIn('users.email', ['user@arvil.test', 'cashier@arvil.test', 'accountant@arvil.test'])
            ->inRandomOrder()
            ->limit((int) ($count * 0.08))
            ->pluck('users.id', 'users.email')
            ->all();

        // Always link the fixed demo portal user on the flagship team.
        if ($team->slug === 'arvil-cairo') {
            $demo = DB::table('users')->where('email', 'user@arvil.test')->first();
            if ($demo) {
                $portalUsers = ['user@arvil.test' => $demo->id] + $portalUsers;
            }
        }

        $linkMap = [];
        $n = 0;
        foreach ($portalUsers as $email => $uid) {
            if (! isset($ids[$n])) {
                break;
            }
            $linkMap[$ids[$n]] = ['user_id' => $uid];
            if (! $rows[$n]['email']) {
                $linkMap[$ids[$n]]['email'] = $email;
            }
            $n++;
        }
        $this->bulkUpdateMany('merchant_customers', $linkMap);
    }
}

