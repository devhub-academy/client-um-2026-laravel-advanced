<?php

namespace App\Console\Commands;

use App\Actions\ChangeBookingStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

#[Signature('bookings:release-no-shows')]
#[Description('Free the slot of approved bookings nobody checked in to, 15 minutes after the start')]
class ReleaseNoShows extends Command
{
    public function handle(ChangeBookingStatus $changeStatus): int
    {
        $released = 0;

        // The scheduler has no logged-in user, so the command sets each faculty itself, one at a time.
        foreach (Tenant::all() as $tenant) {
            $released += $tenant->execute(fn () => $this->release($changeStatus));
        }

        $this->info("Released {$released} no-shows.");

        return self::SUCCESS;
    }

    private function release(ChangeBookingStatus $changeStatus): int
    {
        // Only bookings still running: there is no slot to free once a booking has ended.
        $bookings = Booking::where('status', BookingStatus::Approved->value)
            ->whereNull('checked_in_at')
            ->where('starts_at', '<', now()->subMinutes(15))
            ->where('ends_at', '>', now())
            ->get();

        $released = 0;
        foreach ($bookings as $booking) {
            try {
                $changeStatus->handle($booking, BookingStatus::NoShow, null, 'No check-in within 15 minutes of the start');
                $released++;
            } catch (ValidationException) {
                // Another run, or the owner cancelling, changed it first. The status check makes a second run a no-op.
            }
        }

        return $released;
    }
}
