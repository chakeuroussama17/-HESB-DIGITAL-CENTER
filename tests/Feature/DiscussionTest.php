<?php

namespace Tests\Feature;

use App\Models\AmpTarget;
use App\Models\Discussion;
use App\Models\Entry;
use App\Models\FinancialLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * HQ (CEO / HESB Admin) ↔ company discussions. Each company sees only its own;
 * the CEO can comment but still can't touch data.
 */
class DiscussionTest extends TestCase
{
    use RefreshDatabase;

    private array $w;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-16 10:00');
        $this->w = $this->world();
    }

    private function start(string $who = 'admin', string $company = 'a', array $extra = []): Discussion
    {
        $this->actingAs($this->w[$who])->post('/group/discussions', $extra + [
            'company_id' => $this->w[$company]->id,
            'subject' => 'Revenue below plan',
            'kind' => 'question',
            'body' => "Why is October behind?\nPlease explain.",
        ])->assertRedirect();

        return Discussion::latest('id')->firstOrFail();
    }

    #[Test]
    public function hq_starts_a_discussion_the_company_sees_it_unread_and_replies(): void
    {
        $d = $this->start();
        $this->assertSame($this->w['a']->id, $d->company_id);

        // Company A: listed, unread badge in the sidebar, on the dashboard card.
        $this->actingAs($this->w['userA']);
        $this->get('/discussions')->assertOk()->assertSee('Revenue below plan')->assertSee('New');
        $this->get('/dashboard')->assertOk()->assertSee('Messages from HQ')->assertSee('Revenue below plan')->assertSee('aria-label="1 unread"', false);

        // Opening marks it read; the message keeps its line break and is escaped.
        $this->get("/discussions/{$d->id}")->assertOk()->assertSee('Why is October behind?<br />', false);
        $this->get('/dashboard')->assertDontSee('aria-label="1 unread"', false);

        $this->post("/discussions/{$d->id}/replies", ['body' => 'Customer <b>shutdown</b> for two weeks.'])
            ->assertRedirect("/discussions/{$d->id}#latest");
        $this->assertSame(2, $d->messages()->count());

        // Admin now has an unread reply; CEO too (never opened it).
        $this->actingAs($this->w['admin'])->get('/group')->assertSee('aria-label="1 unread"', false);
        $this->get("/group/discussions/{$d->id}")->assertOk()
            ->assertSee('Customer &lt;b&gt;shutdown&lt;/b&gt;', false)   // no HTML injection
            ->assertSee('ALPHA');                                           // company tag on the reply
    }

    #[Test]
    public function other_companies_cannot_see_or_reply_to_a_discussion(): void
    {
        $d = $this->start();

        $this->actingAs($this->w['userB']);
        $this->get('/discussions')->assertOk()->assertDontSee('Revenue below plan');
        $this->get("/discussions/{$d->id}")->assertNotFound();
        $this->post("/discussions/{$d->id}/replies", ['body' => 'sneaky'])->assertNotFound();
        $this->get("/group/discussions/{$d->id}")->assertForbidden();
        $this->get('/group/discussions?company='.$this->w['a']->id)->assertForbidden();
        $this->assertSame(1, $d->messages()->count());
    }

    #[Test]
    public function company_users_cannot_start_or_resolve_discussions(): void
    {
        $this->actingAs($this->w['userA']);
        $this->post('/group/discussions', ['company_id' => $this->w['a']->id, 'subject' => 'x', 'kind' => 'note', 'body' => 'x'])->assertForbidden();
        $this->assertSame(0, Discussion::count());

        $d = $this->start();
        $this->actingAs($this->w['userA'])->post("/group/discussions/{$d->id}/resolve", ['resolved' => 1])->assertForbidden();
        $this->assertTrue($d->fresh()->isOpen());
    }

    #[Test]
    public function ceo_can_comment_and_resolve_but_still_cannot_touch_data(): void
    {
        $d = $this->start('ceo', 'b');
        $this->assertSame($this->w['ceo']->id, $d->user_id);

        $this->post("/group/discussions/{$d->id}/resolve", ['resolved' => 1])->assertRedirect();
        $this->assertFalse($d->fresh()->isOpen());

        // Resolved: the company can no longer reply; reopening allows it again.
        $this->actingAs($this->w['userB'])->post("/discussions/{$d->id}/replies", ['body' => 'late'])->assertForbidden();
        $this->actingAs($this->w['ceo'])->post("/group/discussions/{$d->id}/resolve", ['resolved' => 0]);
        $this->actingAs($this->w['userB'])->post("/discussions/{$d->id}/replies", ['body' => 'now ok'])->assertRedirect();

        // Data stays read-only for the CEO.
        $rev = FinancialLine::standard()->where('code', 'revenue')->value('id');
        $this->actingAs($this->w['ceo'])->put("/group/companies/{$this->w['b']->id}/entries/2026/11", ['cells' => [$rev => [1 => ['actual' => '1']]]])->assertForbidden();
    }

    #[Test]
    public function the_figure_snapshot_comes_from_the_server_and_shows_then_vs_now(): void
    {
        $rev = FinancialLine::standard()->where('code', 'revenue')->value('id');
        AmpTarget::create(['company_id' => $this->w['a']->id, 'year' => 2026, 'month' => 1, 'financial_line_id' => $rev, 'amount' => '1000.00']);
        Entry::create(['company_id' => $this->w['a']->id, 'year' => 2026, 'month' => 1, 'week' => 1, 'financial_line_id' => $rev, 'actual' => '800.00']);

        // A forged snapshot in the request is ignored.
        $d = $this->start('admin', 'a', ['metric' => 'total_revenue', 'year' => 2026, 'month' => 1, 'snapshot' => ['actual' => '999999']]);
        $this->assertSame('800.00', $d->snapshot['actual']);
        $this->assertSame('1000.00', $d->snapshot['amp']);
        $this->assertSame('80.00', $d->snapshot['pct']);
        $this->assertSame('Jan 2026', $d->snapshot['period']);

        // Figures change afterwards: the thread shows both.
        Entry::where('company_id', $this->w['a']->id)->update(['actual' => '950.00']);
        $this->actingAs($this->w['userA'])->get("/discussions/{$d->id}")->assertOk()
            ->assertSee('When posted')->assertSee('800.00')->assertSee('950.00')->assertSee('+150.00 since this was posted');
    }

    #[Test]
    public function gauges_offer_discuss_links_to_hq_only(): void
    {
        $this->actingAs($this->w['admin'])->get("/group/companies/{$this->w['a']->id}")->assertOk()
            ->assertSee('metric=ebitda', false)->assertSee('Start discussion');
        $this->actingAs($this->w['userA'])->get('/dashboard')->assertOk()
            ->assertDontSee('metric=ebitda', false)->assertDontSee('Start discussion');
    }
}
