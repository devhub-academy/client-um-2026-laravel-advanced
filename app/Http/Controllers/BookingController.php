<?php

namespace App\Http\Controllers;

use App\Actions\CancelBooking;
use App\Actions\CreateBooking;
use App\Actions\CreateWeeklyBookings;
use App\Data\BookingData;
use App\Enums\BookingStatus;
use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $bookings = $request->user()->bookings()
            ->with('facility.building')
            ->orderByDesc('starts_at')
            ->paginate(15);

        return view('bookings.index', compact('bookings'));
    }

    public function store(StoreBookingRequest $request, CreateBooking $createBooking, CreateWeeklyBookings $createWeekly): RedirectResponse
    {
        $weeks = (int) $request->validated('repeat_weeks', 1);

        if ($weeks > 1) {
            $bookings = $createWeekly->handle($request->user(), $request->facility(), BookingData::from($request->validated()), $weeks);

            return redirect()->route('bookings.index')
                ->with('status', count($bookings).' weekly bookings received. An admin will confirm them shortly.');
        }

        $booking = $createBooking->handle($request->user(), $request->facility(), BookingData::from($request->validated()));

        return redirect()->route('bookings.show', $booking)
            ->with('status', 'Booking received. An admin will confirm it shortly.');
    }

    public function show(Booking $booking): View
    {
        $booking->load(['facility.building', 'user', 'approver', 'transitions.user']);

        return view('bookings.show', compact('booking'));
    }

    public function cancel(Request $request, Booking $booking, CancelBooking $cancelBooking): RedirectResponse
    {
        abort_unless($booking->user_id === $request->user()->id || $request->user()->isAdmin(), 403);

        $cancelBooking->handle($booking, $request->user());

        return redirect()->route('bookings.index')->with('status', 'Booking cancelled.');
    }

    public function checkIn(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->user_id === $request->user()->id, 403);

        // The same 15 minutes either side of the start that the no-show release counts from.
        $opens = $booking->starts_at->subMinutes(15);
        $closes = $booking->starts_at->addMinutes(15);

        if ($booking->status !== BookingStatus::Approved->value || now()->lt($opens) || now()->gt($closes)) {
            throw ValidationException::withMessages([
                'booking' => "You can check in to an approved booking between {$opens->format('H:i')} and {$closes->format('H:i')}.",
            ]);
        }

        $booking->forceFill(['checked_in_at' => $booking->checked_in_at ?? now()])->save();

        return back()->with('status', 'Checked in. Enjoy the room.');
    }
}
