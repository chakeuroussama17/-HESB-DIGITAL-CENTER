@php
    use App\Models\Discussion;
    use App\Support\Money;
    $user = auth()->user();
    [$kindLabel, $kindClass, $kindIcon] = Discussion::KINDS[$discussion->kind] ?? Discussion::KINDS['note'];
    $roleTag = fn ($u) => $u === null ? 'Former user' : ($u->isCompanyUser() ? ($u->company?->code ?? 'Company') : $u->role->label());
    $snap = $discussion->snapshot;
    $messages = $discussion->messages;
    $newShown = false;
@endphp
<x-layouts.app :title="$discussion->subject" section="Discussions">
    <a href="{{ route($routes['index']) }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-ink-muted hover:text-brand-300">
        <x-icon name="arrow-right" class="size-3.5 rotate-180" /> All discussions
    </a>

    <section class="mt-3 bg-banner rounded-card p-6 text-white">
        <div class="flex flex-wrap items-start gap-4">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 text-xs font-bold text-white/80">
                        <span class="size-2.5 rounded-full" style="background: {{ $discussion->company->color }}"></span>{{ $discussion->company->name }}
                    </span>
                    <span class="badge bg-white/15 text-white"><x-icon :name="$kindIcon" class="size-3" />{{ $kindLabel }}</span>
                    @if ($discussion->isOpen())
                        <span class="badge bg-brand-300/25 text-brand-100">Open</span>
                    @else
                        <span class="badge bg-good/30 text-white"><x-icon name="check" class="size-3" /> Resolved</span>
                    @endif
                </div>
                <h2 class="mt-2 text-2xl font-bold">{{ $discussion->subject }}</h2>
                <p class="mt-1 text-xs text-white/60">
                    Started by {{ $discussion->author?->name ?? 'Former user' }} · {{ $discussion->created_at->format('j M Y, H:i') }}
                    @unless ($discussion->isOpen())
                        · resolved by {{ $discussion->resolver?->name }} {{ $discussion->resolved_at?->diffForHumans() }}
                    @endunless
                </p>
            </div>
            @if ($canResolve)
                <form method="POST" action="{{ route('group.discussions.resolve', $discussion) }}" class="ml-auto">
                    @csrf
                    <input type="hidden" name="resolved" value="{{ $discussion->isOpen() ? 1 : 0 }}">
                    <button class="btn {{ $discussion->isOpen() ? 'bg-white text-navy-900 hover:bg-brand-50' : 'bg-white/10 text-white border border-white/20 hover:bg-white/20' }}">
                        <x-icon :name="$discussion->isOpen() ? 'check' : 'unlock'" class="size-4" />
                        {{ $discussion->isOpen() ? 'Mark resolved' : 'Reopen' }}
                    </button>
                </form>
            @endif
        </div>
    </section>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        {{-- Conversation --}}
        <section class="xl:col-span-2 card" aria-label="Messages">
            <ol class="space-y-5">
                @foreach ($messages as $m)
                    @php
                        $mine = $m->user_id === $user->id;
                        $fromHq = $m->user && $m->user->isGroupLevel();
                        $isNew = $newAfterId !== null && ! $mine && $m->id > $newAfterId;
                    @endphp
                    @if ($isNew && ! $newShown)
                        @php $newShown = true; @endphp
                        <li class="flex items-center gap-3 text-[11px] font-bold uppercase tracking-wider text-bad" aria-label="New messages">
                            <span class="h-px flex-1 bg-bad/40"></span> New <span class="h-px flex-1 bg-bad/40"></span>
                        </li>
                    @endif
                    <li @class(['flex gap-3', 'flex-row-reverse' => $mine]) @if ($loop->last) id="latest" @endif>
                        <span @class(['grid place-items-center size-9 shrink-0 rounded-control text-xs font-bold',
                            'bg-banner text-brand-200' => $fromHq, 'bg-brand-300 text-white' => ! $fromHq])>
                            {{ \Illuminate\Support\Str::of($m->user?->name ?? '?')->explode(' ')->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->join('') }}
                        </span>
                        <div @class(['max-w-[80%] min-w-0', 'text-right' => $mine])>
                            <p class="text-xs">
                                <span class="font-bold">{{ $mine ? 'You' : ($m->user?->name ?? 'Former user') }}</span>
                                <span class="{{ $fromHq ? 'badge-brand' : 'badge-muted' }} !py-0.5 !px-1.5 !text-[9px] mx-1">{{ $roleTag($m->user) }}</span>
                                <span class="text-ink-muted" title="{{ $m->created_at->format('j M Y H:i') }}">{{ $m->created_at->diffForHumans() }}</span>
                            </p>
                            <div @class([
                                'mt-1 inline-block text-left rounded-card px-4 py-3 text-sm leading-relaxed break-words',
                                'bg-brand-300 text-white rounded-tr-md' => $mine,
                                'bg-card-muted text-ink rounded-tl-md' => ! $mine,
                            ])>{!! nl2br(e($m->body)) !!}</div>
                        </div>
                    </li>
                @endforeach
            </ol>

            <div class="mt-6 pt-5 border-t border-line">
                @if ($canReply)
                    <form method="POST" action="{{ route($routes['reply'], $discussion) }}" class="flex flex-col gap-3">
                        @csrf
                        <label for="reply" class="sr-only">Your reply</label>
                        <textarea id="reply" name="body" required maxlength="5000" rows="3" class="field-sm !h-auto py-2"
                                  placeholder="{{ $user->isCompanyUser() ? 'Reply to HQ…' : 'Reply to '.$discussion->company->name.'…' }}">{{ old('body') }}</textarea>
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-[11px] text-ink-muted">Only {{ $discussion->company->name }} and HQ (CEO, HESB Admin) can see this conversation.</p>
                            <button class="btn-primary"><x-icon name="send" class="size-4" /> Send</button>
                        </div>
                    </form>
                @else
                    <p class="text-sm text-ink-muted flex items-center gap-2">
                        <x-icon name="lock" class="size-4" /> This discussion is resolved. {{ $canResolve ? 'Reopen it to continue.' : 'Ask HQ to reopen it if you need to add something.' }}
                    </p>
                @endif
            </div>
        </section>

        {{-- Context: the figure under discussion, then vs now --}}
        <aside class="space-y-6">
            @if ($snap)
                @php
                    $fmt = fn ($v) => $v === null ? '–' : Money::format($v);
                    $delta = $current && $current['actual'] !== null && $snap['actual'] !== null ? Money::sub($current['actual'], $snap['actual']) : null;
                @endphp
                <section class="card">
                    <p class="eyebrow">The figure being discussed</p>
                    <h3 class="mt-1 text-base font-bold">{{ $snap['label'] }} · {{ $snap['period'] }}</h3>
                    <table class="mt-4 w-full text-sm tabular">
                        <thead>
                            <tr><th class="th !px-0"></th><th class="th text-right">When posted</th><th class="th text-right !pr-0">Now</th></tr>
                        </thead>
                        <tbody>
                            <tr><td class="td !px-0 text-ink-muted">Actual</td><td class="td text-right">{{ $fmt($snap['actual']) }}</td><td class="td text-right !pr-0 font-bold">{{ $fmt($current['actual'] ?? null) }}</td></tr>
                            <tr><td class="td !px-0 text-ink-muted">AMP</td><td class="td text-right">{{ $fmt($snap['amp']) }}</td><td class="td text-right !pr-0">{{ $fmt($current['amp'] ?? null) }}</td></tr>
                            <tr><td class="td !px-0 text-ink-muted">% of AMP</td><td class="td text-right">{{ $snap['pct'] === null ? '–' : $snap['pct'].'%' }}</td><td class="td text-right !pr-0 font-bold">{{ ($current['pct'] ?? null) === null ? '–' : $current['pct'].'%' }}</td></tr>
                        </tbody>
                    </table>
                    @if ($delta !== null && ! Money::isZero($delta))
                        @php $up = Money::cmp($delta, '0') > 0; @endphp
                        <p class="mt-3 text-xs font-bold {{ $up ? 'text-good' : 'text-bad' }} inline-flex items-center gap-1">
                            <x-icon :name="$up ? 'trend-up' : 'trend-down'" class="size-3.5" />
                            {{ $up ? '+' : '' }}{{ Money::format($delta) }} since this was posted
                        </p>
                    @elseif ($delta !== null)
                        <p class="mt-3 text-xs text-ink-muted">No change since this was posted.</p>
                    @endif
                    <p class="mt-2 text-[11px] text-ink-muted">Snapshot taken {{ \Carbon\Carbon::parse($snap['taken_at'])->format('j M Y, H:i') }} · RM '000</p>
                </section>
            @endif

            <section class="card">
                <p class="eyebrow">Participants</p>
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach ($messages->pluck('user')->filter()->unique('id') as $p)
                        <li class="flex items-center gap-2">
                            <span class="size-2 rounded-full {{ $p->isGroupLevel() ? 'bg-navy-700' : 'bg-brand-300' }}"></span>
                            {{ $p->name }} <span class="text-xs text-ink-muted">· {{ $roleTag($p) }}</span>
                        </li>
                    @endforeach
                </ul>
                @if ($user->isGroupLevel())
                    <a href="{{ route('group.companies.dashboard', $discussion->company) }}" class="mt-4 btn-ghost w-full">Open {{ $discussion->company->name }} dashboard</a>
                @endif
            </section>
        </aside>
    </div>
</x-layouts.app>
