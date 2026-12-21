<?php

namespace App\Policies;

use App\Models\Business;
use App\Models\User;

class BusinessPolicy
{
    public function view(User $user, Business $business): bool
    {
        return $user->roleInBusiness($business) !== null;
    }

    public function update(User $user, Business $business): bool
    {
        return $user->roleInBusiness($business)?->canManageBusiness() ?? false;
    }

    public function manageMembers(User $user, Business $business): bool
    {
        return $user->roleInBusiness($business)?->canManageMembers() ?? false;
    }

    public function editContent(User $user, Business $business): bool
    {
        return $user->roleInBusiness($business)?->canEditContent() ?? false;
    }

    public function approveContent(User $user, Business $business): bool
    {
        return $user->roleInBusiness($business)?->canApproveContent() ?? false;
    }

    public function publishContent(User $user, Business $business): bool
    {
        return $user->roleInBusiness($business)?->canPublish() ?? false;
    }
}
