<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Discussion;
use App\Models\User;
use App\Services\Finance\PerformanceService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

final class DiscussionService
{
    public function __construct(private PerformanceService $performance) {}

    /**
     * @param  array{subject: string, kind: string, body: string, metric?: ?string, year?: ?int, month?: ?int}  $data
     */
    public function start(Company $company, User $author, array $data): Discussion
    {
        $metric = $data['metric'] ?? null;
        $year = $data['year'] ?? null;
        $month = $data['month'] ?? null;

        return DB::transaction(function () use ($company, $author, $data, $metric, $year, $month) {
            $now = now();
            $discussion = Discussion::create([
                'company_id' => $company->id,
                'user_id' => $author->id,
                'subject' => $data['subject'],
                'kind' => $data['kind'],
                'metric' => $metric,
                'year' => $metric ? $year : null,
                'month' => $metric ? $month : null,
                // Figures are taken from the server at posting time, never from the request.
                'snapshot' => $metric && $year ? $this->snapshot($company, $metric, $year, $month) : null,
                'status' => 'open',
                'last_activity_at' => $now,
                'last_message_by' => $author->id,
            ]);
            $message = $discussion->messages()->create(['user_id' => $author->id, 'body' => $data['body']]);
            $discussion->update(['last_message_id' => $message->id]);
            $discussion->markReadBy($author);
            AuditLog::record('discussion.started', $discussion, ['company_id' => $company->id, 'new' => $discussion->subject]);

            return $discussion;
        });
    }

    public function reply(Discussion $discussion, User $author, string $body): void
    {
        DB::transaction(function () use ($discussion, $author, $body) {
            $message = $discussion->messages()->create(['user_id' => $author->id, 'body' => $body]);
            $discussion->update(['last_activity_at' => now(), 'last_message_by' => $author->id, 'last_message_id' => $message->id]);
            $discussion->markReadBy($author);
        });
        AuditLog::record('discussion.replied', $discussion, ['company_id' => $discussion->company_id]);
    }

    public function setResolved(Discussion $discussion, User $by, bool $resolved): void
    {
        $discussion->update($resolved
            ? ['status' => 'resolved', 'resolved_by' => $by->id, 'resolved_at' => now(), 'last_activity_at' => now(), 'last_message_by' => $by->id]
            : ['status' => 'open', 'resolved_by' => null, 'resolved_at' => null, 'last_activity_at' => now(), 'last_message_by' => $by->id]);
        $discussion->markReadBy($by);
        AuditLog::record($resolved ? 'discussion.resolved' : 'discussion.reopened', $discussion, ['company_id' => $discussion->company_id]);
    }

    /**
     * The figure under discussion: YTD vs AMP to date, or one month's actual vs AMP.
     *
     * @return array{label: string, period: string, actual: ?string, amp: ?string, pct: ?string, taken_at: string}
     */
    public function snapshot(Company $company, string $metric, int $year, ?int $month = null): array
    {
        $d = $this->performance->dashboard(collect([$company]), $year);
        $label = PerformanceService::METRICS[$metric] ?? $metric;

        if ($month) {
            $actual = $d['chart']['series'][$metric]['actual'][$month - 1] ?? null;
            $amp = $d['chart']['series'][$metric]['amp'][$month - 1] ?? null;
            $pct = $actual !== null && $amp !== null && Money::cmp($amp, '0') > 0
                ? Money::percent($actual, $amp) : null;
            $period = date('M', mktime(0, 0, 0, $month, 1)).' '.$year;
        } else {
            $k = $d['kpis'][$metric];
            [$actual, $amp, $pct] = [$k['actual'], $k['amp'], $k['pct']];
            $period = 'YTD '.$year;
        }

        return compact('label', 'period', 'actual', 'amp', 'pct') + ['taken_at' => now()->toDateTimeString()];
    }
}
