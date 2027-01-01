<?php

use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\ProfessionalReference;
use App\Models\ProfessionalReferenceShare;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    Notification::fake();
    $this->person = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate(['user_id' => $this->person->id, 'handle' => 'kai-park', 'display_name' => 'Kai Park',
        'headline' => 'Technician', 'intro' => 'Service and repairs', 'visibility' => 'public']);
    $this->token = Str::random(64);
    $this->createReference = fn () => ProfessionalReference::forceCreate(['candidate_profile_id' => $this->profile->id,
        'requested_for' => 'Kai Park', 'email' => 'manager@example.com', 'email_key' => str_repeat('a', 64),
        'invited_at' => now(), 'expires_at' => now()->addWeek(), 'token_hash' => hash('sha256', $this->token)]);
});

test('a candidate sends and cancels a request on mobile', function () {
    $this->actingAs($this->person);
    visit('/professional-profile')->on()->mobile()->click('a.em-link[href$="/references"]')
        ->fill('email', 'manager@example.com')->check('permission')->press('Send invitation')
        ->assertSeeIn('#admin-confirm-subject', 'manager@example.com')->click('.account-dialog footer .primary')
        ->assertSee('Reference invitation queued.')->assertSee('Pending')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Cancel request')->click('.account-dialog footer .primary')
        ->assertSee('No references yet')->assertNoJavaScriptErrors();
    expect(ProfessionalReference::sole()->status)->toBe('removed');
});

test('a guest can write a reference and explicitly consent without registering', function () {
    $record = ($this->createReference)();
    visit('/reference-response/open/'.$this->token)->on()->mobile()->assertSee('Kai Park')
        ->fill('name', 'Alex Manager')->select('relationship', 'supervisor')->fill('title', 'Manager')
        ->fill('body', 'Kai repaired transmissions and trained our service staff.')
        ->check('consent')->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Submit reference')->assertSeeIn('#admin-confirm-subject', 'individual connected employers')
        ->click('.account-dialog footer .primary')->assertSee('Thank you')->assertNoJavaScriptErrors();
    expect($record->refresh()->status)->toBe('received');
});

test('a candidate selects a connection and revokes access from the reference card', function () {
    $this->actingAs($this->person);
    $record = ($this->createReference)();
    $record->forceFill(['status' => 'received', 'consented_at' => now(), 'statement' => ['name' => 'Alex Manager',
        'relationship' => 'supervisor', 'title' => 'Manager', 'body' => 'Kai repaired transmissions and trained our service staff.']])->save();
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Valley Garage']);
    $contact = ContactRequest::forceCreate(['candidate_profile_id' => $this->profile->id, 'employer_id' => $company->id,
        'sender_id' => $owner->id, 'status' => 'accepted', 'introduction' => 'We have an open technician role.']);
    visit('/references')->on()->mobile()->assertSee('Private · Only you')
        ->select('contact', (string) $contact->id)->press('Share reference')->assertSeeIn('#admin-confirm-subject', 'Valley Garage')
        ->click('.account-dialog footer .primary')->assertSee('Reference shared with Valley Garage.')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Revoke access')->click('.account-dialog footer .primary')->assertSee('Employer access revoked.')
        ->assertSee('Private · Only you')->assertNoJavaScriptErrors();
    expect(ProfessionalReferenceShare::count())->toBe(0);
});
