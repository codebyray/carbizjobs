<?php

use App\Enums\NoticeTopic;
use App\Jobs\DeliverNotice;
use App\Models\AdminAuditEvent;
use App\Models\CandidateCertification;
use App\Models\CertificationReview;
use App\Models\User;
use App\Notifications\PortalNotice;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->freezeSecond();
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->owner = User::factory()->create(['name' => 'Sam Candidate'])->assignRole('candidate');
    $this->library = route('candidate.certifications.index');
    $this->queue = route('admin.certification-reviews.index');
    $this->fields = ['name' => 'A5', 'kind' => 'ase', 'visibility' => 'private', 'expires_on' => today()->addWeek()->toDateString()];
    $this->pdf = "%PDF-1.4\nPrivate proof\n%%EOF";
    $this->actingAs($this->owner)->post($this->library, $this->fields + [
        'file' => UploadedFile::fake()->createWithContent('secret.pdf', $this->pdf),
    ])->assertSessionHasNoErrors();
    $this->item = CandidateCertification::sole();
    $this->edit = route('candidate.certifications.update', $this->item);
    $this->submit = route('candidate.certifications.reviews.store', $this->item);
    $this->consent = ['consent' => 1, 'consent_version' => CertificationReview::CONSENT_VERSION];
    $this->post($this->submit, ['revision' => 1] + $this->consent)->assertSessionHasNoErrors();
    $this->case = CertificationReview::sole();
    $this->inspect = route('admin.certification-reviews.inspect', $this->case);
    $this->document = route('admin.certification-reviews.document', $this->case);
    $this->history = route('admin.certification-reviews.history', $this->case);
    $this->decide = route('admin.certification-reviews.decide', $this->case);
    $this->decision = ['decision' => 'approved', 'feedback' => 'Message for Sam', 'internal_note' => 'Staff eyes only'];
    $this->actingAs($this->admin);
});

test('inspection requires dedicated staff access and never includes the reviewer’s own requests', function () {
    $this->get(route('admin.dashboard'))->assertSee($this->queue);
    $this->get($this->queue)->assertOk()->assertSee($this->inspect)->assertDontSee('Sam Candidate')
        ->assertDontSee('secret.pdf')->assertDontSee('ASE A5')->assertDontSee($this->document);
    $limited = User::factory()->create()->givePermissionTo(['admin.access', 'candidates.view', 'audit.view']);
    $this->actingAs($limited)->get(route('admin.dashboard'))->assertDontSee($this->queue);
    foreach ([$limited, $this->owner, User::factory()->create()->assignRole('employer')] as $user) {
        $this->actingAs($user)->get($this->queue)->assertForbidden();
        $this->post($this->inspect)->assertForbidden();
        $this->get($this->document)->assertForbidden();
        $this->post($this->history)->assertForbidden();
        $this->patch($this->decide, $this->decision)->assertForbidden();
    }
    $this->owner->assignRole('admin');
    $this->actingAs($this->owner)->get($this->queue)->assertOk()->assertDontSee($this->inspect);
    $this->post($this->inspect)->assertNotFound();
    $this->get($this->document)->assertNotFound();
    $this->post($this->history)->assertNotFound();
    $this->patch($this->decide, $this->decision)->assertNotFound();
    $this->assertDatabaseCount('admin_audit_events', 0);
});

test('only the reviewer who previewed the consented evidence can decide and each access is audited', function () {
    $this->post($this->inspect)->assertOk()->assertSee('ASE A5')->assertSee('Sam Candidate')->assertSee($this->document)
        ->assertDontSee('secret.pdf')->assertDontSee($this->item->path)->assertHeaderContains('Cache-Control', 'no-store');
    $this->patch($this->decide, $this->decision)->assertSessionHasErrors('decision');
    $this->get($this->document)->assertOk()->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline')->assertHeaderContains('Cache-Control', 'no-store')->assertContent($this->pdf);
    $second = User::factory()->create()->givePermissionTo(['admin.access', 'certifications.review']);
    $this->actingAs($second)->patch($this->decide, $this->decision)->assertSessionHasErrors('decision');
    $this->get($this->document)->assertOk();
    $this->actingAs($this->admin)->from($this->queue)->patch($this->decide, $this->decision)
        ->assertRedirect($this->queue)->assertSessionHasNoErrors()->assertSessionHas('notice');
    $case = $this->case->refresh();
    expect($case->status)->toBe('approved')->and($case->reviewer_id)->toBe($this->admin->id)
        ->and($case->reviewed_at->eq(now()))->toBeTrue()->and($case->hasCurrentConsent())->toBeFalse()
        ->and($case->getRawOriginal('feedback'))->not->toContain('Message for Sam')
        ->and($case->getRawOriginal('internal_note'))->not->toContain('Staff eyes only');
    $this->get($this->queue)->assertDontSee($this->inspect);
    $this->get($this->queue.'?status=approved')->assertSee($this->history)->assertDontSee($this->inspect)->assertDontSee('Staff eyes only');
    $this->get($this->document)->assertNotFound();
    $this->post($this->inspect)->assertNotFound();
    $this->post($this->history)->assertOk()->assertSee('Staff eyes only')->assertSee('Message for Sam')->assertDontSee($this->document);
    $this->actingAs($second)->patch($this->decide, ['decision' => 'declined'] + $this->decision)->assertNotFound();
    expect(AdminAuditEvent::orderBy('id')->pluck('action')->all())->toBe([
        'credential-inspect', 'credential-preview', 'credential-preview', 'credential-approved', 'credential-history',
    ]);
    $event = AdminAuditEvent::whereAction('credential-approved')->sole();
    $this->actingAs($this->admin)->get(route('admin.audit.show', $event))->assertOk()
        ->assertSee($this->queue.'?review='.$case->id)->assertDontSee('Message for Sam')->assertDontSee('Staff eyes only')->assertDontSee('secret.pdf');
    $this->actingAs($this->owner)->get($this->library)->assertSee('Document reviewed')->assertSee('Message for Sam')
        ->assertDontSee('Staff eyes only')->assertDontSee('Request review');
    $this->post($this->submit, ['revision' => 3] + $this->consent)->assertSessionHasErrors('review');
    $this->put($this->edit, ['revision' => 3, 'visibility' => 'profile'] + $this->fields)->assertSessionHasNoErrors();
    expect($case->refresh()->superseded_at)->toBeNull();
    $this->put($this->edit, ['revision' => 4, 'name' => 'B2'] + $this->fields)->assertSessionHasNoErrors();
    expect($case->refresh()->superseded_at)->not->toBeNull();
    $this->get($this->library)->assertDontSee('Document reviewed')->assertSee('Request review');
});

test('negative decisions require a candidate message and allow a corrected submission with new consent', function (string $decision) {
    $this->get($this->document)->assertOk();
    $this->patch($this->decide, ['decision' => 'verified'])->assertSessionHasErrors('decision');
    $this->from($this->document)->patch($this->decide, ['decision' => $decision])->assertRedirect($this->queue)->assertSessionHasErrors('feedback');
    $this->patch($this->decide, ['decision' => $decision] + $this->decision)->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get($this->library)->assertSee(CertificationReview::DECISIONS[$decision])
        ->assertSee('Message for Sam')->assertDontSee('Staff eyes only')->assertDontSee('Request review');
    $this->put($this->edit, ['revision' => 3, 'name' => 'A6'] + $this->fields)->assertSessionHasNoErrors();
    $this->post($this->submit, ['revision' => 4])->assertSessionHasErrors('consent');
    $this->post($this->submit, ['revision' => 4] + $this->consent)->assertSessionHasNoErrors();
    $new = $this->item->refresh()->latestReview;
    expect($new->status)->toBe('pending')->and($this->case->refresh()->status)->toBe($decision);
    $this->actingAs($this->admin)->post($this->history)->assertSee('#'.$new->id)->assertSee('Staff eyes only');
    $this->get($this->document)->assertNotFound();
    $this->patch(route('admin.certification-reviews.decide', $new), $this->decision)->assertSessionHasErrors('decision');
})->with(['declined', 'needs_info']);

test('open reviews stop serving evidence and accepting decisions after consent or eligibility changes', function (string $change) {
    $this->get($this->document)->assertOk();
    $this->actingAs($this->owner);
    match ($change) {
        'withdrawal' => $this->delete($this->submit.'/'.$this->case->id)->assertSessionHasNoErrors(),
        'edit' => $this->put($this->edit, ['revision' => 2, 'name' => 'L1'] + $this->fields)->assertSessionHasNoErrors(),
        'expiry' => $this->travel(8)->days(),
        'damage' => Storage::disk('local')->put($this->item->path, 'damaged'),
        'lost access' => $this->owner->removeRole('candidate'),
        'deletion' => $this->delete($this->edit, ['revision' => 2])->assertSessionHasNoErrors(),
    };
    $this->actingAs($this->admin)->post($this->inspect)->assertNotFound();
    $this->get($this->document)->assertNotFound();
    $this->patch($this->decide, $this->decision)->assertNotFound();
    $this->assertDatabaseMissing('admin_audit_events', ['action' => 'credential-approved']);
    if ($change !== 'damage') {
        $this->get($this->queue)->assertDontSee($this->inspect);
    }
})->with(['withdrawal', 'edit', 'expiry', 'damage', 'lost access', 'deletion']);

test('review notices are private, permission-aware and skip stale requests', function () {
    $pending = $this->admin->notifications()->whereTopic(NoticeTopic::CertificationQueue->value)->sole();
    expect(json_encode($pending->data))->not->toContain('Sam Candidate', 'A5', 'secret.pdf');
    $this->get($this->document)->assertOk();
    $this->patch($this->decide, $this->decision)->assertSessionHasNoErrors();
    (new DeliverNotice($pending->id))->handle();
    expect($pending->refresh()->mail_status)->toBe('skipped');
    $notice = $this->owner->notifications()->whereTopic(NoticeTopic::CertificationDecision->value)->sole();
    expect(json_encode($notice->data))->not->toContain('Message for Sam', 'Staff eyes only', 'secret.pdf');
    (new DeliverNotice($notice->id))->handle();
    Notification::assertSentTo($this->owner, PortalNotice::class);
});
