<?php

namespace Chikara\Tests\Support;

use Illuminate\Contracts\Auth\Authenticatable;

trait AllowsAllOperations
{
    public function canList(?Authenticatable $user): bool
    {
        return true;
    }

    public function canShow(?Authenticatable $user): bool
    {
        return true;
    }

    public function canCreate(?Authenticatable $user): bool
    {
        return true;
    }

    public function canStore(?Authenticatable $user): bool
    {
        return true;
    }

    public function canEdit(?Authenticatable $user): bool
    {
        return true;
    }

    public function canUpdate(?Authenticatable $user): bool
    {
        return true;
    }

    public function canInline(?Authenticatable $user): bool
    {
        return true;
    }

    public function canDelete(?Authenticatable $user): bool
    {
        return true;
    }

    public function canSoftDelete(?Authenticatable $user): bool
    {
        return true;
    }
}
