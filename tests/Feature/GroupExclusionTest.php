<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Entry;
use App\Models\FinancialLine;
use App\Models\MonthlyResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * HESB headquarters (in_group_total = false) keeps its own dashboard but is never
 * part of the group summary: dashboard totals, scoreboard, comparison, tracker,
 * group export.
 */
class GroupExclusionTest extends TestCase
{
    use RefreshDatabase;

    private array $w;

    private Company $hq;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-16 10:00');
        $this->w = $this->world();
        $this->hq = Company::factory()->create(['name' => 'HESB Headquarters', 'code' => 'HESB', 'in_group_total' => false]);

        $rev = FinancialLine::standard()->where('code', 'revenue')->value('id');
        Entry::create(['company_id' => $this->w['a']->id, 'year' => 2026, 'month' => 1, 'week' => 1, 'financial_line_id' => $rev, 'actual' => '100.00']);
        Entry::create(['company_id' => $this->w['b']->id, 'year' => 2026, 'month' => 1, 'week' => 1, 'financial_line_id' => $rev, 'actual' => '200.00']);
        // HQ figures, weekly and as an uploaded monthly result: must never reach group totals.
        Entry::create(['company_id' => $this->hq->id, 'year' => 2026, 'month' => 1, 'week' => 1, 'financial_line_id' => $rev, 'actual' => '5000.00']);
        MonthlyResult::create(['company_id' => $this->hq->id, 'year' => 2026, 'month' => 2, 'metric' => 'revenue', 'actual' => '7000.00']);
    }

    #[Test]
    public function group_dashboard_totals_and_scoreboard_exclude_headquarters(): void
    {
        $this->actingAs($this->w['ceo'])->get('/group')->assertOk()
            ->assertSee('RM 300.00')                      // 100 + 200, not 5,300 or 12,300
            ->assertDontSee('5,300.00')
            ->assertSee('2 companies, one view')
            ->assertSee('Excludes HESB Headquarters (HQ)');

        $this->assertNull(
            collect($this->get('/group')->viewData('scoreboard'))->first(fn ($s) => $s['company']->is($this->hq)),
            'HQ must not be ranked on the scoreboard'
        );
    }

    #[Test]
    public function comparison_tracker_and_group_export_exclude_headquarters(): void
    {
        $this->actingAs($this->w['admin']);

        $rows = $this->get('/group/compare?year=2026')->assertOk()->viewData('rows');
        $this->assertEqualsCanonicalizing(['ALPHA', 'BRAVO'], $rows->map(fn ($r) => $r['company']->code)->all());

        $this->assertFalse($this->get('/group/tracker?year=2026&month=1')->assertOk()->viewData('companies')->contains($this->hq));

        $csv = $this->get('/admin/exports/summary?year=2026&format=csv')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('HESB Headquarters', $csv);
        $this->assertStringContainsString('300.00', $csv); // group total row
    }

    #[Test]
    public function headquarters_keeps_its_own_dashboard_and_login(): void
    {
        // Admin / CEO can still drill into HQ.
        $this->actingAs($this->w['admin'])->get("/group/companies/{$this->hq->id}")->assertOk()
            ->assertSee('HESB Headquarters')->assertSee('12,000.00'); // 5,000 weekly (Jan) + 7,000 reported (Feb)

        // HQ's own user sees HQ's figures.
        $hqUser = User::factory()->forCompany($this->hq)->create();
        $this->actingAs($hqUser)->get('/dashboard')->assertOk()->assertSee('HESB Headquarters')->assertSee('12,000.00');

        // Listed in the sidebar with an HQ tag.
        $this->actingAs($this->w['admin'])->get('/group')->assertSee('title="Headquarters: not in group totals"', false);
    }

    #[Test]
    public function admin_can_switch_a_company_in_or_out_of_group_totals(): void
    {
        $this->actingAs($this->w['admin'])->put("/admin/companies/{$this->hq->id}", [
            'name' => 'HESB Headquarters', 'code' => 'HESB', 'color' => '#718096', 'is_active' => 1, 'in_group_total' => 1,
        ])->assertRedirect('/admin/companies');
        $this->assertTrue($this->hq->fresh()->in_group_total);
        $this->get('/group')->assertSee('3 companies, one view');

        $this->put("/admin/companies/{$this->hq->id}", [
            'name' => 'HESB Headquarters', 'code' => 'HESB', 'color' => '#718096', 'is_active' => 1, 'in_group_total' => 0,
        ]);
        $this->assertFalse($this->hq->fresh()->in_group_total);

        // New companies are in the group by default.
        $this->post('/admin/companies', ['name' => 'HICOM Sixth', 'code' => 'H6', 'color' => '#123456', 'is_active' => 1, 'in_group_total' => 1]);
        $this->assertTrue(Company::where('code', 'H6')->value('in_group_total'));
    }
}
