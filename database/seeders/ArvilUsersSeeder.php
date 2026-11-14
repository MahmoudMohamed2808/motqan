<?php

namespace Database\Seeders;

use App\Enums\UserType;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\Concerns\BulkSeeding;
use Database\Seeders\Data\ArabicTexts;
use Database\Seeders\Data\EgyptianNames;
use Database\Seeders\Data\EgyptianPlaces;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/*
| Step 1/10 – Users, teams and memberships.
| Fixed test accounts via updateOrCreate, bulk Egyptian users via chunked
| inserts (one shared password hash), uneven team distribution.
*/
class ArvilUsersSeeder extends Seeder
{
    use BulkSeeding;

    protected function seedOffset(): int
    {
        return 11;
    }

    public const FIXED_PASSWORD_HINT = 'password (or SEED_PASSWORD)';

    public function run(): void
    {
        $this->initBulk();
        $vol = config('seeding.volumes');
        $hash = Hash::make(config('seeding.password', 'password'));
        UserFactoryHolder::$hash = $hash;

        // ── Fixed test accounts ────────────────────────────────────────────
        // Team roles (team_user pivot) are the in-shop permission level:
        // merchant@ => owner, accountant@ => admin, cashier@ / user@ => member.
        // users.role stays USER for all staff; HasRoleAccess combines both levels.
        // is_staff separates employees (cashier/accountant) from portal
        // customers (user@): both are USER + member, only staff see the shop.
        $fixed = [
            ['admin@arvil.test', 'مدير النظام', UserType::ADMIN, ['is_staff' => false]],
            ['merchant@arvil.test', 'محمود محمد', UserType::MERCHANT, [
                'phone' => '01068202484',
                'address' => 'مصر-كفرالشيخ-بلطيم',
                'business_name' => 'محلات محمود للتجارة العامة',
                'business_activity' => 'تجارة مواد غذائية بالجملة والقطاعي',
                'business_location' => 'كفرالشيخ – بلطيم ',
                'tax_number' => '123456789',
                'is_staff' => true,
            ]],
            ['accountant@arvil.test', 'منى السيد فؤاد', UserType::USER, ['phone' => '01112223344', 'is_staff' => true]],
            ['cashier@arvil.test', 'أحمد رمضان عيد', UserType::USER, ['phone' => '01554443322', 'is_staff' => true]],
            ['user@arvil.test', 'كريم محمد الشرقاوي', UserType::USER, ['phone' => '01223456789', 'is_staff' => false]],
        ];

        $fixedIds = [];
        foreach ($fixed as [$email, $name, $role, $extra]) {
            $u = User::updateOrCreate(
                ['email' => $email],
                array_merge([
                    'name' => $name,
                    'password' => $hash,
                    'role' => $role,
                    'currency' => 'EGP',
                    'email_verified_at' => now(),
                ], $extra ?? [])
            );
            $fixedIds[$email] = $u->id;
            $this->usedEmails[$email] = true;
        }

        // ── Teams (flagship first) ─────────────────────────────────────────
        $teamDefs = [
            ['محلات البركة للتجارة العامة', 'arvil-cairo', 'الفرع الرئيسي – شبرا مصر، القاهرة', 'merchant@arvil.test'],
            ['فرع البركة – الإسكندرية', 'arvil-alex', 'فرع سيدي بشر، الإسكندرية', null],
            ['فرع البركة – الجيزة', 'arvil-giza', 'فرع فيصل، الجيزة', null],
            ['فرع البركة – المنصورة', 'arvil-mansoura', 'فرع حي الجامعة، المنصورة', null],
        ];
        $teamDefs = array_slice($teamDefs, 0, $vol['teams']);

        $teams = [];
        foreach ($teamDefs as [$name, $slug, $desc, $ownerEmail]) {
            $team = Team::updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'description' => $desc, 'currency' => 'EGP', 'is_active' => true]
            );
            $teams[] = $team;

            if ($ownerEmail) {
                $this->attach($team->id, $fixedIds[$ownerEmail], 'owner');
            }
        }

        // Regional owners (merchant users).
        foreach (array_slice($teams, 1) as $i => $team) {
            $first = $this->pick(EgyptianNames::MALE_FIRST);
            $family = $this->pick(EgyptianNames::FAMILIES);
            $email = 'owner.'.strtolower(preg_replace('/[^a-z]/', '', EgyptianNames::transliterate($first))).($i + 1).'@arvil.test';
            $owner = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => "الأستاذ {$first} {$family} (مدير الفرع)",
                    'password' => $hash,
                    'role' => UserType::MERCHANT,
                    'currency' => 'EGP',
                    'phone' => $this->egPhone('owners'),
                    'address' => EgyptianPlaces::randomShortAddress(),
                    'business_name' => $team->name,
                    'business_activity' => $this->pick(ArabicTexts::BUSINESS_ACTIVITIES),
                    'business_location' => EgyptianPlaces::randomShortAddress(),
                    'tax_number' => (string) mt_rand(100000000, 999999999),
                    'email_verified_at' => now(),
                ]
            );
            $this->usedEmails[$email] = true;
            $fixedIds['owner:'.$team->slug] = $owner->id;
            $this->attach($team->id, $owner->id, 'owner');
        }

        // Flagship staff (pivot role = in-shop permission level).
        $this->attach($teams[0]->id, $fixedIds['accountant@arvil.test'], 'admin');
        $this->attach($teams[0]->id, $fixedIds['cashier@arvil.test'], 'member');
        $this->attach($teams[0]->id, $fixedIds['user@arvil.test'], 'member');

        // ── Bulk users ─────────────────────────────────────────────────────
        $need = max(0, $vol['users'] - User::count());
        $rows = [];
        for ($i = 0; $i < $need; $i++) {
            $female = mt_rand(1, 100) <= 38;
            $first = $female
                ? $this->pick(EgyptianNames::FEMALE_FIRST)
                : $this->pick(EgyptianNames::MALE_FIRST);
            $father = $this->pick(EgyptianNames::FATHERS);
            $family = $this->pick(EgyptianNames::FAMILIES);
            // Bulk users are never admins: fixed admin@arvil.test is the only
            // administrator. Random admins here would create unintended super-users.
            $role = $this->wpick([[UserType::USER->value, 80], [UserType::MERCHANT->value, 20]]);
            $created = $this->dayAgo(mt_rand(0, 1000), 8, 22);
            $email = $this->egEmail($first, $family);

            $row = [
                'name' => "{$first} {$father} {$family}",
                'email' => $email,
                'email_verified_at' => $this->fmt($this->chance(92) ? $created : null),
                'password' => $hash,
                'role' => $role,
                // Bulk merchants are shop owners (staff by role); bulk users
                // are portal customers, never shop staff.
                'is_staff' => $role === UserType::MERCHANT->value,
                'currency' => 'EGP',
                'address' => EgyptianPlaces::randomAddress(),
                'phone' => $this->egPhone('users'),
                'salary' => $this->chance(30) ? round(mt_rand(6000, 60000) + mt_rand(0, 99) / 100, 2) : null,
                'min_spending_limit' => $this->chance(35) ? mt_rand(500, 3000) : null,
                'max_spending_limit' => $this->chance(35) ? mt_rand(5000, 40000) : null,
                'max_debt_limit' => $this->chance(40) ? mt_rand(2000, 20000) : null,
                'debt_warning_percentage' => mt_rand(40, 70),
                'debt_danger_percentage' => mt_rand(80, 95),
                'business_name' => null,
                'business_activity' => null,
                'business_location' => null,
                'tax_number' => null,
                'remember_token' => Str::random(10),
                'created_at' => $this->fmt($created),
                'updated_at' => $this->fmt($created),
            ];

            if ($role === UserType::MERCHANT->value) {
                $row['business_name'] = 'محلات '.$family.' للتجارة';
                $row['business_activity'] = $this->pick(ArabicTexts::BUSINESS_ACTIVITIES);
                $row['business_location'] = EgyptianPlaces::randomShortAddress();
                $row['tax_number'] = (string) mt_rand(100000000, 999999999);
            }

            $rows[] = $row;
        }

        $userIds = $this->chunkInsertIds('users', $rows);
        $this->command->info('users: +'.count($userIds).' bulk ('.User::count().' total)');

        // ── Memberships (uneven: flagship heaviest, some users in 2 teams) ──
        $allUserIds = User::pluck('id')->all();
        $pivot = [];
        $teamIds = array_map(fn ($t) => $t->id, $teams);
        foreach ($allUserIds as $uid) {
            if (DB::table('team_user')->where('user_id', $uid)->exists()) {
                continue;
            }
            // Weighted team choice: flagship gets ~50%.
            $weights = [];
            foreach ($teamIds as $k => $tid) {
                $weights[] = [$tid, $k === 0 ? 50 : (int) (50 / max(1, count($teamIds) - 1))];
            }
            $tid = $this->wpick($weights);
            $pivot[] = [
                'team_id' => $tid,
                'user_id' => $uid,
                'role' => 'member',
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if ($this->chance(12) && count($teamIds) > 1) {
                $others = array_values(array_filter($teamIds, fn ($t) => $t !== $tid));
                $pivot[] = [
                    'team_id' => $this->pick($others),
                    'user_id' => $uid,
                    'role' => 'member',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }
        $this->chunkInsert('team_user', $pivot);
        $this->command->info('team_user: +'.count($pivot).' memberships');
    }

    protected function attach(int $teamId, int $userId, string $role): void
    {
        if (! DB::table('team_user')->where('team_id', $teamId)->where('user_id', $userId)->exists()) {
            DB::table('team_user')->insert([
                'team_id' => $teamId, 'user_id' => $userId, 'role' => $role,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}

/** Shares the single password hash with factories (avoids re-hashing). */
class UserFactoryHolder
{
    public static ?string $hash = null;
}

