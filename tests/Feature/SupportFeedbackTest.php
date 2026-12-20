<?php

use App\Models\HelpArticle;
use App\Models\User;
use App\Services\TicketDesk;
use Database\Seeders\HelpCenterSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->freezeSecond();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->member = User::factory()->create()->assignRole('candidate');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->data = ['category' => 'account', 'priority' => 'normal', 'subject' => 'Help with my login', 'body' => 'Can you help with access?'];
    $this->ticket = app(TicketDesk::class)->create($this->member, $this->data);
});

test('only the requester can rate a completed ticket once and reports count ratings, resolution and article votes', function () {
    $ticket = $this->ticket;
    $url = route('support.rate', $ticket);
    $score = ['rating' => 4, 'revision' => $ticket->revision];
    $this->actingAs($this->member)->post($url, $score)->assertSessionHasErrors('rating');
    $this->travel(75)->minutes();
    $ticket->forceFill(['status' => 'resolved', 'resolved_at' => now()])->save();
    $this->actingAs($this->admin)->post($url, $score)->assertNotFound();
    $this->actingAs($this->member)->get(route('support.show', $ticket))->assertOk()->assertSee('How satisfied');
    $this->post($url, ['rating' => 8] + $score)->assertSessionHasErrors('rating');
    $this->post($url, $score)->assertSessionHas('notice');
    $this->post($url, ['rating' => 1] + $score)->assertSessionHasErrors('rating');
    $this->seed(HelpCenterSeeder::class);
    $article = HelpArticle::published()->firstOrFail();
    $this->post(route('help.feedback', $article->slug), ['helpful' => 1])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->get(route('admin.support.report'))->assertOk()->assertViewHas('resolution', '1h 15m')
        ->assertViewHas('satisfaction', '4.0 / 5')->assertViewHas('ratings', 1)->assertViewHas('open', 0)
        ->assertViewHas('articles', fn ($articles) => $articles->first()->helpful === 1);
});

test('guest feedback requires an active access grant and current revision', function () {
    $ticket = app(TicketDesk::class)->create(null, ['email' => 'guest@example.invalid', 'name' => 'Guest'] + $this->data);
    $ticket->forceFill(['status' => 'closed', 'verified_at' => now(), 'resolved_at' => now()])->save();
    $url = route('guest.support.rate', $ticket);
    $this->post($url, ['rating' => 5, 'revision' => 1])->assertNotFound();
    $this->withSession(['support.access.'.$ticket->reference => now()->addHour()->timestamp])->post($url, ['rating' => 4, 'revision' => 44])->assertSessionHasErrors('rating');
    $this->post($url, ['rating' => 5, 'revision' => $ticket->revision])->assertSessionHas('notice');
    expect($ticket->refresh()->rating)->toBe(5);
});
