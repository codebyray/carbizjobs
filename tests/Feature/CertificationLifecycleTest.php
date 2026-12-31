<?php

use App\Enums\NoticeTopic;
use App\Jobs\DeliverNotice;
use App\Models\AdminAuditEvent;
use App\Models\CandidateCertification;
use App\Models\CertificationReview;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->freezeSecond();
    Notification::fake();
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->library = route('candidate.certifications.index');
    $this->proof = fn ($name) => UploadedFile::fake()->createWithContent($name.'.pdf', "%PDF-1.4\nPrivate $name\n%%EOF");
    $this->fields = ['kind' => 'ase', 'name' => 'A6', 'visibility' => 'employers', 'expires_on' => today()->addWeek()->toDateString()];
    $this->actingAs($this->candidate)->post($this->library, ['file' => ($this->proof)('old')] + $this->fields)->assertSessionHasNoErrors();
    $this->item = CandidateCertification::sole();
    $this->submit = route('candidate.certifications.reviews.store', $this->item);
    $this->history = route('candidate.certifications.history', $this->item);
    $this->renew = route('candidate.certifications.renew', $this->item);
    $this->consent = ['consent' => 1, 'consent_version' => CertificationReview::CONSENT_VERSION];
    $this->post($this->submit, ['revision' => 1] + $this->consent)->assertSessionHasNoErrors();
    $this->first = CertificationReview::sole();
    $this->appeal = route('candidate.certifications.appeal', [$this->item, $this->first]);
    $this->reason = 'Look at the second line of my certificate.';
    $this->challenge = ['appeal_reason' => $this->reason, 'revision' => 3] + $this->consent;
    $this->decide = function ($case, $decision, $admin = null) {
        $this->actingAs($admin ?? $this->admin)->get(route('admin.certification-reviews.document', $case))->assertOk();
        $this->patch(route('admin.certification-reviews.decide', $case), [
            'decision' => $decision, 'feedback' => 'Check the date', 'internal_note' => 'Private comment',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->candidate);
    };
    $this->renewal = fn ($revision) => [
        'revision' => $revision, 'expires_on' => today()->addYear()->toDateString(),
        'issued_on' => today()->toDateString(), 'file' => ($this->proof)('renewed'),
    ] + $this->consent;
});

test('an appeal needs a new preview and consent for the original evidence and preserves the previous decision', function () {
    ($this->decide)($this->first, 'declined');
    $this->get($this->library)->assertSee('Appeal decision')->assertSee('Correct details');
    $this->post($this->appeal, ['consent' => 0] + $this->challenge)->assertSessionHasErrors('consent')->assertSessionMissing('_old_input.appeal_reason');
    $this->post($this->appeal, ['appeal_reason' => ''] + $this->challenge)->assertSessionHasErrors('appeal_reason');
    $this->post($this->appeal, ['revision' => 2] + $this->challenge)->assertSessionHasErrors('revision');
    $this->post($this->appeal, ['file' => ($this->proof)('new')] + $this->challenge)->assertSessionHasErrors('file');
    $this->post($this->appeal, $this->challenge)->assertRedirect($this->library)->assertSessionHas('notice');
    $appeal = $this->item->latestReview()->sole();
    expect($appeal->request_type)->toBe('appeal')->and($appeal->previousReview->is($this->first))->toBeTrue()
        ->and($appeal->hasCurrentConsent())->toBeTrue()->and($appeal->getRawOriginal('appeal_reason'))->not->toContain($this->reason)
        ->and($appeal->toArray())->not->toHaveKey('appeal_reason')->and($this->first->hasCurrentConsent())->toBeFalse();
    $this->post($this->appeal, ['revision' => 4] + $this->challenge)->assertSessionHasErrors('review');
    $this->post($this->history)->assertOk()->assertSee($this->reason)->assertSee('Check the date')->assertDontSee('Private comment')->assertDontSee('old.pdf');
    $this->actingAs($this->admin);
    $this->get(route('admin.certification-reviews.index', ['type' => 'appeal']))->assertSee('Follows #'.$this->first->id)->assertDontSee($this->reason);
    $this->get(route('admin.certification-reviews.index', ['type' => 'renewal']))->assertDontSee('ASE request #'.$appeal->id);
    $this->post(route('admin.certification-reviews.inspect', $appeal))->assertSee($this->reason)->assertSee('Check the date');
    $this->patch(route('admin.certification-reviews.decide', $appeal), ['decision' => 'approved'])->assertSessionHasErrors('decision');
    ($this->decide)($appeal, 'approved', User::factory()->create()->assignRole('admin'));
    expect($this->first->refresh()->status)->toBe('declined')->and($appeal->refresh()->status)->toBe('approved')
        ->and($appeal->badge_visible)->toBeFalse()->and($this->admin->notifications()->get()->toJson())->not->toContain($this->reason)
        ->and(AdminAuditEvent::all()->toJson())->not->toContain($this->reason);
    $this->get($this->library)->assertSee('Show badge')->assertDontSee('Appeal decision');
    $this->candidate->delete();
    $this->assertDatabaseCount('certification_reviews', 0);
});

test('a declined appeal cannot be appealed again but corrections can be submitted with fresh consent', function () {
    ($this->decide)($this->first, 'declined');
    $this->post($this->appeal, $this->challenge)->assertSessionHasNoErrors();
    $appeal = $this->item->latestReview()->sole();
    ($this->decide)($appeal, 'declined');
    $this->get($this->library)->assertDontSee('Appeal decision');
    foreach ([$this->first, $appeal] as $decline) {
        $this->post(route('candidate.certifications.appeal', [$this->item, $decline]), ['revision' => 5] + $this->challenge)->assertNotFound();
    }
    $this->put(route('candidate.certifications.update', $this->item), ['revision' => 5, 'file' => ($this->proof)('corrected')] + $this->fields)->assertSessionHasNoErrors();
    $this->get($this->library)->assertSee('Resubmit for review');
    $this->post($this->submit, ['revision' => 6])->assertSessionHasErrors('consent');
    $this->post($this->submit, ['revision' => 6] + $this->consent)->assertSessionHasNoErrors();
    $retry = $this->item->latestReview()->sole();
    expect($retry->request_type)->toBe('resubmission')->and($retry->previous_review_id)->toBe($appeal->id)
        ->and($retry->hasCurrentConsent())->toBeTrue()->and($retry->appeal_reason)->toBeNull();
});

test('withdrawing an appeal closes evidence access and preserves the decline', function () {
    ($this->decide)($this->first, 'declined');
    $this->post($this->appeal, $this->challenge)->assertSessionHasNoErrors();
    $appeal = $this->item->latestReview()->sole();
    $this->delete(route('candidate.certifications.reviews.destroy', [$this->item, $appeal]))->assertSessionHasNoErrors();
    $this->post($this->appeal, ['revision' => 5] + $this->challenge)->assertNotFound();
    $this->post($this->submit, ['revision' => 5] + $this->consent)->assertSessionHasErrors('review');
    $this->get($this->library)->assertSee('Request withdrawn')->assertDontSee('Request review')->assertDontSee('Appeal decision');
    $this->actingAs($this->admin)->get(route('admin.certification-reviews.document', $appeal))->assertNotFound();
    expect($this->first->refresh()->status)->toBe('declined')->and($appeal->refresh()->status)->toBe('withdrawn');
});

test('the owner alone may appeal an unchanged current decline', function () {
    ($this->decide)($this->first, 'declined');
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->post($this->appeal, $this->challenge)->assertNotFound();
    $this->post($this->history)->assertNotFound();
    $this->post($this->renew, ($this->renewal)(3))->assertNotFound();
    $this->actingAs($this->candidate);
    Storage::disk('local')->put($this->item->path, Crypt::encryptString(str_replace('old', 'new', $this->item->readDocument())));
    $this->post($this->appeal, $this->challenge)->assertSessionHasErrors('review');
    $this->travel(8)->days();
    $this->post($this->appeal, $this->challenge)->assertSessionHasErrors('review');
    $this->assertDatabaseCount('certification_reviews', 1);
});

test('renewal validates new evidence and dates before replacing proof and never inherits a badge', function () {
    $this->post($this->renew, ($this->renewal)(2))->assertSessionHasErrors('review');
    ($this->decide)($this->first, 'approved');
    $this->patch(route('candidate.certifications.badge', [$this->item, $this->first]), ['revision' => 3, 'visible' => 1])->assertSessionHasNoErrors();
    $old = $this->item->path;
    $this->get($this->library)->assertSee('Submit renewal');
    $this->post($this->appeal, ['revision' => 4] + $this->challenge)->assertNotFound();
    $this->post($this->renew, ['revision' => 4])->assertSessionHasErrors(['file', 'expires_on', 'consent']);
    $this->post($this->renew, ['expires_on' => $this->fields['expires_on']] + ($this->renewal)(4))->assertSessionHasErrors('expires_on');
    $this->post($this->renew, ($this->renewal)(3))->assertSessionHasErrors('revision');
    Storage::disk('local')->assertExists($old);
    expect($this->first->refresh()->badge_visible)->toBeTrue();
    $this->post($this->renew, ['visibility' => 'profile', 'use_for_matching' => 1, 'name' => 'A5'] + ($this->renewal)(4))->assertSessionHasNoErrors();
    $new = $this->item->refresh()->latestReview;
    expect($new->request_type)->toBe('renewal')->and($new->previous_review_id)->toBe($this->first->id)
        ->and($new->hasCurrentConsent())->toBeTrue()->and($this->first->refresh()->badge_visible)->toBeFalse()
        ->and($this->first->superseded_at)->not->toBeNull()->and($this->item->name)->toBe('A6')
        ->and($this->item->visibility)->toBe('employers')->and($this->item->use_for_matching)->toBeFalse()
        ->and($this->item->readDocument())->toContain('renewed');
    Storage::disk('local')->assertMissing($old);
    ($this->decide)($new, 'approved');
    expect($new->refresh()->badge_visible)->toBeFalse();
});

test('expiration closes pending access and leaves a renewable history even with reminders muted', function () {
    $this->candidate->forceFill(['notification_preferences' => ['certification_expiry' => ['mail' => false, 'inbox' => false]]])->save();
    $this->travel(7)->days();
    CandidateCertification::sendReminders(false);
    expect($this->first->hasCurrentConsent())->toBeTrue();
    $this->travel(1)->day();
    CandidateCertification::sendReminders(true);
    expect($this->first->refresh()->status)->toBe('pending')->and($this->first->hasCurrentConsent())->toBeFalse();
    expect(CandidateCertification::sendReminders(false))->toBe(0)->and($this->first->refresh()->status)->toBe('expired');
    $this->get($this->library)->assertSee('Submit renewal')->assertDontSee('Withdraw request');
    $this->post($this->renew, ($this->renewal)(2))->assertSessionHasNoErrors();
    expect($this->item->latestReview()->sole()->hasCurrentConsent())->toBeTrue();
});

test('the badge expiry notice runs once after the last valid day and delivery stops after renewal', function () {
    ($this->decide)($this->first, 'approved');
    $this->patch(route('candidate.certifications.badge', [$this->item, $this->first]), ['revision' => 3, 'visible' => 1]);
    expect(CandidateCertification::sendReminders(false))->toBe(1);
    $notices = $this->candidate->notifications()->whereTopic(NoticeTopic::Certifications->value);
    expect((clone $notices)->sole()->data['message'])->toContain('badge ends');
    $this->travel(8)->days();
    expect(CandidateCertification::sendReminders(false))->toBe(1)->and(CandidateCertification::sendReminders(false))->toBe(0)
        ->and($this->first->refresh()->badge_visible)->toBeFalse()->and($this->first->status)->toBe('approved');
    $notice = $notices->latest()->first();
    expect($notice->data['message'])->toContain('badge is no longer available')->not->toContain('A6', 'old.pdf');
    $this->post($this->renew, ($this->renewal)(4))->assertSessionHasNoErrors();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
});
