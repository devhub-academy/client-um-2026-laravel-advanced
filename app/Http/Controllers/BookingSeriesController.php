<?php

namespace App\Http\Controllers;

use App\Actions\CreateBookingSeries;
use App\Http\Requests\StoreBookingSeriesRequest;
use Illuminate\Http\RedirectResponse;

class BookingSeriesController extends Controller
{
    public function store(StoreBookingSeriesRequest $request, CreateBookingSeries $createSeries): RedirectResponse
    {
        $bookings = $createSeries->handle($request->user(), $request->facility(), $request->firstWeek(), $request->until());

        return redirect()->route('bookings.index')
            ->with('status', count($bookings).' weekly bookings received. An admin will confirm them shortly.');
    }
}
