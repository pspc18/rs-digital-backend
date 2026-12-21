<?php

namespace App\Enums;

enum BusinessRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Editor = 'editor';
    case Approver = 'approver';
    case Viewer = 'viewer';

    public function canManageBusiness(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    public function canManageMembers(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    public function canEditContent(): bool
    {
        return in_array($this, [self::Owner, self::Admin, self::Editor], true);
    }

    public function canApproveContent(): bool
    {
        return in_array($this, [self::Owner, self::Admin, self::Approver], true);
    }

    public function canPublish(): bool
    {
        return in_array($this, [self::Owner, self::Admin, self::Approver], true);
    }
}
