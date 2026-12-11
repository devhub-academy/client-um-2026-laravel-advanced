<?php

use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-14 08:00');
    fakeCalendar();
});

/**
 * Every Friday, 10:00 to 11:00, from 8 Jan to 29 Jan 2027: four Fridays.
 *
 * @return array<string, mixed>
 */
function fridaysInJanuary(object $f, array $overrides = []): array
{
    return array_merge([
        'facility' => $f->room->uuid,
        'weekday' => 5,
        'starts' => '10:00',
        'ends' => '11:00',
        'from' => '2027-01-08',
        'until' => '2027-01-29',
        'purpose' => 'Lecture',
        'attendees' => 10,
    ], $overrides);
}

it('books the same slot on that weekday every week from the first date to the last', function () {
    $f = faculty();

    $this->actingAs($f->staff)
        ->post('/booking-series', fridaysInJanuary($f, ['from' => '2027-01-06']))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $bookings = Booking::where('user_id', $f->staff->id)->orderBy('starts_at')->get();

    expect($bookings->map(fn (Booking $booking) => $booking->starts_at->format('Y-m-d H:i'))->all())
        ->toBe(['2027-01-08 10:00', '2027-01-15 10:00', '2027-01-22 10:00', '2027-01-29 10:00'])
        ->and($bookings->pluck('facility_id')->unique()->all())->toBe([$f->room->id]);
});

it('books no week at all when one week clashes, and names the date', function () {
    $f = faculty();
    Booking::factory()->at('2027-01-22 10:30', '2027-01-22 11:30')->create([
        'facility_id' => $f->room->id, 'user_id' => $f->student->id,
    ]);

    $this->actingAs($f->staff)
        ->post('/booking-series', fridaysInJanuary($f))
        ->assertSessionHasErrors();

    expect(implode(' ', session('errors')->all()))->toContain('22 Jan 2027')
        ->and(Booking::where('user_id', $f->staff->id)->count())->toBe(0);
});

it('refuses a series that ends before it starts or runs longer than a semester', function (string $until) {
    $f = faculty();

    $this->actingAs($f->staff)
        ->post('/booking-series', fridaysInJanuary($f, ['until' => $until]))
        ->assertSessionHasErrors('until');

    expect(Booking::count())->toBe(0);
})->with(['ends before it starts' => '2027-01-07', 'longer than 14 weeks' => '2027-06-30']);
