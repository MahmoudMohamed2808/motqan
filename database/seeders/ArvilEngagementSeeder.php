<?php

namespace Database\Seeders;

use App\Enums\CustomerFinancialTransferPurpose;
use App\Enums\CustomerFinancialTransferStatus;
use App\Models\Account;
use App\Models\Team;
use App\Support\ChartAccountCodes;
use Database\Seeders\Concerns\BulkSeeding;
use Database\Seeders\Data\ArabicTexts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| Step 9/10 – Customer statement shares, financial transfers (approved ones
| create real linked payments + journals and move balances), system
| feedback and database notifications.
*/
class ArvilEngagementSeeder extends Seeder
{
    use BulkSeeding;

    protected function seedOffset(): int
    {
        return 99;
    }

    public function run(): void
    {
        $this->initBulk();
        $vol = config('seeding.volumes');

        $teamCount = max(1, Team::count());
        foreach (Team::all() as $team) {
            DB::transaction(function () use ($team, $vol, $teamCount) {
                $this->seedTeam(
                    $team,
                    $vol['shares_per_team'],
                    $vol['transfers_per_team'],
                    (int) round($vol['feedback'] / $teamCount),
                    (int) round($vol['notifications'] / $teamCount),
                );
            });
            $this->command->info("engagement: {$team->slug} OK");
        }
    }

    protected function seedTeam(Team $team, int $shares, int $transfers, int $feedback, int $notifications): void
    {
        $tid = $team->id;
        $codeMap = Account::where('team_id', $tid)->pluck('id', 'code')->all();
        $ownerId = (int) DB::table('team_user')->where('team_id', $tid)->where('role', 'owner')->value('user_id');
        $staff = DB::table('team_user')->where('team_id', $tid)->pluck('user_id')->all();
        $payAccts = DB::table('merchant_payment_accounts')->where('team_id', $tid)->get(['id', 'type'])->map(fn ($r) => (array) $r)->all();

        $customers = DB::table('merchant_customers')->where('team_id', $tid)->get(['id', 'user_id', 'name', 'balance', 'credit_balance'])->map(fn ($r) => (array) $r)->all();
        $withUser = array_values(array_filter($customers, fn ($c) => $c['user_id']));
        if ($withUser === []) {
            return;
        }

        // ── Shares ─────────────────────────────────────────────────────
        $shareRows = [];
        for ($i = 0; $i < $shares; $i++) {
            $c = $this->pick($withUser);
            $sharedAt = $this->dayAgo(mt_rand(5, 300));
            $closed = $this->chance(20);
            $closedAt = $closed ? min(now($this->tz), (clone $sharedAt)->addDays(mt_rand(10, 200))) : null;
            $shareRows[] = [
                'uuid' => (string) Str::uuid(),
                'team_id' => $tid,
                'merchant_customer_id' => $c['id'],
                'user_id' => $c['user_id'],
                'shared_by' => $this->chance(70) ? $ownerId : $this->pick($staff),
                'closed_by' => $closed ? $ownerId : null,
                'is_active' => ! $closed,
                'shared_at' => $this->fmt($sharedAt),
                'closed_at' => $closedAt ? $this->fmt($closedAt) : null,
                'created_at' => $this->fmt($sharedAt), 'updated_at' => $this->fmt($closedAt ?? $sharedAt),
            ];
        }
        $shareIds = $this->chunkInsertIds('merchant_customer_statement_shares', $shareRows);
        $shareByCustomer = [];
        foreach ($shareRows as $n => $s) {
            $shareByCustomer[$s['merchant_customer_id']] = $shareIds[$n];
        }

        // ── Transfers ──────────────────────────────────────────────────
        $bal = [];
        foreach ($customers as $c) {
            $bal[$c['id']] = ['balance' => (float) $c['balance'], 'credit' => (float) $c['credit_balance'], 'name' => $c['name']];
        }
        $shareCids = array_keys($shareByCustomer);
        $allCids = array_keys($bal);
        $pendingSet = [];
        $transferRows = [];
        $paymentRows = [];
        $entries = [];
        $lines = [];
        $entryNo = $this->maxEntryNumber($tid);

        for ($i = 0; $i < $transfers; $i++) {
            $cid = $this->chance(70) && $shareCids !== [] ? $this->pick($shareCids) : $this->pick($allCids);
            $status = $this->wpick([['pending', 40], ['approved', 30], ['rejected', 20], ['cancelled', 10]]);
            if ($status === 'pending') {
                if (isset($pendingSet[$cid])) {
                    continue; // at most one pending per customer
                }
                $pendingSet[$cid] = true;
            }
            $purpose = $this->chance(70) ? CustomerFinancialTransferPurpose::SETTLEMENT->value : CustomerFinancialTransferPurpose::PREPAID->value;
            $methodRoll = mt_rand(1, 100);
            $method = $methodRoll <= 50 ? 'cash' : ($methodRoll <= 82 ? 'bank_transfer' : 'card');
            $payId = null;
            if ($method !== 'cash' && $payAccts !== []) {
                $cands = array_values(array_filter($payAccts, fn ($a) => $method === 'card' ? $a['type'] === 'card' : $a['type'] === 'bank'));
                $payId = ($cands !== [] ? $this->pick($cands) : $this->pick($payAccts))['id'];
            }
            $amount = round(mt_rand(100, 8000) + mt_rand(0, 99) / 100, 2);
            $submitted = $this->dayAgo(mt_rand(1, 180));
            $decided = in_array($status, ['approved', 'rejected'], true);
            $reviewedAt = $decided ? min(now($this->tz), (clone $submitted)->addDays(mt_rand(0, 7))) : null;
            $submitter = $this->portalUserOf($cid, $staff);

            $paymentId = null;
            if ($status === 'approved') {
                // Real linked payment moving real money.
                $applied = round(min($amount, $bal[$cid]['balance']), 2);
                $surplus = round($amount - $applied, 2);
                $paymentRows[] = [
                    'team_id' => $tid, 'merchant_customer_id' => $cid,
                    'merchant_payment_account_id' => $payId,
                    'payment_method' => $method, 'amount' => $amount,
                    'applied_to_balance' => $applied, 'surplus_to_credit' => $surplus,
                    'reference_number' => 'APP-'.mt_rand(100000, 999999),
                    'notes' => 'تحويل معتمد من التطبيق',
                    'received_by' => $ownerId,
                    'created_at' => $this->fmt($reviewedAt), 'updated_at' => $this->fmt($reviewedAt),
                    '_tkey' => count($paymentRows),
                ];
                $bal[$cid]['balance'] = round($bal[$cid]['balance'] - $applied, 2);
                $bal[$cid]['credit'] = round($bal[$cid]['credit'] + $surplus, 2);

                $entryNo++;
                $d = $this->fmt($reviewedAt);
                $entries[] = [
                    'team_id' => $tid,
                    'entry_number' => str_pad((string) $entryNo, 7, '0', STR_PAD_LEFT),
                    'entry_date' => $reviewedAt->format('Y-m-d'),
                    'description' => 'تحويل معتمد من التطبيق – '.$bal[$cid]['name'],
                    'status' => 'posted',
                    'reference_type' => 'App\Models\MerchantCustomerPayment',
                    'reference_id' => null, '_pay' => count($paymentRows) - 1,
                    'created_by' => $ownerId, 'posted_at' => $d,
                    'created_at' => $d, 'updated_at' => $d, '_tkey' => count($entries),
                ];
                $tkey = count($entries) - 1;
                $lines[] = ['tkey' => $tkey, 'account_id' => $this->cashLeaf($codeMap, $payAccts, $method, $payId), 'debit_amount' => $amount, 'credit_amount' => 0, 'description' => 'تحصيل تحويل معتمد', 'subledger_type' => null, 'subledger_id' => null, 'created_at' => $d, 'updated_at' => $d];
                if ($applied > 0) {
                    $lines[] = ['tkey' => $tkey, 'account_id' => $codeMap['1241'.str_pad((string) $cid, 4, '0', STR_PAD_LEFT)] ?? $codeMap[ChartAccountCodes::CUSTOMERS_PARENT], 'debit_amount' => 0, 'credit_amount' => $applied, 'description' => 'سداد ذمم', 'subledger_type' => 'App\Models\MerchantCustomer', 'subledger_id' => $cid, 'created_at' => $d, 'updated_at' => $d];
                }
                if ($surplus > 0) {
                    $lines[] = ['tkey' => $tkey, 'account_id' => $codeMap[ChartAccountCodes::CUSTOMER_PREPAID], 'debit_amount' => 0, 'credit_amount' => $surplus, 'description' => 'رصيد فائض', 'subledger_type' => 'App\Models\MerchantCustomer', 'subledger_id' => $cid, 'created_at' => $d, 'updated_at' => $d];
                }
            }

            $transferRows[] = [
                'team_id' => $tid, 'merchant_customer_id' => $cid,
                'statement_share_id' => $shareByCustomer[$cid] ?? null,
                'submitted_by' => $submitter,
                'merchant_payment_account_id' => $payId,
                'payment_method' => $method, 'purpose' => $purpose,
                'amount' => $amount,
                'reference_number' => $method === 'cash' ? null : 'APP-'.mt_rand(100000, 999999),
                'notes' => $this->pick(ArabicTexts::TRANSFER_NOTES),
                'status' => $status,
                'reviewed_by' => $decided ? $ownerId : null,
                'reviewed_at' => $reviewedAt ? $this->fmt($reviewedAt) : null,
                'rejection_reason' => $status === 'rejected' ? $this->pick(ArabicTexts::REJECTION_REASONS) : null,
                'merchant_customer_payment_id' => null, '_pay' => $status === 'approved' ? count($paymentRows) - 1 : null,
                'created_at' => $this->fmt($submitted), 'updated_at' => $this->fmt($reviewedAt ?? $submitted),
            ];
        }

        $payIds = $this->chunkInsertIds('merchant_customer_payments', array_map(fn ($r) => array_diff_key($r, ['_tkey' => 1]), $paymentRows));
        foreach ($entries as &$e) {
            $e['reference_id'] = $payIds[$e['_pay']];
            unset($e['_pay'], $e['_tkey']);
        }
        unset($e);
        $entryIds = $this->chunkInsertIds('journal_entries', $entries);
        $entryMap = [];
        foreach ($entries as $n => $e) {
            $entryMap[$n] = $entryIds[$n];
        }
        // Rebuild lines with real entry ids (lines were keyed by position).
        $lineRows = [];
        $pos = 0;
        foreach ($entries as $n => $e) {
            foreach ($lines as $l) {
                if ($l['tkey'] === $n) {
                    $l['journal_entry_id'] = $entryMap[$n];
                    unset($l['tkey']);
                    $lineRows[] = $l;
                }
            }
            $pos++;
        }
        $this->chunkInsert('journal_lines', $lineRows);
        foreach ($transferRows as &$t) {
            if ($t['_pay'] !== null) {
                $t['merchant_customer_payment_id'] = $payIds[$t['_pay']];
            }
            unset($t['_pay']);
        }
        unset($t);
        $this->chunkInsertIds('merchant_customer_financial_transfers', $transferRows);

        $touched = [];
        foreach ($bal as $cid => $b) {
            $touched[$cid] = ['balance' => round($b['balance'], 2), 'credit_balance' => round($b['credit'], 2)];
        }
        $this->bulkUpdateMany('merchant_customers', $touched);

        // ── Feedback ───────────────────────────────────────────────────
        $fbRows = [];
        for ($i = 0; $i < $feedback; $i++) {
            [$type, $title, $content] = ArabicTexts::FEEDBACK[$i % count(ArabicTexts::FEEDBACK)];
            $roll = mt_rand(1, 100);
            $status = $roll <= 40 ? 'pending' : ($roll <= 70 ? 'reviewed' : 'resolved');
            $date = $this->dayAgo(mt_rand(0, 300));
            $fbRows[] = [
                'user_id' => $this->pick($staff), 'team_id' => $tid,
                'type' => $type, 'title' => $title.($i >= count(ArabicTexts::FEEDBACK) ? ' ('.($i + 1).')' : ''),
                'content' => $content,
                'status' => $status,
                'admin_notes' => $status === 'pending' ? null : $this->pick(ArabicTexts::ADMIN_REPLIES),
                'created_at' => $this->fmt($date), 'updated_at' => $this->fmt($date),
            ];
        }
        $this->chunkInsert('system_feedbacks', $fbRows);

        // ── Notifications ──────────────────────────────────────────────
        // Filament only shows rows where data->format = 'filament'
        // (see Filament\Notifications\Livewire\DatabaseNotifications::getNotificationsQuery)
        // so seeded rows must use the same payload as sendToDatabase().
        $notifRows = [];
        $memberIds = $staff;
        for ($i = 0; $i < $notifications; $i++) {
            [$title, $body] = $this->pick(ArabicTexts::NOTIFICATIONS);
            $date = $this->dayAgo(mt_rand(0, 200));
            $read = $this->chance(60);
            $notifRows[] = [
                'id' => (string) Str::uuid(),
                'type' => 'Filament\Notifications\DatabaseNotification',
                'notifiable_type' => 'App\Models\User',
                'notifiable_id' => $this->pick($memberIds),
                'data' => json_encode([
                    'title' => $title,
                    'body' => $body,
                    'icon' => 'heroicon-o-bell',
                    'iconColor' => null,
                    'color' => null,
                    'status' => null,
                    'actions' => [],
                    'duration' => 'persistent',
                    'view' => null,
                    'viewData' => [],
                    'format' => 'filament',
                ], JSON_UNESCAPED_UNICODE),
                'read_at' => $read ? $this->fmt($date) : null,
                'created_at' => $this->fmt($date), 'updated_at' => $this->fmt($date),
            ];
        }
        $this->chunkInsert('notifications', $notifRows);
    }

    protected function portalUserOf(int $cid, array $staff): int
    {
        $uid = DB::table('merchant_customers')->where('id', $cid)->value('user_id');

        return $uid ? (int) $uid : $this->pick($staff);
    }

    protected function cashLeaf(array $codeMap, array $payAccts, ?string $method, ?int $payId): int
    {
        if ($payId) {
            $code = '122'.str_pad((string) $payId, 4, '0', STR_PAD_LEFT);
            if (isset($codeMap[$code])) {
                return $codeMap[$code];
            }
        }

        return $codeMap[ChartAccountCodes::CASH_MAIN];
    }

    protected function maxEntryNumber(int $tid): int
    {
        $max = DB::table('journal_entries')->where('team_id', $tid)->max('entry_number');

        return $max ? (int) $max : 0;
    }
}

