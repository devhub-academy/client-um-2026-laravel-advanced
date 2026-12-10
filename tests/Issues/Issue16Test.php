<?php

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-03-09 08:00');
    fakeCalendar();
});

/**
 * @return array<string, string>
 */
function closedNextWeek(): array
{
    return ['starts_at' => '2026-03-16 00:00', 'ends_at' => '2026-03-20 23:59', 'reason' => 'Aircond repair'];
}

it('cancels every pending and approved booking in the closed days, and nothing else', function () {
    $f = faculty();
    $book = fn (string $start, string $end, array $attributes = []) => Booking::factory()->at($start, $end)->create(
        array_merge(['facility_id' => $f->room->id, 'user_id' => $f->staff->id], $attributes)
    );

    $pending = $book('2026-03-17 10:00', '2026-03-17 11:00', ['status' => 'pending']);
    $approved = $book('2026-03-18 14:00', '2026-03-18 15:00');
    $rejected = $book('2026-03-19 09:00', '2026-03-19 10:00', ['status' => 'rejected']);
    $later = $book('2026-03-23 10:00', '2026-03-23 11:00');
    $hall = $book('2026-03-17 10:00', '2026-03-17 11:00', ['facility_id' => $f->hall->id]);

    $this->actingAs($f->admin)
        ->post("/admin/facilities/{$f->room->uuid}/closures", closedNextWeek())
        ->assertSessionHasNoErrors();

    expect($pending->fresh()->status)->toBe('cancelled')
        ->and($approved->fresh()->status)->toBe('cancelled')
        ->and($rejected->fresh()->status)->toBe('rejected')
        ->and($later->fresh()->status)->toBe('approved')
        ->and($hall->fresh()->status)->toBe('approved');

    $this->actingAs($f->staff)->get("/bookings/{$approved->uuid}")->assertOk()->assertSee('Aircond repair');
});

it('emails each person once, even when one address does not work', function () {
    config(['queue.default' => 'database']);
    $f = faculty();
    $third = User::factory()->create(['tenant_id' => $f->tenant->id]);

    foreach ([[$f->staff, '2026-03-16 10:00'], [$f->student, '2026-03-17 10:00'], [$third, '2026-03-18 10:00']] as [$owner, $start]) {
        Booking::factory()->at($start, substr($start, 0, 11).'11:00')->create(['facility_id' => $f->room->id, 'user_id' => $owner->id]);
    }

    $delivered = unreliableMailServer([$f->staff->email => 1000]);

    $this->actingAs($f->admin)->post("/admin/facilities/{$f->room->uuid}/closures", closedNextWeek());
    workQueues();

    foreach ([$f->student, $third] as $owner) {
        $mails = collect($delivered)->where('to', $owner->email);

        expect($mails)->toHaveCount(1)
            ->and($mails->first()['body'])->toContain('Aircond repair');
    }
});

it('refuses new bookings while the facility is closed', function () {
    $f = faculty();

    $this->actingAs($f->admin)->post("/admin/facilities/{$f->room->uuid}/closures", closedNextWeek());

    $this->actingAs($f->staff)
        ->post('/bookings', bookingPayload($f->room, '2026-03-18 10:00', '2026-03-18 11:00'))
        ->assertSessionHasErrors();

    $this->actingAs($f->staff)
        ->post('/bookings', bookingPayload($f->room, '2026-03-23 10:00', '2026-03-23 11:00'))
        ->assertSessionHasNoErrors();

    expect(Booking::where('user_id', $f->staff->id)->pluck('starts_at')->map->format('Y-m-d')->all())->toBe(['2026-03-23']);
});

it("lets only the faculty's own admin close the facility", function () {
    $computing = faculty('Faculty of Computing');
    $engineering = faculty('Faculty of Engineering');
    $booking = Booking::factory()->at('2026-03-17 10:00', '2026-03-17 11:00')->create([
        'facility_id' => $computing->room->id, 'user_id' => $computing->staff->id,
    ]);

    $this->actingAs($engineering->admin)
        ->post("/admin/facilities/{$computing->room->uuid}/closures", closedNextWeek())
        ->assertNotFound();

    expect($booking->fresh()->status)->toBe('approved');

    $this->actingAs($computing->admin)
        ->post("/admin/facilities/{$computing->room->uuid}/closures", closedNextWeek())
        ->assertSessionHasNoErrors();

    expect($booking->fresh()->status)->toBe('cancelled');
});
