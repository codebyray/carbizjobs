<?php

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\EmployerVerification;
use App\Models\User;
use App\Notifications\BusinessEmailCode;
use App\Notifications\PortalNotice;
use App\Services\BusinessDomain;
use App\Services\BusinessVerificationMaintenance;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->freezeSecond();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->company = Employer::factory()->active()->create(['user_id' => $this->owner->id, 'website' => 'https://www.shop.example/our-team']);
    $this->page = route('employer.companies.verification', $this->company);
    $this->send = route('employer.companies.verification.email', $this->company);
    $this->submit = route('employer.companies.verification.submit', $this->company);
    $this->queue = route('admin.verifications.index');
    $this->manual = ['method' => 'manual', 'statement' => 'Private shop details for review', 'consent' => '1'];
    $this->approval = ['decision' => 'approved', 'checked' => '1'];
    $this->approve = function () {
        $this->actingAs($this->owner)->post($this->submit, $this->manual)->assertRedirect($this->page);
        $case = EmployerVerification::where('status', 'pending')->sole();
        $this->actingAs($this->admin)->post(route('admin.verifications.inspect', $case))->assertOk();
        $this->patch(route('admin.verifications.decide', $case), $this->approval)->assertRedirect($this->queue);

        return $case->refresh();
    };
    $this->actingAs($this->owner);
});

test('company email and exact DNS proof are both required and still need staff approval', function () {
    $this->get(route('employer.companies.index'))->assertOk()->assertSee('Verify business');
    $this->get($this->page)->assertOk()->assertSee('shop.example');
    $this->post($this->send, ['email' => 'a@shop.example.other'])->assertSessionHasErrors('email');
    Notification::assertNothingSent();
    $this->post($this->send, ['email' => 'a@shop.example'])->assertSessionHasNoErrors();
    Notification::assertSentOnDemand(BusinessEmailCode::class, function ($notice, $channels, $recipient) use (&$code) {
        $code = $notice->code;

        return $recipient->routes['mail'] === 'a@shop.example';
    });
    $case = EmployerVerification::sole();
    $params = [$this->company, $case];
    $confirm = route('employer.companies.verification.confirm', $params);
    $dns = route('employer.companies.verification.dns', $params);
    $data = ['method' => 'domain', 'verification' => $case->id, 'consent' => 1];
    $this->post($confirm, ['code' => '00000000'])->assertSessionHasErrors('code');
    $this->post($dns)->assertNotFound();
    $this->post($confirm, compact('code'))->assertSessionHasNoErrors();
    $this->post($confirm, compact('code'))->assertSessionHasErrors('code');
    $this->get($this->page)->assertOk()->assertSee('_carbizjobs.shop.example')->assertSee($case->dns_token);
    $this->post($this->submit, $data)->assertSessionHasErrors('domain');
    $this->mock(BusinessDomain::class)->shouldReceive('confirmed')->twice()->with('shop.example', $case->dns_token)->andReturn(false, true);
    $this->post($dns)->assertSessionHasErrors('domain');
    $this->post($dns)->assertSessionHasNoErrors();
    $this->get($this->page)->assertOk()->assertSee('Submit for verification');
    $this->post($this->submit, $data)->assertRedirect($this->page);
    expect($case->refresh()->status)->toBe('pending')->and($case->dns_token)->toBeNull()
        ->and($case->code_hash)->toBeNull()->and($this->company->currentVerification)->toBeNull();
    $this->actingAs($this->admin)->post(route('admin.verifications.inspect', $case))->assertOk()->assertSee('a@shop.example');
    $this->patch(route('admin.verifications.decide', $case), $this->approval)->assertSessionHasNoErrors();
    expect($this->company->fresh()->currentVerification->id)->toBe($case->id)->and($case->refresh()->email)->toBeNull();
});

test('expired checks cannot be reused and abandoned requests are cleaned up', function () {
    $this->post($this->send, ['email' => 'shop@shop.example'])->assertSessionHasNoErrors();
    Notification::assertSentOnDemand(BusinessEmailCode::class, function ($notice) use (&$code) {
        $code = $notice->code;

        return true;
    });
    $case = EmployerVerification::sole();
    $this->travel(16)->minutes();
    $this->post(route('employer.companies.verification.confirm', [$this->company, $case]), compact('code'))->assertSessionHasErrors('code');
    $case->forceFill(['email_verified_at' => now(), 'domain_verified_at' => now()])->save();
    $this->travel(7)->days();
    $this->post($this->submit, ['method' => 'domain', 'verification' => $case->id, 'consent' => 1])->assertSessionHasErrors('domain');
    app(BusinessVerificationMaintenance::class)->run();
    expect($case->fresh())->toBeNull();
});

test('independent shops can request a private review and evidence requires individual audited access', function () {
    $this->company->update(['website' => null]);
    $this->get($this->page)->assertOk()->assertDontSee('Send verification code')->assertSee('Request manual review');
    $this->post($this->submit, ['method' => 'manual'])->assertSessionHasErrors(['statement', 'consent']);
    $this->post($this->submit, $this->manual + ['file' => UploadedFile::fake()->createWithContent('bad.pdf', 'not a PDF')])->assertSessionHasErrors('file');
    $pdf = "%PDF-1.4\nSecret license\n%%EOF";
    $this->post($this->submit, $this->manual + ['file' => UploadedFile::fake()->createWithContent('license.pdf', $pdf)])->assertRedirect($this->page);
    $this->post($this->submit, $this->manual)->assertSessionHasErrors('verification');
    $case = EmployerVerification::sole();
    $document = route('admin.verifications.document', $case);
    $inspect = route('admin.verifications.inspect', $case);
    $decide = route('admin.verifications.decide', $case);
    expect(DB::table('employer_verification_documents')->value('contents'))->not->toContain('Secret license')
        ->and($case->getRawOriginal('statement'))->not->toContain('Private shop')
        ->and($this->admin->notifications()->where('topic', NoticeTopic::BusinessQueue->value)->count())->toBe(1);
    $queueNotice = new PortalNotice(NoticeTopic::BusinessQueue, $this->admin->notifications()->where('topic', NoticeTopic::BusinessQueue->value)->sole()->data);
    expect($queueNotice->isActionable($this->admin))->toBeTrue();
    $this->get($this->page)->assertOk()->assertSee('Withdraw request');
    $staff = User::factory()->create()->givePermissionTo(['admin.access', 'employers.view']);
    $this->actingAs($staff)->get($this->queue)->assertForbidden();
    $this->get($document)->assertForbidden();
    $this->actingAs($this->admin)->get($this->queue)->assertOk()->assertSee($this->company->name)->assertDontSee('Private shop')->assertDontSee($document);
    $this->patch($decide, $this->approval)->assertSessionHasErrors('decision');
    $this->post($inspect)->assertOk()->assertSee('Private shop')->assertSee($document);
    $this->patch($decide, $this->approval)->assertSessionHasErrors('decision');
    $this->get($document)->assertOk()->assertContent($pdf)->assertHeader('Content-Type', 'application/pdf');
    $this->patch($decide, ['decision' => 'approved'])->assertSessionHasErrors('checked');
    $this->patch($decide, ['decision' => 'declined'])->assertSessionHasErrors('feedback');
    $this->patch($decide, ['decision' => 'declined', 'feedback' => 'Confirm your shop address.'])->assertRedirect($this->queue);
    $this->get($document)->assertNotFound();
    expect($queueNotice->isActionable($this->admin))->toBeFalse();
    $this->get(route('admin.audit.index', ['area' => 'Business verification']))->assertOk()->assertSee('Business verification declined')->assertDontSee('Private shop');
    expect(AdminAuditEvent::whereMorphedTo('subject', $case)->count())->toBe(3)
        ->and($case->refresh()->statement)->toBeNull()->and(DB::table('employer_verification_documents')->count())->toBe(0);
    $this->actingAs($this->owner)->get($this->page)->assertOk()->assertSee('Confirm your shop address.');
});

test('only the approved company owner may apply, reviewers cannot self-approve and withdrawal ends access', function () {
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other)->get($this->page)->assertNotFound();
    $this->post($this->submit, $this->manual)->assertNotFound();
    $this->company->forceFill(['status' => EmployerStatus::Pending])->save();
    $this->actingAs($this->owner)->post($this->submit, $this->manual)->assertNotFound();
    $this->company->forceFill(['status' => EmployerStatus::Active])->save();
    $this->post($this->submit, $this->manual)->assertSessionHasNoErrors();
    $case = EmployerVerification::sole();
    $this->owner->assignRole('admin');
    $this->post(route('admin.verifications.inspect', $case))->assertNotFound();
    $this->patch(route('admin.verifications.decide', $case), $this->approval)->assertNotFound();
    $this->owner->removeRole('admin');
    $this->delete(route('employer.companies.verification.withdraw', [$this->company, $case]))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('admin.verifications.inspect', $case))->assertNotFound();
    expect($case->refresh()->status)->toBe('withdrawn')->and($case->statement)->toBeNull();
});

test('free verification renews once per term, preserves unused days and expires without a scheduler', function () {
    $case = ($this->approve)();
    expect($case->expires_at->equalTo(now()->addYearNoOverflow()))->toBeTrue();
    $this->actingAs($this->owner)->get($this->page)->assertOk()->assertSee('Verified until');
    $this->post($this->submit, $this->manual)->assertSessionHasErrors('verification');
    $this->travelTo($case->expires_at->subDays(30));
    app(BusinessVerificationMaintenance::class)->run();
    app(BusinessVerificationMaintenance::class)->run();
    expect($this->owner->notifications()->where('topic', NoticeTopic::BusinessIdentity->value)->count())->toBe(2);
    $renewal = ($this->approve)();
    expect($renewal->renewal)->toBeTrue()->and($case->refresh()->status)->toBe('replaced')
        ->and($renewal->expires_at->equalTo($case->expires_at->addYearNoOverflow()))->toBeTrue();
    $this->get($this->queue.'?status=verified')->assertOk()->assertSee('Revoke verification');
    $notice = new PortalNotice(NoticeTopic::BusinessIdentity, $this->owner->notifications()->where('topic', NoticeTopic::BusinessIdentity->value)->orderByDesc('id')->first()->data);
    expect($notice->isActionable($this->owner))->toBeTrue();
    $this->travelTo($renewal->expires_at);
    expect($notice->isActionable($this->owner))->toBeFalse();
    expect($this->company->fresh()->currentVerification)->toBeNull()->and($renewal->label())->toBe('Expired');
    $this->get($this->queue.'?status=expired')->assertOk()->assertSee($this->company->name);
});

test('revocation during renewal blocks stale approvals and company changes invalidate evidence', function () {
    $case = ($this->approve)();
    $this->travelTo($case->expires_at->subDays(10));
    $this->actingAs($this->owner)->post($this->submit, $this->manual)->assertSessionHasNoErrors();
    $renewal = EmployerVerification::where('status', 'pending')->sole();
    expect($this->company->fresh()->currentVerification->id)->toBe($case->id);
    $this->actingAs($this->admin)->patch(route('admin.verifications.decide', $case), ['decision' => 'revoked', 'feedback' => 'Ownership could not be confirmed.'])->assertSessionHasNoErrors();
    $this->patch(route('admin.verifications.decide', $renewal), $this->approval)->assertNotFound();
    expect($this->company->fresh()->currentVerification)->toBeNull()->and($renewal->refresh()->statement)->toBeNull();
    $new = ($this->approve)();
    $this->company->update(['website' => 'https://changed.example']);
    expect($new->refresh()->status)->toBe('invalidated')->and($this->company->fresh()->currentVerification)->toBeNull();
});
