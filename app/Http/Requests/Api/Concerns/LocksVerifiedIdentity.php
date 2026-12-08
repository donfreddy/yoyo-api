<?php

namespace App\Http\Requests\Api\Concerns;

/** A driver's verified identity (name, date of birth, photo) is changed by support, not from the app. */
trait LocksVerifiedIdentity
{
    /** Put first in the identity fields' rules: they may not be sent once the user's identity is locked. */
    protected function lockedIdentity(): array
    {
        return $this->user()->identityLocked() ? ['prohibited'] : [];
    }

    /** One "contact support" message for a name, date of birth or photo sent while the identity is locked. */
    protected function lockedIdentityMessages(): array
    {
        $message = __('Your name, date of birth and photo were verified with your documents. Contact support to change them.');

        return ['name.prohibited' => $message, 'date_of_birth.prohibited' => $message, 'avatar.prohibited' => $message];
    }
}
