<?php

use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-14 08:00');
    fakeCalendar();
    DB::table('public_holidays')->insert(['date' => '2026-12-25', 'name' => 'Christmas Day']);
});

it('refuses a single booking on a public holiday in the API, and names the holiday', function () {
    $f = faculty();

    $response = $this->actingAs($f->staff, 'sanctum')
        ->postJson('/api/v1/bookings', bookingPayload($f->room, '2026-12-25 10:00', '2026-12-25 11:00'))
        ->assertUnprocessable();

    expect($response->getContent())->toContain('25 Dec 2026')->toContain('Christmas Day')
        ->and(Booking::count())->toBe(0);
});

it('refuses a single booking on a public holiday on the website too', function () {
    $f = faculty();

    $this->actingAs($f->staff)
        ->post('/bookings', bookingPayload($f->room, '2026-12-25 10:00', '2026-12-25 11:00'))
        ->assertSessionHasErrors();

    expect(implode(' ', session('errors')->all()))->toContain('Christmas Day')
        ->and(Booking::count())->toBe(0);
});

it('skips the public holiday in a weekly series, books the other weeks, and says which and why', function () {
    $f = faculty();

    $this->actingAs($f->staff)->followingRedirects()
        ->post('/booking-series', [
            'facility' => $f->room->uuid, 'weekday' => 5, 'starts' => '10:00', 'ends' => '11:00',
            'from' => '2026-12-18', 'until' => '2027-01-08', 'purpose' => 'Lecture', 'attendees' => 10,
        ])
        ->assertOk()
        ->assertSee('25 Dec 2026')
        ->assertSee('Christmas Day');

    expect(Booking::where('user_id', $f->staff->id)->orderBy('starts_at')->get()
        ->map(fn (Booking $booking) => $booking->starts_at->format('Y-m-d H:i'))->all())
        ->toBe(['2026-12-18 10:00', '2027-01-01 10:00', '2027-01-08 10:00']);
});
