<?php

use App\Models\CalendarConnection;
use App\Models\User;
use App\Services\ExternalAvailability;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->person = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->person);
    $this->availability = route('interviews.availability');
    $this->free = ['calendars' => ['primary' => ['busy' => []]]];
    $this->tokens = ['access_token' => 'test-access', 'refresh_token' => 'test-refresh', 'expires_in' => 3600];
    Http::preventStrayRequests();
    config(['services.calendars.google' => ['client_id' => 'google-client', 'client_secret' => 'google-secret'],
        'services.calendars.microsoft' => ['client_id' => 'ms-client', 'client_secret' => 'ms-secret']]);
    $this->authorize = function ($name = 'google') {
        $url = $this->post(route('interviews.calendars.connect', $name))->assertRedirect()->headers->get('Location');
        parse_str(parse_url($url, PHP_URL_QUERY), $params);
        expect($params['redirect_uri'])->toBe(route('interviews.calendars.callback', $name))
            ->and($params['code_challenge_method'])->toBe('S256')
            ->and($url)->not->toContain('secret');

        return $params;
    };
});

test('Outlook pagination never leaks credentials or permits a partially checked booking', function () {
    CalendarConnection::forceCreate(['provider' => 'microsoft', 'user_id' => $this->person->id,
        'access_token' => 'private', 'refresh_token' => 'refresh', 'expires_at' => now()->addHour()]);
    Http::fake(['https://graph.microsoft.com/*' => Http::response(['value' => [], '@odata.nextLink' => 'https://example.org/more'])]);
    $this->postJson(route('interviews.calendars.check', 'microsoft'))->assertJsonValidationErrors('calendar');
    Http::assertSentCount(1);
});

test('a rejected refresh fails safely and deleting the account removes the grant', function () {
    CalendarConnection::forceCreate(['provider' => 'google', 'user_id' => $this->person->id,
        'access_token' => 'expired', 'refresh_token' => 'revoked', 'expires_at' => now()->subHour()]);
    Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);
    $this->postJson(route('interviews.calendars.check', 'google'))->assertJsonValidationErrors('calendar')->assertDontSee('invalid_grant');
    Http::assertSentCount(1);
    expect(CalendarConnection::sole()->failed_at)->not->toBeNull();
    $this->person->delete();
    expect(CalendarConnection::count())->toBe(0);
});

test('calendar consent verifies the grant once, encrypts both tokens and disconnects only the authenticated user', function () {
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response($this->tokens),
        'https://www.googleapis.com/calendar/v3/freeBusy' => Http::response($this->free),
    ]);
    $this->get($this->availability)->assertSee('Connect Google Calendar')->assertSee('Connect Microsoft Outlook');
    $grant = ($this->authorize)();
    expect($grant['scope'])->toBe('https://www.googleapis.com/auth/calendar.freebusy');
    $callback = $grant['redirect_uri'].'?state='.$grant['state'].'&code=one-time';
    $this->get($callback)->assertRedirect($this->availability)->assertSessionHasNoErrors();
    expect(session()->previousUrl())->not->toContain('one-time');
    $connection = CalendarConnection::sole();
    expect($connection->user_id)->toBe($this->person->id)
        ->and($connection->refresh_token)->toBe('test-refresh')
        ->and($connection->getRawOriginal('refresh_token'))->not->toContain('test-refresh')
        ->and($connection->getRawOriginal('access_token'))->not->toContain('test-access')
        ->and($connection->toJson())->not->toContain('token');
    Http::assertSent(fn ($r) => $r->url() === 'https://oauth2.googleapis.com/token' && $r['code'] === 'one-time'
        && rtrim(strtr(base64_encode(hash('sha256', $r['code_verifier'], true)), '+/', '-_'), '=') === $grant['code_challenge']);
    Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer test-access') && $r['items'] === [['id' => 'primary']]);
    $this->get($callback)->assertSessionHasErrors('calendar');
    Http::assertSentCount(2);
    $this->get($this->availability)->assertSee('Disconnect Google Calendar')->assertDontSee('test-refresh');
    $remove = route('interviews.calendars.disconnect', 'google');
    $this->actingAs(User::factory()->create()->assignRole('employer'))->delete($remove)->assertNotFound();
    config(['services.calendars.google.client_secret' => '']);
    $this->actingAs($this->person)->post(route('interviews.calendars.connect', 'google'))->assertNotFound();
    $this->delete($remove)->assertRedirect($this->availability);
    expect(CalendarConnection::count())->toBe(0);
});

test('invalid, expired or cross-account calendar callbacks never exchange a code', function () {
    Http::fake();
    $grant = ($this->authorize)();
    $this->get($grant['redirect_uri'].'?state=bad&code=x')->assertSessionHasErrors('calendar');
    $grant = ($this->authorize)();
    $this->travel(11)->minutes();
    $this->get($grant['redirect_uri'].'?state='.$grant['state'].'&code=x')->assertSessionHasErrors('calendar');
    $grant = ($this->authorize)();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($grant['redirect_uri'].'?state='.$grant['state'].'&code=x')
        ->assertSessionHasErrors('calendar');
    Http::assertNothingSent();
});

test('Outlook rotates refresh tokens and only busy events block times in UTC', function () {
    $event = ['start' => ['dateTime' => '2027-01-06T16:30:00.0000000', 'timeZone' => 'UTC'],
        'end' => ['dateTime' => '2027-01-06T17:00:00.0000000', 'timeZone' => 'UTC']];
    Http::fake([
        'https://login.microsoftonline.com/common/oauth2/v2.0/token' => Http::sequence()
            ->push($this->tokens)->push(['refresh_token' => 'rotated', 'access_token' => 'renewed'] + $this->tokens),
        'https://graph.microsoft.com/*' => Http::sequence()->push(['value' => []])->push(['value' => [
            ['showAs' => 'tentative'] + $event, ['showAs' => 'free'], ['isCancelled' => true],
        ]]),
    ]);
    $grant = ($this->authorize)('microsoft');
    expect($grant['scope'])->toBe('offline_access https://graph.microsoft.com/Calendars.ReadBasic');
    $this->get($grant['redirect_uri'].'?state='.$grant['state'].'&code=x')->assertSessionHasNoErrors();
    $this->travel(62)->minutes();
    $ids = [$this->person->id];
    $start = CarbonImmutable::parse('2027-01-06T16:00:00Z');
    $times = [$start, $start->addMinutes(15), $start->addHour()];
    expect(array_keys(ExternalAvailability::load($ids, $times)->filter($ids, $times, 30)))->toBe([0, 2])
        ->and(CalendarConnection::sole()->refresh_token)->toBe('rotated');
    Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer renewed')
        && $r['$select'] === 'start,end,showAs,isCancelled' && $r['startDateTime'] === '2027-01-06T15:00:00Z');
});

test('partial results fail closed and a failed reconnect preserves the previous grant', function () {
    $old = CalendarConnection::forceCreate(['provider' => 'google', 'user_id' => $this->person->id,
        'access_token' => 'old', 'refresh_token' => 'previous', 'expires_at' => now()->addHour()]);
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response($this->tokens),
        'https://www.googleapis.com/*' => Http::sequence()
            ->push(['calendars' => ['primary' => ['busy' => [], 'errors' => [['reason' => 'private']]]]])
            ->push(['calendars' => ['primary' => ['busy' => [['start' => 'invalid']]]]])->push($this->free),
    ]);
    $grant = ($this->authorize)();
    $this->get($grant['redirect_uri'].'?state='.$grant['state'].'&code=x')->assertSessionHasErrors('calendar');
    expect(CalendarConnection::sole()->refresh_token)->toBe('previous');
    $check = route('interviews.calendars.check', 'google');
    $this->postJson($check)->assertJsonValidationErrors('calendar');
    expect($old->refresh()->failed_at)->not->toBeNull();
    $this->postJson($check)->assertRedirect();
    expect($old->refresh()->failed_at)->toBeNull();
});

test('a new connection between lookup and confirmation requires another check', function () {
    $ids = [$this->person->id];
    $times = [CarbonImmutable::now()->addDay()];
    $snapshot = ExternalAvailability::load($ids, $times);
    CalendarConnection::forceCreate(['provider' => 'google', 'user_id' => $this->person->id,
        'access_token' => 'old', 'refresh_token' => 'previous', 'expires_at' => now()->addHour()]);
    $snapshot->ensureFree($ids, $times, 30);
})->throws(ValidationException::class, 'Calendar connections changed');
