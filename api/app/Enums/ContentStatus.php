<?php

namespace App\Enums;

enum ContentStatus: string
{
    case Draft = 'draft';
    case Generating = 'generating';
    case Generated = 'generated';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Scheduled = 'scheduled';
    case Publishing = 'publishing';
    case Published = 'published';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function isPublishable(): bool
    {
        return in_array($this, [self::Approved, self::Scheduled], true);
    }
}
