<?php

namespace App\Policies;

use App\Models\Discussion;
use App\Models\User;

/**
 * Discussions: HQ (CEO + HESB Admin) talks to any company; a company user sees and
 * replies to their own company's discussions only. Commenting is the one thing the
 * CEO may write — financial data stays read-only for the CEO.
 */
class DiscussionPolicy
{
    public function view(User $user, Discussion $discussion): bool
    {
        return $user->canViewCompany($discussion->company_id);
    }

    public function reply(User $user, Discussion $discussion): bool
    {
        return $discussion->isOpen() && $this->view($user, $discussion);
    }

    /** Resolve or reopen: HQ only. */
    public function resolve(User $user, Discussion $discussion): bool
    {
        return $user->isGroupLevel();
    }
}
