<?php

namespace App\Listeners;

use App\Enums\BookingStatus;
use App\Events\BookingStatusChanged;
use App\Mail\BookingDecided;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

// Queued: the admin who presses Approve or Reject does not wait for the mail server.
class SendBookingDecision implements ShouldQueue
{
    public function handle(BookingStatusChanged $event): void
    {
        // Only an admin's decision is mailed; cancellations and no-shows are not decisions.
        if (! in_array($event->status, [BookingStatus::Approved, BookingStatus::Rejected], true)) {
            return;
        }

        Mail::to($event->booking->user)->send(new BookingDecided($event->booking, $event->reason));
    }
}
