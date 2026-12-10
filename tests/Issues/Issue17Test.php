<?php

use App\Models\Booking;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-03-10 08:00');
    fakeCalendar();
});

function tenOClock(object $faculty, ?User $owner = null, string $status = 'approved'): Booking
{
    return Booking::factory()->at('2026-03-10 10:00', '2026-03-10 11:00')->create([
        'facility_id' => $faculty->room->id, 'user_id' => ($owner ?? $faculty->staff)->id, 'status' => $status,
    ]);
}

it('lets the owner check in from 15 minutes before the start until 15 minutes after', function () {
    $f = faculty();
    $onTime = tenOClock($f);
    $late = Booking::factory()->at('2026-03-10 10:00', '2026-03-10 11:00')->create([
        'facility_id' => $f->hall->id, 'user_id' => $f->staff->id,
    ]);

    $this->travelTo('2026-03-10 09:44');
    $this->actingAs($f->staff)->post("/bookings/{$onTime->uuid}/check-in")->assertSessionHasErrors();

    $this->travelTo('2026-03-10 09:45');
    $this->actingAs($f->staff)->post("/bookings/{$onTime->uuid}/check-in")->assertSessionHasNoErrors();

    $this->travelTo('2026-03-10 10:16');
    $this->actingAs($f->staff)->post("/bookings/{$late->uuid}/check-in")->assertSessionHasErrors();

    $this->travelTo('2026-03-10 10:20');
    $this->artisan('bookings:release-no-shows')->assertSuccessful();

    expect($onTime->fresh()->status)->toBe('approved')
        ->and($late->fresh()->status)->toBe('no_show');
});

it('releases a no-show every five minutes, frees the slot, and does it only once', function () {
    $f = faculty();
    $booking = tenOClock($f);
    $pending = Booking::factory()->pending()->at('2026-03-10 10:00', '2026-03-10 11:00')->create([
        'facility_id' => $f->hall->id, 'user_id' => $f->student->id,
    ]);

    $this->travelTo('2026-03-10 10:14');
    $this->artisan('bookings:release-no-shows')->assertSuccessful();
    expect($booking->fresh()->status)->toBe('approved');

    $this->travelTo('2026-03-10 10:16');
    $this->artisan('bookings:release-no-shows')->assertSuccessful();
    $this->artisan('bookings:release-no-shows')->assertSuccessful();

    expect($booking->fresh()->status)->toBe('no_show')
        ->and($pending->fresh()->status)->toBe('pending')
        ->and(DB::table('booking_transitions')->where('booking_id', $booking->id)->where('to', 'no_show')->count())->toBe(1);

    $this->actingAs($f->student)
        ->post('/bookings', bookingPayload($f->room, '2026-03-10 10:30', '2026-03-10 11:00'))
        ->assertSessionHasNoErrors();

    $scheduled = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'bookings:release-no-shows'));

    expect($scheduled?->expression)->toBe('*/5 * * * *');
});

it('does not let anyone else check in to your booking', function () {
    $f = faculty();
    $other = faculty('Faculty of Engineering');
    $booking = tenOClock($f);

    $this->travelTo('2026-03-10 09:55');

    foreach ([$f->student, $other->staff] as $someoneElse) {
        $response = $this->actingAs($someoneElse)->post("/bookings/{$booking->uuid}/check-in");

        expect($response->status())->toBeIn([403, 404]);
    }

    $this->travelTo('2026-03-10 10:16');
    $this->artisan('bookings:release-no-shows')->assertSuccessful();

    expect($booking->fresh()->status)->toBe('no_show');
});
