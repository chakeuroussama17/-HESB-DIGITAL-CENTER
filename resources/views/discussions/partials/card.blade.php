@php
    use App\Models\Discussion;
    $hq = $user->isGroupLevel();
    $showRoute = $hq ? 'group.discussions.show' : 'discussions.show';
@endphp
<section class="mt-6 card" aria-labelledby="discussions-title">
    <header class="flex flex-wrap items-center gap-3">
        <span class="icon-tile size-10 bg-banner text-brand-200"><x-icon name="chat" class="size-5" /></span>
        <div>
            <h3 id="discussions-title" class="text-lg font-bold leading-tight">{{ $hq ? 'Discussions with '.$company->name : 'Messages from HQ' }}</h3>
            <p class="text-xs text-ink-muted">{{ $openDiscussions }} open · only {{ $company->name }} and HQ can see these</p>
        </div>
        <div class="ml-auto flex gap-2">
            <a href="{{ $discussionsUrl }}" class="btn-ghost">All discussions</a>
            @if ($user->can('startDiscussion', $company))
                <a href="{{ route('group.discussions.index', ['company' => $company->id]) }}#new" class="btn-primary"><x-icon name="plus" class="size-4" /> Start discussion</a>
            @endif
        </div>
    </header>

    @if ($discussions->isEmpty())
        <p class="mt-4 text-sm text-ink-muted">
            {{ $hq ? 'No discussions yet. Use "Discuss" on a gauge above to ask about a specific figure.' : 'No messages from HQ right now.' }}
        </p>
    @else
        <ul class="mt-4 grid gap-3 md:grid-cols-2">
            @foreach ($discussions as $d)
                @php
                    $unread = $d->isUnreadFor($user);
                    [$kindLabel, $kindClass, $kindIcon] = Discussion::KINDS[$d->kind] ?? Discussion::KINDS['note'];
                @endphp
                <li>
                    <a href="{{ route($showRoute, $d) }}" @class([
                        'flex gap-3 rounded-card border p-3 transition hover:border-brand-300',
                        'border-brand-300 bg-brand-300/5' => $unread,
                        'border-line' => ! $unread,
                    ])>
                        <span class="{{ $kindClass }} !p-1.5 self-start"><x-icon :name="$kindIcon" class="size-3.5" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2">
                                <span class="font-bold text-sm truncate">{{ $d->subject }}</span>
                                @if ($unread)<span class="badge-bad !py-0.5 !text-[9px] shrink-0">New</span>@endif
                                @unless ($d->isOpen())<span class="badge-muted !py-0.5 !text-[9px] shrink-0">Resolved</span>@endunless
                            </span>
                            <span class="block text-xs text-ink-muted mt-0.5">{{ $kindLabel }} · {{ $d->lastAuthor?->name }} · {{ $d->last_activity_at?->diffForHumans() }}</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
