<?php

namespace Database\Seeders;

use App\Models\Team;
use App\Services\ChartOfAccountsSyncService;
use Database\Seeders\Concerns\BulkSeeding;
use Illuminate\Database\Seeder;

/*
| Step 2/10 – Base chart of accounts per team (~60 structural accounts).
| Uses the app's own ChartOfAccountsSyncService so the tree (nested set)
| is identical to production. Sub-ledger leaves are appended in bulk
| by ArvilMasterSeeder with exact nested-set math.
*/
class ArvilChartSeeder extends Seeder
{
    use BulkSeeding;

    protected function seedOffset(): int
    {
        return 22;
    }

    public function run(): void
    {
        $this->initBulk();
        $sync = app(ChartOfAccountsSyncService::class);

        foreach (Team::all() as $team) {
            $sync->seedBaseTree($team);
            $this->command->info("chart: {$team->slug} OK");
        }
    }
}

