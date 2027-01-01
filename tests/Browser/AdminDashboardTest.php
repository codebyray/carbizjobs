<?php

use App\Models\User;
use App\Services\TicketDesk;
use Illuminate\Support\Facades\Notification;

test('dashboard tickets fit both screen sizes and open the staff conversation', function () {
    Notification::fake();
    $candidate = User::factory()->create()->assignRole('candidate');
    app(TicketDesk::class)->create($candidate, [
        'subject' => 'Question about applications', 'category' => 'applications',
        'priority' => 'normal', 'body' => 'My other question',
    ]);
    $ticket = app(TicketDesk::class)->create($candidate, [
        'subject' => 'Missing alert '.str_repeat('x', 110), 'priority' => 'high',
        'category' => 'search', 'body' => 'A private question about my alert',
    ]);
    $this->actingAs(User::factory()->create()->assignRole('admin'));

    $page = visit(route('admin.dashboard', absolute: false))->on()->mobile()
        ->assertSee('Recent support requests')->assertSee('High priority')->assertSee('Review queues')
        ->assertDontSee('A private question about my alert');
    foreach ([375, 1024, 1440] as $width) {
        $page->resize($width, 950)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
            ->assertScript('Array.from(document.querySelectorAll(".dashboard-ticket")).every(row => row.scrollWidth <= row.clientWidth)');
    }
    $page->resize(375, 850)->click('a.dashboard-ticket[href$="/'.$ticket->reference.'"]')->assertSee('Conversation')
        ->assertSee('A private question about my alert')->assertNoJavaScriptErrors();
});
