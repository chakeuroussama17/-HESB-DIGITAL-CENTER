@php
    use App\Models\Discussion;
    $user = auth()->user();
    $hq = $user->isGroupLevel();
    $showRoute = $hq ? 'group.discussions.show' : 'discussions.show';
    $indexRoute = $hq ? 'group.discussions.index' : 'discussions.index';
    $tabs = ['open' => 'Open', 'resolved' => 'Resolved', 'all' => 'All'];
    $monthNames = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    $total = $counts->sum();
@endphp
<x-layouts.app title="Discussions" :section="$hq ? 'Group' : 'Company'">
    <section class="bg-banner rounded-card p-6 text-white">
        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-brand-200">{{ $hq ? 'Talk to the companies' : 'Messages from HQ' }}</p>
        <h2 class="mt-1 text-2xl font-bold">Discussions{{ $filterCompany && $hq ? ' · '.$filterCompany->name : '' }}</h2>
        <p class="mt-2 text-sm text-white/70 max-w-2xl">
            @if ($hq)
                Ask a company about a figure, flag an action or say well done. Each company sees only its own discussions and can reply.
            @else
                Questions and notes from the CEO and HESB Admin about {{ $user->company?->name }}. Only your company and HQ can see these.
            @endif
        </p>
    </section>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        {{-- List --}}
        <section class="xl:col-span-2 space-y-4">
            <div class="flex flex-wrap items-center gap-2">
                <nav class="card !p-1 flex gap-1" aria-label="Status">
                    @foreach ($tabs as $key => $label)
                        @php $n = $key === 'all' ? $total : ($counts[$key] ?? 0); @endphp
                        <a href="{{ request()->fullUrlWithQuery(['status' => $key, 'page' => null]) }}" @class([
                            'px-3 py-1.5 rounded-[10px] text-xs font-bold transition',
                            'bg-brand-300 text-white' => $status === $key,
                            'text-ink-muted hover:text-ink' => $status !== $key,
                        ]) @if ($status === $key) aria-current="page" @endif>{{ $label }} <span class="opacity-70">{{ $n }}</span></a>
                    @endforeach
                </nav>
                @if ($hq)
                    <form method="GET" class="ml-auto">
                        <input type="hidden" name="status" value="{{ $status }}">
                        <select name="company" class="field-sm !w-56" onchange="this.form.submit()" aria-label="Filter by company">
                            <option value="">All companies</option>
                            @foreach ($companies as $c)
                                <option value="{{ $c->id }}" @selected($filterCompany?->id === $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </form>
                @endif
            </div>

            @forelse ($discussions as $d)
                @php
                    $unread = $d->isUnreadFor($user);
                    [$kindLabel, $kindClass, $kindIcon] = Discussion::KINDS[$d->kind] ?? Discussion::KINDS['note'];
                @endphp
                <a href="{{ route($showRoute, $d) }}" @class([
                    'card !p-4 flex gap-4 items-start hover:shadow-pop transition group',
                    'ring-2 ring-brand-300/60' => $unread,
                ])>
                    <span class="icon-tile size-10 {{ $d->isOpen() ? 'bg-brand-300/15 text-brand-300' : 'bg-card-muted text-ink-muted' }}">
                        <x-icon :name="$d->isOpen() ? 'chat' : 'check'" class="size-5" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($hq)
                                <span class="inline-flex items-center gap-1.5 text-xs font-bold">
                                    <span class="size-2 rounded-full" style="background: {{ $d->company->color }}"></span>{{ $d->company->name }}
                                </span>
                            @endif
                            <span class="{{ $kindClass }}"><x-icon :name="$kindIcon" class="size-3" />{{ $kindLabel }}</span>
                            @if ($d->metric && $d->snapshot)
                                <span class="badge-muted">{{ $d->snapshot['label'] }} · {{ $d->snapshot['period'] }}</span>
                            @endif
                            @unless ($d->isOpen())<span class="badge-muted">Resolved</span>@endunless
                            @if ($unread)<span class="badge-bad">New</span>@endif
                        </div>
                        <p class="mt-1.5 font-bold truncate group-hover:text-brand-300">{{ $d->subject }}</p>
                        <p class="mt-0.5 text-xs text-ink-muted">
                            {{ $d->messages_count }} {{ \Illuminate\Support\Str::plural('message', $d->messages_count) }}
                            · last by {{ $d->lastAuthor?->name ?? 'someone' }}
                            · {{ $d->last_activity_at?->diffForHumans() }}
                        </p>
                    </div>
                    <x-icon name="arrow-right" class="size-4 mt-3 text-ink-muted group-hover:text-brand-300" />
                </a>
            @empty
                <div class="card text-center py-12">
                    <span class="icon-tile size-12 mx-auto bg-card-muted text-brand-300"><x-icon name="chat" class="size-6" /></span>
                    <p class="mt-3 font-bold">{{ $status === 'resolved' ? 'Nothing resolved yet' : 'No open discussions' }}</p>
                    <p class="text-sm text-ink-muted">{{ $hq ? 'Start one on the right, or use "Discuss" on any gauge of a company dashboard.' : 'When HQ asks something, it shows up here.' }}</p>
                </div>
            @endforelse

            <div>{{ $discussions->links() }}</div>
        </section>

        {{-- Start a discussion (HQ) / explainer (company) --}}
        <aside>
            @if ($canStart)
                <form method="POST" action="{{ route('group.discussions.store') }}" class="card space-y-4 xl:sticky xl:top-24" id="new">
                    @csrf
                    <div class="flex items-center gap-3">
                        <span class="icon-tile size-10 bg-brand-300 text-white"><x-icon name="plus" class="size-5" /></span>
                        <h3 class="text-base font-bold">Start a discussion</h3>
                    </div>

                    <div>
                        <label for="d-company" class="label !text-xs">Company</label>
                        <select id="d-company" name="company_id" required class="field-sm">
                            <option value="">Choose…</option>
                            @foreach ($companies as $c)
                                <option value="{{ $c->id }}" @selected((int) old('company_id', $prefill['company']) === $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <fieldset>
                        <legend class="label !text-xs">Type</legend>
                        <div class="grid grid-cols-2 gap-1.5">
                            @foreach (Discussion::KINDS as $key => [$label, $cls, $icon])
                                <label class="cursor-pointer">
                                    <input type="radio" name="kind" value="{{ $key }}" class="peer sr-only" @checked(old('kind', 'question') === $key)>
                                    <span class="flex items-center gap-1.5 rounded-control border border-line px-2.5 py-2 text-xs font-bold text-ink-muted peer-checked:border-brand-300 peer-checked:text-ink peer-checked:bg-brand-300/10 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-300">
                                        <x-icon :name="$icon" class="size-3.5" />{{ $label }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <div class="grid grid-cols-3 gap-2">
                        <div class="col-span-3">
                            <label for="d-metric" class="label !text-xs">About a figure <span class="font-normal text-ink-muted">(optional)</span></label>
                            <select id="d-metric" name="metric" class="field-sm">
                                <option value="">General</option>
                                @foreach ($metrics as $code => $label)
                                    <option value="{{ $code }}" @selected(old('metric', $prefill['metric']) === $code)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="d-year" class="label !text-xs">Year</label>
                            <input id="d-year" name="year" type="number" min="2000" max="2100" value="{{ old('year', $prefill['year']) }}" class="field-sm">
                        </div>
                        <div class="col-span-2">
                            <label for="d-month" class="label !text-xs">Period</label>
                            <select id="d-month" name="month" class="field-sm">
                                <option value="">Year to date</option>
                                @foreach ($monthNames as $m => $name)
                                    <option value="{{ $m }}" @selected((int) old('month', $prefill['month']) === $m)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <p class="col-span-3 text-[11px] text-ink-muted">The current figures are attached automatically, so everyone sees what you were looking at.</p>
                    </div>

                    <div>
                        <label for="d-subject" class="label !text-xs">Subject</label>
                        <input id="d-subject" name="subject" required maxlength="150" class="field-sm"
                               value="{{ old('subject', $prefill['metric'] ? $metrics[$prefill['metric']].' '.($prefill['month'] ? $monthNames[$prefill['month']].' ' : 'YTD ').$prefill['year'] : '') }}"
                               placeholder="e.g. Revenue below AMP in October">
                    </div>
                    <div>
                        <label for="d-body" class="label !text-xs">Message</label>
                        <textarea id="d-body" name="body" required maxlength="5000" rows="5" class="field-sm !h-auto py-2"
                                  placeholder="What would you like the company to explain or do?">{{ old('body') }}</textarea>
                    </div>
                    <button class="btn-primary w-full"><x-icon name="send" class="size-4" /> Send to company</button>
                </form>
            @else
                <div class="card space-y-3">
                    <span class="icon-tile size-10 bg-banner text-brand-200"><x-icon name="info" class="size-5" /></span>
                    <h3 class="text-base font-bold">How this works</h3>
                    <ul class="text-sm text-ink-muted space-y-2 list-disc ml-4">
                        <li>The CEO and HESB Admin start discussions about your figures.</li>
                        <li>Open one to read it and reply. HQ sees your reply straight away.</li>
                        <li>When the point is settled, HQ marks it resolved.</li>
                        <li>Only {{ $user->company?->name }} and HQ can see these messages.</li>
                    </ul>
                </div>
            @endif
        </aside>
    </div>
</x-layouts.app>
