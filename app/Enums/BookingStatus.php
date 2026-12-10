<?php

namespace App\Enums;

enum BookingStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    // The whole workflow in one place. Rejected, cancelled and no-show are final.
    public function canBecome(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Pending => [self::Approved, self::Rejected, self::Cancelled],
            self::Approved => [self::Cancelled, self::NoShow],
            self::Rejected, self::Cancelled, self::NoShow => [],
        }, true);
    }
}
