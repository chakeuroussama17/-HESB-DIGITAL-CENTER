<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Discussion;
use App\Services\DiscussionService;
use App\Services\Finance\PerformanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Discussions between HQ and companies.
 *  /discussions…        company users: their own company only
 *  /group/discussions…  CEO + HESB Admin: every company, can start and resolve
 */
class DiscussionController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $status = in_array($request->query('status'), ['open', 'resolved', 'all'], true) ? $request->query('status') : 'open';

        // Company filter is for HQ only; a company user is always pinned to their own company.
        $filterCompany = null;
        if ($user->isCompanyUser()) {
            $filterCompany = $user->company;
        } elseif ($request->filled('company')) {
            $filterCompany = Company::find((int) $request->query('company'));
        }

        $discussions = Discussion::visibleTo($user)
            ->with(['company:id,name,code,color', 'author:id,name,role', 'lastAuthor:id,name,role',
                'reads' => fn ($q) => $q->where('user_id', $user->id)])
            ->withCount('messages')
            ->when($filterCompany, fn ($q) => $q->where('company_id', $filterCompany->id))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByDesc('last_activity_at')
            ->paginate(20)->withQueryString();

        $counts = Discussion::visibleTo($user)
            ->when($filterCompany, fn ($q) => $q->where('company_id', $filterCompany->id))
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('discussions.index', [
            'discussions' => $discussions,
            'status' => $status,
            'counts' => $counts,
            'filterCompany' => $filterCompany,
            'companies' => $user->isGroupLevel() ? Company::active()->orderBy('name')->get(['id', 'name', 'code', 'color']) : collect(),
            'canStart' => $user->isGroupLevel(),
            // Prefill from a "Discuss" button on a dashboard gauge.
            'prefill' => [
                'company' => $filterCompany?->id,
                'metric' => array_key_exists((string) $request->query('metric'), PerformanceService::METRICS) ? $request->query('metric') : null,
                'year' => (int) $request->query('year', now()->year),
                'month' => (int) $request->query('month') ?: null,
            ],
            'metrics' => PerformanceService::METRICS,
        ]);
    }

    public function store(Request $request, DiscussionService $service): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')],
            'subject' => ['required', 'string', 'min:3', 'max:150'],
            'kind' => ['required', Rule::in(array_keys(Discussion::KINDS))],
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'metric' => ['nullable', Rule::in(array_keys(PerformanceService::METRICS))],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
        ]);
        $company = Company::findOrFail($data['company_id']);
        $this->authorize('startDiscussion', $company);

        $discussion = $service->start($company, $request->user(), $data);

        return redirect()->route('group.discussions.show', $discussion)->with('status', "Discussion started with {$company->name}. They'll see it on their dashboard.");
    }

    public function show(Request $request, Discussion $discussion, DiscussionService $service): View
    {
        $this->authorizeView($request, $discussion);
        $user = $request->user();
        $wasUnread = $discussion->isUnreadFor($user);
        $lastReadId = $discussion->lastReadMessageIdFor($user);

        $discussion->load(['company', 'author', 'resolver', 'messages.user']);
        $discussion->markReadBy($user);

        // "Now" next to the snapshot that was taken when the discussion started.
        $current = $discussion->snapshot && $discussion->metric
            ? $service->snapshot($discussion->company, $discussion->metric, $discussion->year, $discussion->month)
            : null;

        return view('discussions.show', [
            'discussion' => $discussion,
            'current' => $current,
            'newAfterId' => $wasUnread ? $lastReadId : null,
            'canReply' => $user->can('reply', $discussion),
            'canResolve' => $user->can('resolve', $discussion),
            'routes' => $this->routeNames($request),
        ]);
    }

    public function reply(Request $request, Discussion $discussion, DiscussionService $service): RedirectResponse
    {
        $this->authorizeView($request, $discussion);
        $this->authorize('reply', $discussion);
        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:5000']]);

        $service->reply($discussion, $request->user(), $data['body']);

        return redirect()->route($this->routeNames($request)['show'], $discussion)->withFragment('latest');
    }

    public function resolve(Request $request, Discussion $discussion, DiscussionService $service): RedirectResponse
    {
        $this->authorize('resolve', $discussion);
        $resolved = $request->boolean('resolved');
        $service->setResolved($discussion, $request->user(), $resolved);

        return back()->with('status', $resolved ? 'Marked as resolved.' : 'Reopened.');
    }

    /** A company user asking for another company's discussion gets a 404: its existence isn't revealed. */
    private function authorizeView(Request $request, Discussion $discussion): void
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $discussion), 404);
    }

    private function routeNames(Request $request): array
    {
        $prefix = $request->user()->isCompanyUser() ? 'discussions' : 'group.discussions';

        return ['index' => "{$prefix}.index", 'show' => "{$prefix}.show", 'reply' => "{$prefix}.reply"];
    }
}
