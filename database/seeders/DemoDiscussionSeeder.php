<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Discussion;
use App\Models\User;
use App\Services\DiscussionService;
use Illuminate\Database\Seeder;

/** Two example discussions so the feature isn't empty in a fresh demo. Runs once. */
class DemoDiscussionSeeder extends Seeder
{
    public function run(DiscussionService $service): void
    {
        if (Discussion::exists()) {
            return;
        }
        $ceo = User::where('email', 'ceo@hesb.test')->first();
        $admin = User::where('email', 'admin@hesb.test')->first();
        $heng = Company::where('code', 'HENG')->first();
        $phn = Company::where('code', 'PHN')->first();
        if (! $ceo || ! $admin || ! $heng || ! $phn) {
            return;
        }

        $year = (int) now()->year;
        $d = $service->start($heng, $ceo, [
            'subject' => "PBT behind plan · YTD {$year}",
            'kind' => 'question',
            'metric' => 'pbt',
            'year' => $year,
            'body' => "PBT is running well below AMP this year.\nWhat is driving the gap, and what is the recovery plan for Q4?",
        ]);
        if ($hengUser = User::where('company_id', $heng->id)->first()) {
            $service->reply($d, $hengUser, 'Two large customers pushed orders into next quarter and material prices rose. Full recovery plan to follow by Friday.');
        }

        $k = $service->start($phn, $admin, [
            'subject' => 'Revenue ahead of AMP',
            'kind' => 'kudos',
            'metric' => 'total_revenue',
            'year' => $year,
            'body' => 'Great work: revenue is ahead of plan year to date. Keep the weekly forecasts coming.',
        ]);
        $service->setResolved($k, $admin, true);
    }
}
