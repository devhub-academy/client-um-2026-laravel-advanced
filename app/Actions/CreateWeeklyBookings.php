<?php

namespace App\Actions;

use App\Data\BookingData;
use App\Models\Booking;
use App\Models\Facility;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The same slot, once a week, for several weeks: every week or none.
 */
class CreateWeeklyBookings
{
    public function __construct(private CreateBooking $createBooking) {}

    /**
     * @return array<int, Booking>
     */
    public function handle(User $user, Facility $facility, BookingData $data, int $weeks): array
    {
        // One transaction for all weeks: a clash in week 3 rolls back weeks 1 and 2.
        // CreateBooking's mail and calendar jobs wait for the commit, so a rollback sends nothing.
        return DB::transaction(function () use ($user, $facility, $data, $weeks) {
            $bookings = [];

            for ($week = 0; $week < $weeks; $week++) {
                $startsAt = $data->startsAt->addWeeks($week);

                try {
                    // Each week goes through CreateBooking, so it meets every rule a single booking meets.
                    $bookings[] = $this->createBooking->handle($user, $facility, new BookingData(
                        $startsAt, $data->endsAt->addWeeks($week), $data->purpose, $data->attendees,
                    ));
                } catch (ValidationException $e) {
                    // The person needs to know which week failed, not only that one did.
                    throw ValidationException::withMessages([
                        'starts_at' => $startsAt->toDateString().': '.collect($e->errors())->flatten()->first(),
                    ]);
                }
            }

            return $bookings;
        });
    }
}
