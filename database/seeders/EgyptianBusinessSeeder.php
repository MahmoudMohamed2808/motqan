<?php

namespace Database\Seeders;

use App\Enums\BudgetAlertType;
use App\Enums\BudgetPeriod;
use App\Enums\CustomerFinancialTransferPurpose;
use App\Enums\CustomerFinancialTransferStatus;
use App\Enums\FeedbackStatus;
use App\Enums\InventoryCountStatus;
use App\Enums\MerchantPaymentAccountType;
use App\Enums\RefundMethod;
use App\Enums\SalePaymentType;
use App\Enums\UserType;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\BudgetCategory;
use App\Models\Distributor;
use App\Models\FiscalYearClosing;
use App\Models\InventoryCount;
use App\Models\InventoryCountItem;
use App\Models\JournalEntry;
use App\Models\MerchantCustomer;
use App\Models\MerchantCustomerFinancialTransfer;
use App\Models\MerchantCustomerStatementShare;
use App\Models\MerchantPaymentAccount;
use App\Models\MerchantProduct;
use App\Models\PosSale;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SystemFeedback;
use App\Models\Team;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\ChartOfAccountsSyncService;
use App\Services\PosReturnService;
use App\Services\PosSaleService;
use App\Services\StockMovementService;
use App\Support\ChartAccountCodes;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * بيانات مصرية واقعية ضخمة لمحل تجاري (بقالة وجملة) بالقاهرة + فرع بالإسكندرية.
 *
 * - كل الحركات المالية تتم عبر Services (PosSaleService / PosReturnService /
 *   StockMovementService / AccountingService) حتى تظل القيود متوازنة والمخزون سليماً.
 * - البيانات الرئيسية idempotent (firstOrCreate) بينما الحركات (مبيعات/مرتجعات/مدفوعات) تُضاف كل تشغيل.
 */
class EgyptianBusinessSeeder extends Seeder
{
    protected PosSaleService $sales;

    protected PosReturnService $returns;

    protected StockMovementService $stock;

    protected AccountingService $accounting;

    protected ChartOfAccountsSyncService $chart;

    protected int $refSeq = 0;

    public function run(): void
    {
        set_time_limit(0);
        mt_srand(20261005);

        $this->sales = app(PosSaleService::class);
        $this->returns = app(PosReturnService::class);
        $this->stock = app(StockMovementService::class);
        $this->accounting = app(AccountingService::class);
        $this->chart = app(ChartOfAccountsSyncService::class);

        // ── الفرع الرئيسي: القاهرة ──────────────────────────────────────────
        $main = $this->setupTeam(
            teamName: 'محلات البركة للتجارة العامة',
            slug: 'baraka-stores',
            description: 'الفرع الرئيسي – شبرا مصر، القاهرة',
            ownerName: 'الحاج محمود عبد الرحمن البركة',
            ownerEmail: 'mahmoud.elbaraka@gmail.com',
            ownerPhone: '01001234567',
            location: 'القاهرة – شبرا مصر – شارع الترعة البولاقية ٤٢',
        );

        $this->seedBranch(
            $main,
            productsCount: 66,
            customersCount: 45,
            salesCount: 350,
            paymentsCount: 90,
            purchasesCount: 40,
            returnsCount: 18,
            exchangesCount: 8,
            daysBack: 180,
            withExtras: true,
        );

        // ── فرع الإسكندرية (مصغّر) ──────────────────────────────────────────
        $alex = $this->setupTeam(
            teamName: 'فرع البركة – الإسكندرية',
            slug: 'baraka-alex',
            description: 'فرع سيدي بشر، الإسكندرية',
            ownerName: 'الأستاذ كريم محمود البركة',
            ownerEmail: 'karim.elbaraka@gmail.com',
            ownerPhone: '01223456789',
            location: 'الإسكندرية – سيدي بشر – شارع جمال عبد الناصر',
        );

        $this->seedBranch(
            $alex,
            productsCount: 14,
            customersCount: 12,
            salesCount: 40,
            paymentsCount: 12,
            purchasesCount: 8,
            returnsCount: 2,
            exchangesCount: 1,
            daysBack: 90,
            withExtras: false,
        );

        $this->command->info('تم توليد البيانات المصرية بنجاح (القاهرة + الإسكندرية).');
    }

    // ═══════════════════════ الإعداد الأساسي ═══════════════════════════════

    /** @return array{team: Team, owner: User, staff: User[]} */
    protected function setupTeam(
        string $teamName,
        string $slug,
        string $description,
        string $ownerName,
        string $ownerEmail,
        string $ownerPhone,
        string $location,
    ): array {
        $owner = User::firstOrCreate(
            ['email' => $ownerEmail],
            [
                'name' => $ownerName,
                'password' => Hash::make('password'),
                'role' => UserType::MERCHANT,
                'currency' => 'EGP',
                'phone' => $ownerPhone,
                'address' => $location,
                'business_name' => $teamName,
                'business_activity' => 'تجارة مواد غذائية بالجملة والقطاعي',
                'business_location' => $location,
                'tax_number' => (string) mt_rand(100000000, 999999999),
                'email_verified_at' => now(),
            ]
        );

        $team = Team::firstOrCreate(
            ['slug' => $slug],
            [
                'name' => $teamName,
                'description' => $description,
                'currency' => 'EGP',
                'is_active' => true,
            ]
        );
        if (($team->currency ?? null) !== 'EGP') {
            $team->update(['currency' => 'EGP']);
        }

        foreach ([$owner->id => 'owner'] as $userId => $role) {
            if (! $team->members()->where('user_id', $userId)->exists()) {
                $team->members()->attach($userId, ['role' => $role]);
            }
        }

        // محاسب + كاشير للفرع
        $staff = [];
        $suffix = $slug === 'baraka-alex' ? 'alex' : 'cairo';
        $staffData = [
            ['منى السيد فؤاد', "mona.{$suffix}@baraka.local", '01112223344', 'محاسبة الفرع'],
            ['أحمد رمضان عيد', "ahmed.{$suffix}@baraka.local", '01554443322', 'كاشير'],
        ];
        foreach ($staffData as [$name, $email, $phone, $job]) {
            $u = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => Hash::make('password'),
                    'role' => UserType::USER,
                    'currency' => 'EGP',
                    'phone' => $phone,
                    'address' => $location,
                    'email_verified_at' => now(),
                ]
            );
            if (! $team->members()->where('user_id', $u->id)->exists()) {
                $team->members()->attach($u->id, ['role' => $job === 'كاشير' ? 'member' : 'admin']);
            }
            $staff[] = $u;
        }

        // مدير نظام عام (لإشعارات البلاغات) — مرة واحدة
        $admin = User::firstOrCreate(
            ['email' => 'admin@baraka.local'],
            [
                'name' => 'مدير النظام',
                'password' => Hash::make('password'),
                'role' => UserType::ADMIN,
                'currency' => 'EGP',
                'email_verified_at' => now(),
            ]
        );

        // شجرة الحسابات
        $this->chart->seedBaseTree($team);

        Auth::setUser($owner);

        return ['team' => $team, 'owner' => $owner, 'staff' => $staff, 'admin' => $admin];
    }

    /** @param array{team: Team, owner: User, staff: User[]} $ctx */
    protected function seedBranch(
        array $ctx,
        int $productsCount,
        int $customersCount,
        int $salesCount,
        int $paymentsCount,
        int $purchasesCount,
        int $returnsCount,
        int $exchangesCount,
        int $daysBack,
        bool $withExtras,
    ): void {
        $team = $ctx['team'];
        $owner = $ctx['owner'];
        $staff = $ctx['staff'];
        $tag = $team->slug;
        $this->command->info("تجهيز {$team->name} ...");

        Auth::setUser($owner);

        $payAccounts = $this->seedPaymentAccounts($team);
        [$suppliers, $distributors] = $this->seedSuppliers($team, $tag);
        $products = $this->seedProducts($team, $suppliers, $distributors, $tag, $productsCount);
        $customers = $this->seedCustomers($team, $owner, $tag, $customersCount);

        $this->seedPurchases($team, $products, $suppliers, $purchasesCount, $daysBack);
        $sales = $this->seedSales($team, $products, $customers, $payAccounts, array_merge([$owner], $staff), $salesCount, $daysBack);
        $this->seedReturns($team, $sales, $products, $returnsCount, $exchangesCount);
        $this->seedCustomerPayments($team, $customers, $payAccounts, $owner, $paymentsCount, $daysBack);

        if ($withExtras) {
            $this->seedInventoryCounts($team, $products, $owner);
            $this->seedBudgets($team, $owner);
            $this->seedSharesAndTransfers($team, $customers, $payAccounts, $owner, $staff);
            $this->seedFeedback($team, $owner, $staff);
            $this->seedFiscalDraft($team, $owner);
        }

        Auth::logout();
    }

    // ═══════════════════════ حسابات الدفع ══════════════════════════════════

    /** @return array{bank: MerchantPaymentAccount, card: MerchantPaymentAccount, instapay: MerchantPaymentAccount, wallet: MerchantPaymentAccount} */
    protected function seedPaymentAccounts(Team $team): array
    {
        $defs = [
            'bank' => [MerchantPaymentAccountType::BANK, 'البنك الأهلي المصري – حساب المحل', 'EGP-100-2003004005006', true],
            'card' => [MerchantPaymentAccountType::CARD, 'ماكينة فيزا المحل', 'POS-VISA-001', true],
            'instapay' => [MerchantPaymentAccountType::BANK, 'انستاباي المحل', 'INSTAPAY-01001234567', false],
            'wallet' => [MerchantPaymentAccountType::BANK, 'فودافون كاش المحل', 'VF-CASH-01001234567', false],
        ];

        $out = [];
        foreach ($defs as $key => [$type, $name, $number, $default]) {
            $out[$key] = MerchantPaymentAccount::firstOrCreate(
                ['team_id' => $team->id, 'account_number' => $number],
                [
                    'type' => $type,
                    'name' => $name,
                    'is_active' => true,
                    'is_default' => $default,
                ]
            );
        }

        return $out;
    }

    // ═══════════════════════ الموردون والموزعون ═════════════════════════════

    /** @return array{Supplier[], Distributor[]} */
    protected function seedSuppliers(Team $team, string $tag): array
    {
        $rows = [
            ['شركة النيل للمواد الغذائية', '0225896341', 'info@nile-foods.com.eg', 'شارع الجمهورية – القاهرة'],
            ['شركة الدلتا لتجارة الجملة', '0403334521', 'sales@delta-trade.com.eg', 'طنطا – شارع البحر'],
            ['مؤسسة الصفا للألبان والأجبان', '0226845123', 'alsafa.dairy@gmail.com', 'العبور – المنطقة الصناعية'],
            ['شركة الأهرام للمشروبات', '0238374120', 'info@ahram-bev.com.eg', 'الجيزة – فيصل'],
            ['شركة النور للمنظفات والورقيات', '0244812365', 'elnour.clean@gmail.com', 'العبور – المنطقة الصناعية ب'],
            ['شركة العطار المصري للبهارات', '0225908741', 'attar.masry@gmail.com', 'الأزهر – شارع العطارة'],
            ['شركة الفرات للعناية الشخصية', '0224103698', 'alfurat.care@gmail.com', 'مدينة نصر – مصطفى النحاس'],
            ['شركة سينا للزيوت والسمن', '0643217854', 'sina.oils@gmail.com', 'الإسماعيلية – المنطقة الحرة'],
            ['شركة الوادي للحبوب والبقوليات', '0862341597', 'wadi.grains@gmail.com', 'المنيا – سمالوط'],
            ['شركة البحر الأحمر للمعلبات', '0623412987', 'redsea.cans@gmail.com', 'السويس – الأدبية'],
        ];

        $suppliers = [];
        foreach ($rows as $i => [$name, $phone, $email, $address]) {
            $suppliers[] = Supplier::firstOrCreate(
                ['team_id' => $team->id, 'name' => $name],
                [
                    'phone' => $phone,
                    'email' => "sup{$i}.{$tag}@example.com",
                    'tax_number' => (string) (200000000 + $i * 137913 + ($tag === 'baraka-alex' ? 555 : 0)),
                    'balance' => 0,
                    'is_active' => true,
                ]
            );
        }

        $distRows = [
            ['مندوب القاهرة الكبرى', 0, 'توزيع يومي – عربيات الشركة'],
            ['مندوب الجيزة وفيصل والهرم', 3, 'توزيع ٣ مرات أسبوعياً'],
            ['مندوب الدلتا والغربية', 1, 'توزيع – نقل ثقيل'],
            ['مندوب الإسكندرية والساحل', 9, 'توزيع – مخزن العجمي'],
            ['مندوب الصعيد', 8, 'توزيع أسبوعي – قطار بضاعة'],
            ['مندوب مدن القناة', 7, 'الإسماعيلية وبورسعيد والسويس'],
            ['مندوب الشرقية والقليوبية', 4, 'توزيع يومي'],
            ['توزيع الجملة المركزي', 0, 'طلبيات الجملة الكبيرة'],
        ];

        $distributors = [];
        foreach ($distRows as $i => [$name, $supIdx, $contact]) {
            $distributors[] = Distributor::firstOrCreate(
                ['team_id' => $team->id, 'name' => $name],
                [
                    'supplier_id' => $suppliers[$supIdx % count($suppliers)]->id,
                    'phone' => '01'.(string) [0, 1, 2, 5][mt_rand(0, 3)].str_pad((string) mt_rand(10000000, 99999999), 8, '0', STR_PAD_LEFT),
                    'contact_info' => $contact,
                    'is_active' => true,
                ]
            );
        }

        return [$suppliers, $distributors];
    }

    // ═══════════════════════ المنتجات ══════════════════════════════════════

    /**
     * @param Supplier[] $suppliers
     * @param Distributor[] $distributors
     * @return MerchantProduct[]
     */
    protected function seedProducts(Team $team, array $suppliers, array $distributors, string $tag, int $limit): array
    {
        // [الاسم, SKU, سعر البيع, التكلفة, الوحدة, المخزون الافتتاحي, مورد, موزع]
        $catalog = [
            ['أرز مصري فاخر ٥ كيلو – الضحى', 'RICE-01', 295, 248, 'كيس', 320, 0, 0],
            ['أرز مصري ١ كيلو – الساعة', 'RICE-02', 62, 52, 'كيس', 400, 8, 4],
            ['مكرونة الملكة اسباجيتي ١ كيلو', 'PASTA-01', 38, 30, 'كيس', 450, 0, 0],
            ['مكرونة حواء ٤٠٠ جم', 'PASTA-02', 18, 14, 'كيس', 500, 1, 2],
            ['زيت عافية ذرة ١.٥ لتر', 'OIL-01', 165, 138, 'زجاجة', 260, 7, 5],
            ['زيت كريستال عباد ١ لتر', 'OIL-02', 95, 78, 'زجاجة', 300, 7, 0],
            ['سمنة روابي ١.٥ كيلو', 'GHEE-01', 185, 155, 'علبة', 200, 7, 0],
            ['سمنة بلدي فلاحي ١ كيلو', 'GHEE-02', 320, 270, 'برطمان', 90, 2, 0],
            ['سكر أبيض ١ كيلو – الدقهلية', 'SUGAR-01', 42, 35, 'كيس', 500, 0, 7],
            ['دقيق فاخر ١ كيلو – الطحان', 'FLOUR-01', 32, 26, 'كيس', 350, 8, 4],
            ['شاي العروسة ٢٥٠ جم', 'TEA-01', 68, 55, 'علبة', 380, 0, 0],
            ['شاي ليبتون ١٠٠ فتلة', 'TEA-02', 145, 118, 'علبة', 220, 1, 2],
            ['قهوة تركي سادة ٢٠٠ جم – العميد', 'COFFEE-01', 120, 96, 'علبة', 180, 5, 6],
            ['فول مدمس بلدي ١ كيلو', 'BEANS-01', 55, 44, 'كيس', 300, 8, 4],
            ['عدس أصفر ١ كيلو', 'LENTIL-01', 72, 58, 'كيس', 280, 8, 4],
            ['فاصوليا بيضاء ١ كيلو', 'BEANS-02', 68, 54, 'كيس', 240, 8, 2],
            ['لوبيا بلدي ١ كيلو', 'BEANS-03', 64, 51, 'كيس', 220, 8, 2],
            ['حمص الشام ١ كيلو', 'BEANS-04', 78, 62, 'كيس', 200, 8, 4],
            ['عسل أسود قنا ١ كيلو', 'HONEY-01', 58, 45, 'برطمان', 160, 1, 4],
            ['طحينة سمسم صافي ٥٠٠ جم', 'TAHINA-01', 95, 76, 'برطمان', 150, 5, 6],
            ['مربى فراولة ٤٥٠ جم – فيتراك', 'JAM-01', 62, 49, 'برطمان', 170, 0, 0],
            ['صلصة طماطم ٤٠٠ جم', 'SAUCE-01', 28, 22, 'علبة', 420, 9, 3],
            ['تونة قطع ١٨٥ جم – صن شاين', 'TUNA-01', 52, 41, 'علبة', 360, 9, 3],
            ['سردين ١٢٥ جم', 'SARD-01', 32, 25, 'علبة', 300, 9, 5],
            ['خل أبيض ١ لتر', 'VIN-01', 25, 19, 'زجاجة', 250, 0, 7],
            ['ملح طعام ١ كيلو – بونو', 'SALT-01', 12, 8, 'كيس', 600, 0, 7],
            ['عسل نحل برسيم ٥٠٠ جم', 'HONEY-02', 185, 150, 'برطمان', 80, 5, 6],
            ['فلفل أسود حب ٢٠٠ جم', 'SPC-01', 95, 74, 'كيس', 140, 5, 6],
            ['كمون بلدي ٢٠٠ جم', 'SPC-02', 72, 56, 'كيس', 150, 5, 6],
            ['كزبرة ناشفة ٢٠٠ جم', 'SPC-03', 38, 29, 'كيس', 160, 5, 6],
            ['شطة حمرا ١٥٠ جم', 'SPC-04', 32, 24, 'كيس', 150, 5, 6],
            ['كركم ٢٠٠ جم', 'SPC-05', 45, 34, 'كيس', 140, 5, 6],
            ['قرفة عيدان ١٥٠ جم', 'SPC-06', 68, 52, 'كيس', 120, 5, 6],
            ['ورق لورا ١٠٠ جم', 'SPC-07', 28, 20, 'كيس', 130, 5, 6],
            ['حبهان أخضر ١٠٠ جم', 'SPC-08', 145, 115, 'علبة', 70, 5, 6],
            ['جبنة قريش فلاحي (كيلو)', 'CHE-01', 130, 105, 'كيلو', 120, 2, 0],
            ['جبنة رومي قديمة (كيلو)', 'CHE-02', 310, 258, 'كيلو', 90, 2, 0],
            ['جبنة شيدر عبور لاند (كيلو)', 'CHE-03', 265, 218, 'كيلو', 100, 2, 1],
            ['جبنة بيضاء اسطنبولي (كيلو)', 'CHE-04', 155, 126, 'كيلو', 110, 2, 0],
            ['لانشون بقري ٥٠٠ جم – حلواني', 'LNCH-01', 95, 76, 'علبة', 140, 2, 1],
            ['زبدة فلاحي (كيلو)', 'BUT-01', 290, 240, 'كيلو', 70, 2, 4],
            ['بيض بلدي – طبق ٣٠', 'EGG-01', 165, 138, 'طبق', 150, 2, 0],
            ['بيبسي ١ لتر', 'BEV-01', 32, 26, 'زجاجة', 400, 3, 1],
            ['كوكاكولا ١ لتر', 'BEV-02', 32, 26, 'زجاجة', 400, 3, 1],
            ['عصير جهينة برتقال ١ لتر', 'BEV-03', 45, 36, 'علبة', 280, 3, 1],
            ['عصير لمار تفاح ١ لتر', 'BEV-04', 48, 39, 'علبة', 260, 3, 5],
            ['مياه معدنية ١.٥ لتر – دساني', 'BEV-05', 18, 14, 'زجاجة', 500, 3, 7],
            ['شاي مثلج خوخ ٥٠٠ مل', 'BEV-06', 22, 17, 'زجاجة', 300, 3, 1],
            ['مسحوق برسيل ٢.٥ كيلو', 'DET-01', 245, 198, 'كيس', 180, 4, 6],
            ['مسحوق أريال ٢ كيلو', 'DET-02', 195, 158, 'كيس', 190, 4, 6],
            ['صابون سائل فيري ١ لتر', 'DET-03', 85, 68, 'زجاجة', 220, 4, 0],
            ['كلور أبيض ٢ لتر – كلوريل', 'DET-04', 45, 34, 'زجاجة', 260, 4, 7],
            ['صابون نابلسي شاهين', 'DET-05', 18, 13, 'قطعة', 400, 4, 6],
            ['معطر جو فريدا ٣٠٠ مل', 'DET-06', 65, 51, 'علبة', 170, 4, 1],
            ['شامبو هيد آند شولدرز ٤٠٠ مل', 'CARE-01', 185, 148, 'زجاجة', 150, 6, 0],
            ['صابونة دوف ١٣٥ جم', 'CARE-02', 42, 33, 'قطعة', 300, 6, 0],
            ['معجون سيجنال ١٢٠ مل', 'CARE-03', 55, 43, 'علبة', 250, 6, 1],
            ['حفاضات بيبي جوي مقاس ٤ – ٥٨ قطعة', 'CARE-04', 385, 318, 'باكت', 90, 6, 0],
            ['مناديل فاين ٥٥٠ منديل', 'CARE-05', 48, 37, 'باكت', 280, 4, 7],
            ['فراخ مجمدة ١.٢ كيلو – الوطنية', 'FRZ-01', 135, 112, 'كيس', 130, 2, 3],
            ['لحمة مفرومة مجمدة ٥٠٠ جم', 'FRZ-02', 185, 152, 'علبة', 80, 2, 3],
            ['بسلة بالجزر مجمدة ٤٠٠ جم – بسمة', 'FRZ-03', 38, 30, 'كيس', 200, 1, 3],
            ['بطاطس نصف مقلية ٢.٥ كيلو', 'FRZ-04', 165, 134, 'كيس', 110, 1, 3],
            ['شيبسي عائلي – ليز', 'SNK-01', 25, 19, 'كيس', 450, 1, 0],
            ['بسكويت أوريو ٣٠٤ جم', 'SNK-02', 45, 35, 'علبة', 300, 1, 0],
            ['حلاوة طحينية ٥٠٠ جم – البوادي', 'SNK-03', 78, 62, 'علبة', 160, 0, 6],
        ];

        $catalog = array_slice($catalog, 0, $limit);
        $products = [];

        foreach ($catalog as $i => [$name, $sku, $price, $cost, $unit, $stock, $supIdx, $disIdx]) {
            $barcode = '62210030'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT);
            $p = MerchantProduct::firstOrCreate(
                ['team_id' => $team->id, 'barcode' => $barcode],
                [
                    'supplier_id' => $suppliers[$supIdx % count($suppliers)]->id,
                    'distributor_id' => $distributors[$disIdx % count($distributors)]->id,
                    'name' => $name,
                    'sku' => 'BRK-'.$sku,
                    'price' => $price,
                    'cost' => $cost,
                    'stock_quantity' => $stock,
                    'unit' => $unit,
                    'is_active' => true,
                    'description' => 'صنف مصري أصلي – توريد '.$suppliers[$supIdx % count($suppliers)]->name,
                ]
            );
            $products[] = $p;
        }

        $this->command->info("منتجات {$team->name}: ".count($products));

        return $products;
    }

    // ═══════════════════════ العملاء ═══════════════════════════════════════

    /** @return MerchantCustomer[] */
    protected function seedCustomers(Team $team, User $owner, string $tag, int $count): array
    {
        $first = ['أحمد', 'محمد', 'محمود', 'مصطفى', 'إبراهيم', 'السيد', 'كريم', 'حسام', 'وليد', 'أشرف', 'عماد', 'هاني', 'تامر', 'شريف', 'خالد', 'رمضان', 'سعيد', 'فتحي', 'عادل', 'ياسر', 'منى', 'فاطمة', 'عائشة', 'هبة', 'دينا', 'سارة', 'نور', 'مريم', 'الحاجة زينب', 'أم محمد'];
        $fathers = ['محمد', 'أحمد', 'السيد', 'عبد الله', 'إبراهيم', 'حسن', 'علي', 'فؤاد', 'رمضان', 'سالم'];
        $families = ['المصري', 'حسن', 'علي', 'إبراهيم', 'الشرقاوي', 'البحيري', 'النجار', 'الحداد', 'عبد الرحمن', 'فؤاد', 'سالم', 'غانم', 'الخطيب', 'الشريف', 'بركات', 'عوض', 'حماد', 'الدسوقي', 'الفيومي', 'المنوفي', 'الصعيدي', 'القاضي', 'عبد النبي', 'أبو العلا', 'شعبان'];
        $areas = $tag === 'baraka-alex'
            ? ['سيدي بشر', 'العصافرة', 'المندرة', 'ميامي', 'فيكتوريا', 'باكوس', 'غبريال', 'السيوف', 'الفلكي', 'العوايد', 'محرم بك', 'كرموز']
            : ['شبرا مصر', 'مدينة نصر – عباس العقاد', 'فيصل – الطوابق', 'الهرم – مشعل', 'المعادي الجديدة', 'حلوان', 'إمبابة', 'بولاق الدكرور', 'المرج الجديدة', 'عين شمس', 'المطرية', 'حدائق القبة', 'الزاوية الحمرا', 'السيدة زينب', 'المنيل', 'الدقي', 'ميت عقبة', '٦ أكتوبر – الحي السادس', 'الشيخ زايد', 'التجمع الخامس', 'العبور', 'الشروق', 'مدينة السلام', 'النهضة', 'الخصوص', 'قليوب', 'الوراق', 'أوسيم', 'الخانكة', 'بهتيم'];

        $prefixes = ['010', '011', '012', '015'];
        $phoneSeq = $tag === 'baraka-alex' ? 70000000 : 10000000;
        $usedNames = [];
        $customers = [];
        $attempts = 0;

        while (count($customers) < $count && $attempts < $count * 20) {
            $attempts++;
            $name = $first[mt_rand(0, count($first) - 1)].' '.$fathers[mt_rand(0, count($fathers) - 1)].' '.$families[mt_rand(0, count($families) - 1)];
            if (isset($usedNames[$name])) {
                continue;
            }
            $usedNames[$name] = true;

            $phone = $prefixes[mt_rand(0, 3)].str_pad((string) ($phoneSeq += mt_rand(7919, 104729)), 8, '0', STR_PAD_LEFT);
            $phone = substr($phone, 0, 11);

            $customers[] = MerchantCustomer::firstOrCreate(
                ['team_id' => $team->id, 'phone' => $phone],
                [
                    'name' => $name,
                    'email' => mt_rand(0, 100) < 30 ? 'cust'.str_pad((string) count($customers), 3, '0', STR_PAD_LEFT).".{$tag}@gmail.com" : null,
                    'balance' => 0,
                    'credit_balance' => 0,
                    'is_active' => mt_rand(1, 100) > 4,
                ]
            );
        }

        // ربط بعض العملاء بحسابات مستخدمين (بوابة العملاء)
        $portalCount = min(8, count($customers));
        for ($i = 0; $i < $portalCount; $i++) {
            $c = $customers[$i * 3 % count($customers)];
            $email = 'portal'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT).".{$tag}@gmail.com";
            $u = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $c->name,
                    'password' => Hash::make('password'),
                    'role' => UserType::USER,
                    'currency' => 'EGP',
                    'phone' => $c->phone,
                    'address' => $areas[mt_rand(0, count($areas) - 1)],
                    'email_verified_at' => now(),
                ]
            );
            if (! $c->user_id) {
                $c->update(['user_id' => $u->id, 'email' => $c->email ?? $u->email]);
            }
        }

        $this->command->info("عملاء {$team->name}: ".count($customers));

        return $customers;
    }

    // ═══════════════════════ مشتريات (توريد مخزون) ══════════════════════════

    /**
     * @param MerchantProduct[] $products
     * @param Supplier[] $suppliers
     */
    protected function seedPurchases(Team $team, array $products, array $suppliers, int $count, int $daysBack): void
    {
        for ($i = 0; $i < $count; $i++) {
            /** @var MerchantProduct $product */
            $product = $products[mt_rand(0, count($products) - 1)];
            $qty = mt_rand(50, 250);
            $unitCost = round((float) $product->cost * (mt_rand(95, 105) / 100), 2);
            $date = $this->randomDate($daysBack);

            $movement = $this->stock->recordPurchase($team, $product->fresh(), $qty, $unitCost, null, 'توريد دوري من المورد');

            $total = round($qty * $unitCost, 2);
            $supplier = $suppliers[mt_rand(0, count($suppliers) - 1)]->fresh();
            $credit = ['account_code' => ChartAccountCodes::CASH_MAIN, 'credit_amount' => $total, 'description' => 'سداد نقدي للمورد'];
            if ($supplier->account_id && mt_rand(1, 100) <= 45) {
                $credit = ['account_id' => $supplier->account_id, 'credit_amount' => $total, 'description' => 'مستحق للمورد: '.$supplier->name, 'subledger_type' => Supplier::class, 'subledger_id' => $supplier->id];
                $supplier->increment('balance', $total);
            }

            $entry = $this->accounting->post(
                $team,
                [
                    ['account_code' => ChartAccountCodes::INVENTORY, 'debit_amount' => $total, 'description' => 'شراء بضاعة – '.$product->name],
                    $credit,
                ],
                'فاتورة شراء بضاعة – '.$product->name,
                MerchantProduct::class,
                $product->id,
                $date,
            );

            $movement->update(['journal_entry_id' => $entry->id]);
            $this->backdateRows('stock_movements', $movement->id, $date);
            $this->backdateJournal($entry->id, $date);
        }

        $this->command->info("مشتريات {$team->name}: {$count}");
    }

    // ═══════════════════════ المبيعات ══════════════════════════════════════

    /**
     * @param MerchantProduct[] $products
     * @param MerchantCustomer[] $customers
     * @param array $payAccounts
     * @param User[] $sellers
     * @return PosSale[]
     */
    protected function seedSales(Team $team, array $products, array $customers, array $payAccounts, array $sellers, int $count, int $daysBack): array
    {
        $notes = [
            'زبون محل دائم', 'توصيل لحد البيت', 'دليفري – التوصيل علينا', 'فاتورة عادية',
            'عميل جديد – الدفع كاش', 'بيع بسعر الجملة', 'خصم ٥٪ لزبون الجملة',
            'طلب تليفوني', 'عميل المحل من سنين', null, null, null,
            'فاتورة آخر اليوم', 'عرض آخر الشهر – أسعار مخفضة',
        ];

        $sales = [];
        for ($i = 0; $i < $count; $i++) {
            $date = $this->randomDate($daysBack);
            $r = mt_rand(1, 100);
            $type = $r <= 55 ? SalePaymentType::CASH : ($r <= 78 ? SalePaymentType::CREDIT : SalePaymentType::PARTIAL);

            $customer = null;
            if ($type !== SalePaymentType::CASH) {
                $customer = $this->randomActive($customers)->fresh();
            } elseif (mt_rand(1, 100) <= 30) {
                $customer = $this->randomActive($customers)->fresh(); // فاتورة نقدية لعميل مسجل
            }

            // أصناف الفاتورة
            $lines = [];
            $lineCount = $this->weighted(1, 5);
            $usedIdx = [];
            for ($l = 0; $l < $lineCount; $l++) {
                $pIdx = mt_rand(0, count($products) - 1);
                if (isset($usedIdx[$pIdx])) {
                    continue;
                }
                $usedIdx[$pIdx] = true;
                /** @var MerchantProduct $p */
                $p = $products[$pIdx]->fresh();
                $qty = in_array($p->unit, ['كيلو', 'كيلو غرام'], true)
                    ? mt_rand(1, 6) / 2
                    : mt_rand(1, 6);
                $lines[] = ['product' => $p, 'qty' => $qty];
            }
            if ($lines === []) {
                continue;
            }

            // ضمان توافر المخزون (توريد سريع قبل البيع عند اللزوم)
            foreach ($lines as $ln) {
                $this->ensureStock($team, $ln['product'], (float) $ln['qty'], $date);
            }

            $items = array_map(fn ($ln) => [
                'merchant_product_id' => $ln['product']->id,
                'product_name' => $ln['product']->name,
                'quantity' => $ln['qty'],
                'unit_price' => (float) $ln['product']->price,
            ], $lines);

            $total = array_sum(array_map(fn ($it) => $it['quantity'] * $it['unit_price'], $items));

            // رصيد فائض للعميل
            $creditApplied = 0.0;
            if ($customer && (float) $customer->credit_balance > 0 && mt_rand(1, 100) <= 30) {
                $creditApplied = round(min((float) $customer->credit_balance, $total * 0.5), 2);
            }

            // طريقة الدفع
            $methodRoll = mt_rand(1, 100);
            $paymentMethod = $methodRoll <= 60 ? 'cash' : ($methodRoll <= 78 ? 'bank_transfer' : 'card');
            $payAccountId = null;
            $reference = null;
            if ($paymentMethod === 'card') {
                $payAccountId = $payAccounts['card']->id;
                $reference = 'POS-'.str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
            } elseif ($paymentMethod === 'bank_transfer') {
                $which = mt_rand(1, 100);
                if ($which <= 55) {
                    $payAccountId = $payAccounts['instapay']->id;
                    $reference = 'INSTAPAY-'.str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
                } elseif ($which <= 80) {
                    $payAccountId = $payAccounts['wallet']->id;
                    $reference = 'VF-CASH-'.str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
                } else {
                    $payAccountId = $payAccounts['bank']->id;
                    $reference = 'TRX-'.str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
                }
            }

            $paidAmount = 0.0;
            if ($type === SalePaymentType::PARTIAL) {
                $paidAmount = round(($total - $creditApplied) * (mt_rand(30, 60) / 100), 2);
            }

            try {
                $sale = $this->sales->createSale(
                    $team,
                    $items,
                    $type,
                    $paidAmount,
                    $customer,
                    $paymentMethod,
                    $notes[mt_rand(0, count($notes) - 1)],
                    $payAccountId,
                    $reference,
                    $creditApplied,
                );
            } catch (\Throwable $e) {
                continue; // تخطي أي فاتورة متعارضة (مخزون/رصيد) بدل كسر التغذية
            }

            // توزيع البائع + التاريخ بأثر رجعي
            $seller = $sellers[mt_rand(0, count($sellers) - 1)];
            DB::table('pos_sales')->where('id', $sale->id)->update([
                'sold_by' => $seller->id,
                'created_at' => $date,
                'updated_at' => $date,
            ]);
            if (Schema::hasColumn('pos_sale_items', 'created_at')) {
                DB::table('pos_sale_items')->where('pos_sale_id', $sale->id)->update(['created_at' => $date, 'updated_at' => $date]);
            }
            $journalIds = JournalEntry::where('team_id', $team->id)
                ->where('reference_type', PosSale::class)
                ->where('reference_id', $sale->id)
                ->pluck('id')->all();
            foreach ($journalIds as $jid) {
                $this->backdateJournal($jid, $date);
            }
            DB::table('stock_movements')
                ->where('reference_type', PosSale::class)
                ->where('reference_id', $sale->id)
                ->update(['created_at' => $date, 'updated_at' => $date]);

            $sales[] = $sale;

            if (($i + 1) % 50 === 0) {
                $this->command->info("مبيعات {$team->name}: ".($i + 1)."/{$count}");
            }
        }

        $this->command->info("إجمالي مبيعات {$team->name}: ".count($sales));

        return $sales;
    }

    // ═══════════════════════ المرتجعات والاستبدال ═══════════════════════════

    /** @param PosSale[] $sales @param MerchantProduct[] $products */
    protected function seedReturns(Team $team, array $sales, array $products, int $returnsCount, int $exchangesCount): void
    {
        $reasons = ['defective', 'changed_mind', 'wrong_item', 'other'];
        $done = 0;
        $tries = 0;

        // مرتجعات بسيطة
        shuffle($sales);
        foreach ($sales as $sale) {
            if ($done >= $returnsCount || $tries > $returnsCount * 15) {
                break;
            }
            $tries++;
            $sale = $sale->fresh()->load('items.merchantProduct');
            if ($sale->items->isEmpty()) {
                continue;
            }

            $method = match ($sale->payment_type) {
                SalePaymentType::CREDIT => RefundMethod::REDUCE_RECEIVABLE,
                SalePaymentType::PARTIAL => RefundMethod::SPLIT_SETTLEMENT,
                default => mt_rand(1, 100) <= 80 ? RefundMethod::CASH : RefundMethod::CREDIT_NOTE,
            };

            $item = $sale->items[mt_rand(0, $sale->items->count() - 1)];
            $returnable = (float) $item->returnableQuantity();
            if ($returnable <= 0) {
                continue;
            }
            // لا نرجّع كامل الفاتورة غالباً حتى تظل قابلة للاستبدال لاحقاً
            $qty = min($returnable, mt_rand(1, 2));
            if ($sale->items->count() === 1 && $qty >= $returnable && mt_rand(1, 100) <= 70) {
                $qty = max(1, (int) floor($returnable / 2));
                if ($qty <= 0 || $qty > $returnable) {
                    continue;
                }
            }

            try {
                $ret = $this->returns->processReturn(
                    $team,
                    $sale,
                    [[
                        'pos_sale_item_id' => $item->id,
                        'merchant_product_id' => $item->merchant_product_id,
                        'product_name' => $item->product_name,
                        'quantity_returned' => $qty,
                        'unit_price' => (float) $item->unit_price,
                        'unit_cost' => $item->merchantProduct ? (float) $item->merchantProduct->cost : 0,
                        'return_reason' => $reasons[mt_rand(0, 3)],
                        'item_condition' => mt_rand(1, 100) <= 85 ? 'resellable' : 'damaged',
                    ]],
                    $method,
                    mt_rand(1, 100) <= 50 ? 'الزبون غيّر رأيه' : 'صنف فيه مشكلة – تم الفحص',
                );
            } catch (\Throwable $e) {
                continue;
            }

            $date = min(now(), Carbon::parse($sale->created_at)->addDays(mt_rand(1, 10))->setTime(mt_rand(10, 22), mt_rand(0, 59)));
            $this->backdateReturn($ret->id, $date);
            $done++;
        }

        // استبدال (على فواتير نقدية فقط + فرق يُسوّى نقداً)
        $doneEx = 0;
        $tries = 0;
        shuffle($sales);
        foreach ($sales as $sale) {
            if ($doneEx >= $exchangesCount || $tries > $exchangesCount * 25) {
                break;
            }
            $tries++;
            $sale = $sale->fresh()->load('items.merchantProduct');
            if ($sale->payment_type !== SalePaymentType::CASH || $sale->items->isEmpty()) {
                continue;
            }

            $item = $sale->items[mt_rand(0, $sale->items->count() - 1)];
            $returnable = (float) $item->returnableQuantity();
            if ($returnable < 1) {
                continue;
            }

            $alt = $products[mt_rand(0, count($products) - 1)]->fresh();
            if ($alt->id === $item->merchant_product_id) {
                continue;
            }

            $date = min(now(), Carbon::parse($sale->created_at)->addDays(mt_rand(1, 7))->setTime(mt_rand(10, 22), mt_rand(0, 59)));
            $this->ensureStock($team, $alt, 2, $date);

            try {
                $ret = $this->returns->processExchange(
                    $team,
                    $sale,
                    [[
                        'pos_sale_item_id' => $item->id,
                        'merchant_product_id' => $item->merchant_product_id,
                        'product_name' => $item->product_name,
                        'quantity_returned' => 1,
                        'unit_price' => (float) $item->unit_price,
                        'unit_cost' => $item->merchantProduct ? (float) $item->merchantProduct->cost : 0,
                        'return_reason' => 'wrong_item',
                        'item_condition' => 'resellable',
                    ]],
                    [[
                        'merchant_product_id' => $alt->id,
                        'product_name' => $alt->name,
                        'quantity' => 1,
                        'unit_price' => (float) $alt->price,
                        'unit_cost' => (float) $alt->cost,
                    ]],
                    RefundMethod::CASH,
                    'استبدال صنف بآخر حسب رغبة الزبون',
                );
            } catch (\Throwable $e) {
                continue;
            }

            $this->backdateReturn($ret->id, $date);
            $doneEx++;
        }

        $this->command->info("مرتجعات {$team->name}: {$done} + استبدال: {$doneEx}");
    }

    // ═══════════════════════ تحصيلات العملاء ═══════════════════════════════

    /**
     * @param MerchantCustomer[] $customers
     * @param array $payAccounts
     */
    protected function seedCustomerPayments(Team $team, array $customers, array $payAccounts, User $owner, int $count, int $daysBack): void
    {
        $notes = ['تحصيل جزء من الذمة', 'سداد فاتورة آجلة', 'تحصيل شهري – أول الشهر', 'دفعة على الحساب', 'سداد متأخرات', 'تحصيل مندوب'];
        $done = 0;
        $tries = 0;

        // ١) سداد مديونيات حقيقية أولاً
        $debtors = array_values(array_filter(
            array_map(fn ($c) => $c->fresh(), $customers),
            fn ($c) => (float) $c->balance > 0
        ));
        shuffle($debtors);

        foreach ($debtors as $customer) {
            if ($done >= $count || $tries > $count * 3) {
                break;
            }
            $tries++;
            $debt = (float) $customer->balance;
            if ($debt <= 0) {
                continue;
            }

            // أحياناً يدفع بزيادة فيتحول الفائض لرصيد مقدم
            $amount = mt_rand(1, 100) <= 20
                ? round($debt + mt_rand(50, 500), 2)
                : round($debt * (mt_rand(30, 100) / 100), 2);
            if ($amount < 5) {
                continue;
            }

            $this->makeCustomerPayment($team, $customer, $amount, $payAccounts, $owner, $notes, $daysBack);
            $done++;
        }

        // ٢) دفعات مقدمة (رصيد فائض) لبعض العملاء النشطين
        shuffle($customers);
        foreach ($customers as $customer) {
            if ($done >= $count) {
                break;
            }
            $customer = $customer->fresh();
            if (mt_rand(1, 100) > 25) {
                continue;
            }
            $this->makeCustomerPayment($team, $customer, mt_rand(200, 2000), $payAccounts, $owner, ['دفعة مقدمة – رصيد فائض', 'عربون بضاعة'], $daysBack, true);
            $done++;
        }

        $this->command->info("تحصيلات {$team->name}: {$done}");
    }

    /** @param string[] $notes */
    protected function makeCustomerPayment(Team $team, MerchantCustomer $customer, float $amount, array $payAccounts, User $owner, array $notes, int $daysBack, bool $prepaidOnly = false): void
    {
        $roll = mt_rand(1, 100);
        $method = $roll <= 55 ? 'cash' : ($roll <= 85 ? 'bank_transfer' : 'card');
        $accountId = null;
        $ref = null;
        if ($method === 'card') {
            $accountId = $payAccounts['card']->id;
            $ref = 'POS-'.str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
        } elseif ($method === 'bank_transfer') {
            $accountId = mt_rand(0, 1) ? $payAccounts['instapay']->id : $payAccounts['bank']->id;
            $ref = 'INSTAPAY-'.str_pad((string) mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
        }

        try {
            $payment = $this->sales->recordCustomerPayment(
                $team,
                $customer,
                $amount,
                $method,
                $accountId,
                $ref,
                $notes[mt_rand(0, count($notes) - 1)],
                $owner->id,
                $prepaidOnly,
            );
        } catch (\Throwable $e) {
            return;
        }

        $date = $this->randomDate((int) ($daysBack / 2));
        DB::table('merchant_customer_payments')->where('id', $payment->id)->update(['created_at' => $date, 'updated_at' => $date]);
        $journalIds = JournalEntry::where('team_id', $team->id)
            ->where('reference_type', MerchantCustomerPayment::class)
            ->where('reference_id', $payment->id)
            ->pluck('id')->all();
        foreach ($journalIds as $jid) {
            $this->backdateJournal($jid, $date);
        }
    }

    // ═══════════════════════ الجرد ═════════════════════════════════════════

    /** @param MerchantProduct[] $products */
    protected function seedInventoryCounts(Team $team, array $products, User $owner): void
    {
        // جرد مكتمل من الشهر الماضي (بدون ترحيل – للعرض)
        $lastMonth = now()->subMonth();
        $count = InventoryCount::firstOrCreate(
            ['team_id' => $team->id, 'count_number' => 'INV-00001'],
            [
                'count_date' => $lastMonth->toDateString(),
                'fiscal_year' => (int) $lastMonth->year,
                'status' => InventoryCountStatus::from('completed'),
                'notes' => 'الجرد الشهري – تم بمعرفة المحاسب والكاشير',
                'created_by' => $owner->id,
            ]
        );

        if ($count->items()->count() === 0) {
            $book = 0.0;
            $counted = 0.0;
            $sample = array_slice($products, 0, 30);
            foreach ($sample as $p) {
                $p = $p->fresh();
                $bookQty = (float) $p->stock_quantity;
                // فروقات جرد واقعية صغيرة (±)
                $diffRate = mt_rand(-300, 200) / 10000;
                $countedQty = max(0, round($bookQty * (1 + $diffRate), 2));
                $unitCost = (float) $p->cost;
                InventoryCountItem::create([
                    'inventory_count_id' => $count->id,
                    'merchant_product_id' => $p->id,
                    'product_name' => $p->name,
                    'unit' => $p->unit,
                    'book_quantity' => $bookQty,
                    'counted_quantity' => $countedQty,
                    'variance_quantity' => round($countedQty - $bookQty, 2),
                    'unit_cost' => $unitCost,
                    'book_value' => round($bookQty * $unitCost, 2),
                    'counted_value' => round($countedQty * $unitCost, 2),
                    'variance_value' => round(($countedQty - $bookQty) * $unitCost, 2),
                    'notes' => $countedQty != $bookQty ? 'فرق جرد – قيد المراجعة' : null,
                ]);
                $book += $bookQty * $unitCost;
                $counted += $countedQty * $unitCost;
            }
            $count->update([
                'total_book_value' => round($book, 2),
                'total_counted_value' => round($counted, 2),
                'variance_value' => round($counted - $book, 2),
            ]);
        }

        // جرد جارٍ حالياً (مسودة)
        InventoryCount::firstOrCreate(
            ['team_id' => $team->id, 'count_number' => 'INV-00002'],
            [
                'count_date' => now()->toDateString(),
                'fiscal_year' => (int) now()->year,
                'status' => InventoryCountStatus::from('in_progress'),
                'notes' => 'جرد مفاجئ على الأصناف سريعة الحركة',
                'created_by' => $owner->id,
            ]
        );
    }

    // ═══════════════════════ الموازنات ═════════════════════════════════════

    protected function seedBudgets(Team $team, User $owner): void
    {
        $budget = Budget::firstOrCreate(
            ['team_id' => $team->id, 'name' => 'ميزانية المحل الشهرية'],
            [
                'user_id' => $owner->id,
                'description' => 'مصاريف التشغيل الشهرية للمحل والمخزن',
                'period' => BudgetPeriod::MONTHLY,
                'total_limit' => 120000,
                'spent_amount' => 87500,
                'remaining_amount' => 32500,
                'start_date' => now()->startOfMonth()->toDateString(),
                'end_date' => now()->endOfMonth()->toDateString(),
                'alert_percentage' => 80,
                'is_active' => true,
                'auto_renew' => true,
            ]
        );

        $cats = [
            ['مشتريات بضاعة', 'توريد البضاعة من الموردين أسبوعياً', 80000, 64200, '🛒', '#16a34a'],
            ['إيجار المحل والمخزن', 'إيجار شهري ثابت', 15000, 15000, '🏠', '#dc2626'],
            ['مرتبات العمالة', 'الكاشير + عامل المخزن + المندوب', 12000, 9800, '👷', '#2563eb'],
            ['كهرباء ومياه وغاز', 'مرافق المحل والتلاجات', 4000, 3250, '💡', '#f59e0b'],
            ['مواصلات ونقل بضاعة', 'نقل من سوق العبور والموردين', 5000, 4100, '🚚', '#7c3aed'],
        ];

        foreach ($cats as $i => [$name, $desc, $limit, $spent, $icon, $color]) {
            BudgetCategory::firstOrCreate(
                ['team_id' => $team->id, 'budget_id' => $budget->id, 'name' => $name],
                [
                    'user_id' => $owner->id,
                    'description' => $desc,
                    'budget_limit' => $limit,
                    'spent_amount' => $spent,
                    'icon' => $icon,
                    'color' => $color,
                    'is_active' => true,
                    'sort_order' => $i,
                ]
            );
        }

        $alerts = [
            ['warning', 'تنبيه: مشتريات البضاعة تجاوزت ٨٠٪', 'صرفت ٦٤٬٢٠٠ من أصل ٨٠٬٠٠٠ جنيه لبند مشتريات البضاعة', 80, 64200, false],
            ['info', 'تم سداد إيجار الشهر', 'إيجار المحل والمخزن ١٥٬٠٠٠ جنيه – مدفوع بالكامل', 100, 15000, true],
            ['danger', 'خطر: بند الكهرباء قرب النفاد', 'فاتورة التلاجات عالية الشهر ده – ٣٬٢٥٠ من ٤٬٠٠٠', 81.25, 3250, false],
        ];
        foreach ($alerts as [$type, $title, $msg, $pct, $amount, $read]) {
            BudgetAlert::firstOrCreate(
                ['team_id' => $team->id, 'budget_id' => $budget->id, 'title' => $title],
                [
                    'user_id' => $owner->id,
                    'type' => BudgetAlertType::from($type),
                    'message' => $msg,
                    'trigger_percentage' => $pct,
                    'current_amount' => $amount,
                    'is_read' => $read,
                    'read_at' => $read ? now()->subDays(2) : null,
                ]
            );
        }
    }

    // ══════════════════ مشاركات كشوف الحساب والتحويلات ═════════════════════

    /**
     * @param MerchantCustomer[] $customers
     * @param array $payAccounts
     * @param User[] $staff
     */
    protected function seedSharesAndTransfers(Team $team, array $customers, array $payAccounts, User $owner, array $staff): void
    {
        $withUsers = array_values(array_filter($customers, fn ($c) => $c->fresh()->user_id));
        if (count($withUsers) < 4) {
            return;
        }

        $shares = [];
        foreach (array_slice($withUsers, 0, 4) as $i => $customer) {
            $customer = $customer->fresh();
            $user = User::find($customer->user_id);
            if (! $user) {
                continue;
            }
            $shares[] = MerchantCustomerStatementShare::firstOrCreate(
                ['team_id' => $team->id, 'merchant_customer_id' => $customer->id, 'user_id' => $user->id, 'is_active' => true],
                [
                    'shared_by' => $owner->id,
                    'shared_at' => now()->subDays(mt_rand(5, 40)),
                ]
            );
        }

        if (count($shares) < 3) {
            return;
        }

        // تحويل معلّق (تسوية ذمة)
        $c0 = MerchantCustomer::find($shares[0]->merchant_customer_id);
        MerchantCustomerFinancialTransfer::firstOrCreate(
            ['team_id' => $team->id, 'merchant_customer_id' => $c0->id, 'amount' => 1500, 'status' => CustomerFinancialTransferStatus::PENDING],
            [
                'statement_share_id' => $shares[0]->id,
                'submitted_by' => $shares[0]->user_id,
                'merchant_payment_account_id' => $payAccounts['instapay']->id,
                'payment_method' => 'bank_transfer',
                'purpose' => CustomerFinancialTransferPurpose::SETTLEMENT,
                'reference_number' => 'INSTAPAY-778899',
                'notes' => 'تحويل انستاباي – تسوية جزء من الذمة',
            ]
        );

        // تحويل مقبول (دفعة مقدمة) + تحصيل فعلي مربوط به
        $c1 = MerchantCustomer::find($shares[1]->merchant_customer_id)->fresh();
        $existing = MerchantCustomerFinancialTransfer::where('team_id', $team->id)
            ->where('merchant_customer_id', $c1->id)
            ->where('status', CustomerFinancialTransferStatus::APPROVED->value)
            ->first();
        if (! $existing) {
            $payment = $this->sales->recordCustomerPayment(
                $team, $c1, 2500, 'bank_transfer', $payAccounts['bank']->id,
                'TRX-445566', 'دفعة مقدمة من العميل عبر التطبيق', $owner->id, true,
            );
            MerchantCustomerFinancialTransfer::create([
                'team_id' => $team->id,
                'merchant_customer_id' => $c1->id,
                'statement_share_id' => $shares[1]->id,
                'submitted_by' => $shares[1]->user_id,
                'merchant_payment_account_id' => $payAccounts['bank']->id,
                'payment_method' => 'bank_transfer',
                'purpose' => CustomerFinancialTransferPurpose::PREPAID,
                'amount' => 2500,
                'reference_number' => 'TRX-445566',
                'notes' => 'دفعة مقدمة – رصيد فائض للعميل',
                'status' => CustomerFinancialTransferStatus::APPROVED,
                'reviewed_by' => $owner->id,
                'reviewed_at' => now()->subDays(3),
                'merchant_customer_payment_id' => $payment->id,
            ]);
        }

        // تحويل مرفوض
        $c2 = MerchantCustomer::find($shares[2]->merchant_customer_id);
        MerchantCustomerFinancialTransfer::firstOrCreate(
            ['team_id' => $team->id, 'merchant_customer_id' => $c2->id, 'amount' => 800, 'status' => CustomerFinancialTransferStatus::REJECTED],
            [
                'statement_share_id' => $shares[2]->id,
                'submitted_by' => $shares[2]->user_id,
                'payment_method' => 'cash',
                'purpose' => CustomerFinancialTransferPurpose::SETTLEMENT,
                'notes' => 'إيداع نقدي – بدون إيصال',
                'reviewed_by' => $owner->id,
                'reviewed_at' => now()->subDays(6),
                'rejection_reason' => 'رقم الإيصال غير واضح – برجاء إرفاق صورة واضحة للإيصال وإعادة الإرسال',
            ]
        );
    }

    // ═══════════════════════ البلاغات + إقفال ══════════════════════════════

    /** @param User[] $staff */
    protected function seedFeedback(Team $team, User $owner, array $staff): void
    {
        $rows = [
            ['اقتراح', 'طلب إضافة الدفع عن طريق انستاباي في نقطة البيع', 'معظم الزباين دلوقتي بتدفع انستاباي وفودافون كاش، ياريت يتضافوا كطرق دفع في شاشة الكاشير مع خانة رقم التحويل.', 'pending', null],
            ['مشكلة تقنية', 'مشكلة في طباعة الفواتير بالعربي', 'الطباعة بتطلع الحروف متقطعة على طابعة الـ ٨٠ مللي. جربنا من متصفحين مختلفين ونفس المشكلة.', 'reviewed', 'تم تحويل البلاغ لفريق الدعم الفني – برجاء تجربة اختيار طابعة ٨٠ مللي من الإعدادات مؤقتاً.'],
            ['اقتراح', 'تنبيه عند قرب نفاد صنف', 'ياريت النظام يبعت تنبيه لما مخزون أي صنف سريع الحركة ينزل عن ٢٠ قطعة عشان نلحق نطلب من المورد.', 'resolved', 'تم – التنبيهات شغالة من صفحة المخزون حسب حد إعادة الطلب لكل صنف.'],
            ['استفسار', 'استفسار عن كشف حساب عميل آجل', 'عايز أطبع كشف حساب لعميل آجل من أول السنة لحد النهاردة – أجيبه منين؟', 'resolved', 'من صفحة العملاء ← اختار العميل ← كشف الحساب ← حدد الفترة واطبع.'],
            ['مشكلة تقنية', 'رصيد عميل مش ظاهر بعد المرتجع', 'عملنا مرتجع برصيد دائن لعميل والرصيد الفائض مزادش. الفاتورة كانت نقدية.', 'pending', null],
        ];

        foreach ($rows as [$type, $title, $content, $status, $notes]) {
            $exists = SystemFeedback::where('team_id', $team->id)->where('title', $title)->first();
            if ($exists) {
                continue;
            }
            try {
                SystemFeedback::create([
                    'user_id' => mt_rand(0, 1) ? $owner->id : $staff[mt_rand(0, count($staff) - 1)]->id,
                    'team_id' => $team->id,
                    'type' => $type,
                    'title' => $title,
                    'content' => $content,
                    'status' => FeedbackStatus::from($status),
                    'admin_notes' => $notes,
                ]);
            } catch (\Throwable $e) {
                continue;
            }
        }
    }

    protected function seedFiscalDraft(Team $team, User $owner): void
    {
        FiscalYearClosing::firstOrCreate(
            ['team_id' => $team->id, 'fiscal_year' => (int) now()->subYear()->year],
            [
                'closing_date' => now()->subYear()->endOfYear()->toDateString(),
                'status' => 'draft',
                'notes' => 'مسودة إقفال السنة المالية الماضية – بانتظار مراجعة المحاسب',
                'closed_by' => $owner->id,
            ]
        );
    }

    // ═══════════════════════ أدوات مساعدة ══════════════════════════════════

    protected function randomDate(int $daysBack): Carbon
    {
        // توزيع يميل للحديث (الأيام الأخيرة أكثف)
        $r = mt_rand() / mt_getrandmax();
        $daysAgo = (int) ($daysBack * pow($r, 1.6));

        return Carbon::now()
            ->subDays($daysAgo)
            ->setTime(mt_rand(9, 23), mt_rand(0, 59), mt_rand(0, 59));
    }

    protected function weighted(int $min, int $max): int
    {
        // قيم وسطى أرجح (2-3 أصناف للفاتورة)
        $a = mt_rand($min, $max);
        $b = mt_rand($min, $max);

        return (int) round(($a + $b) / 2);
    }

    /** @param MerchantCustomer[] $customers */
    protected function randomActive(array $customers): MerchantCustomer
    {
        $active = array_values(array_filter($customers, fn ($c) => $c->is_active));
        if ($active === []) {
            $active = $customers;
        }

        return $active[mt_rand(0, count($active) - 1)];
    }

    protected function ensureStock(Team $team, MerchantProduct $product, float $needed, Carbon $date): void
    {
        $product = $product->fresh();
        if ((float) $product->stock_quantity >= $needed) {
            return;
        }

        $qty = (float) (ceil($needed * 8) + 60);
        $unitCost = (float) $product->cost;
        $movement = $this->stock->recordPurchase($team, $product, $qty, $unitCost, null, 'توريد سريع قبل البيع – نفاد متوقع');

        $entry = $this->accounting->post(
            $team,
            [
                ['account_code' => ChartAccountCodes::INVENTORY, 'debit_amount' => round($qty * $unitCost, 2), 'description' => 'توريد سريع – '.$product->name],
                ['account_code' => ChartAccountCodes::CASH_MAIN, 'credit_amount' => round($qty * $unitCost, 2), 'description' => 'سداد نقدي سريع للمورد'],
            ],
            'توريد سريع – '.$product->name,
            MerchantProduct::class,
            $product->id,
            $date,
        );

        $movement->update(['journal_entry_id' => $entry->id]);
        $this->backdateRows('stock_movements', $movement->id, $date);
        $this->backdateJournal($entry->id, $date);
    }

    protected function backdateJournal(int $entryId, Carbon $date): void
    {
        DB::table('journal_entries')->where('id', $entryId)->update([
            'entry_date' => $date->toDateString(),
            'posted_at' => $date,
            'created_at' => $date,
            'updated_at' => $date,
        ]);
        DB::table('journal_lines')->where('journal_entry_id', $entryId)->update([
            'created_at' => $date,
            'updated_at' => $date,
        ]);
    }

    protected function backdateRows(string $table, int $id, Carbon $date): void
    {
        $updates = ['updated_at' => $date];
        if (Schema::hasColumn($table, 'created_at')) {
            $updates['created_at'] = $date;
        }
        DB::table($table)->where('id', $id)->update($updates);
    }

    protected function backdateReturn(int $returnId, Carbon $date): void
    {
        DB::table('pos_sale_returns')->where('id', $returnId)->update(['created_at' => $date, 'updated_at' => $date]);

        $journalIds = DB::table('journal_entries')
            ->where('reference_type', 'App\\Models\\PosSaleReturn')
            ->where('reference_id', $returnId)
            ->pluck('id')->all();
        foreach ($journalIds as $jid) {
            $this->backdateJournal($jid, $date);
        }

        DB::table('stock_movements')
            ->where('reference_type', 'App\\Models\\PosSaleReturn')
            ->where('reference_id', $returnId)
            ->update(['created_at' => $date, 'updated_at' => $date]);
    }
}
