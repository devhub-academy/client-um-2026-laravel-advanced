<?php

use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-03-09 08:00');
    fakeCalendar();
});

it('books the same slot every week when asked to repeat it', function () {
    $f = faculty();

    $this->actingAs($f->staff)
        ->post('/bookings', bookingPayload($f->room, '2026-03-10 10:00', '2026-03-10 11:00', ['repeat_weeks' => 4]))
        ->assertSessionHasNoErrors();

    $bookings = Booking::where('user_id', $f->staff->id)->orderBy('starts_at')->get();

    expect($bookings->map(fn (Booking $booking) => $booking->starts_at->format('Y-m-d H:i'))->all())
        ->toBe(['2026-03-10 10:00', '2026-03-17 10:00', '2026-03-24 10:00', '2026-03-31 10:00'])
        ->and($bookings->pluck('facility_id')->unique()->all())->toBe([$f->room->id]);
});

it('books no week at all when one week clashes, and says which date', function () {
    $f = faculty();
    Booking::factory()->at('2026-03-24 10:30', '2026-03-24 11:30')->create([
        'facility_id' => $f->room->id, 'user_id' => $f->student->id,
    ]);

    $response = $this->actingAs($f->staff)
        ->post('/bookings', bookingPayload($f->room, '2026-03-10 10:00', '2026-03-10 11:00', ['repeat_weeks' => 4]))
        ->assertSessionHasErrors();

    expect(implode(' ', session('errors')->all()))->toContain('2026-03-24')
        ->and(Booking::where('user_id', $f->staff->id)->count())->toBe(0);
});

it('accepts between 1 and 14 weeks only', function (mixed $weeks) {
    $f = faculty();

    $this->actingAs($f->staff)
        ->post('/bookings', bookingPayload($f->room, '2026-03-10 10:00', '2026-03-10 11:00', ['repeat_weeks' => $weeks]))
        ->assertSessionHasErrors('repeat_weeks');

    expect(Booking::where('user_id', $f->staff->id)->count())->toBe(0);
})->with([0, 15]);
