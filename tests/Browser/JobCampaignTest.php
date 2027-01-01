<?php

use App\Models\Employer;
use App\Models\JobCampaign;
use App\Models\JobListing;
use App\Models\User;

test('an employer creates a mobile sharing kit and switches formats and channels', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Summit Motor Group', 'logo_path' => 'demo/cbj-example-summit-motor-group.svg']);
    $job = JobListing::factory()->remote()->published()->for($company)->create(['pay_min_cents' => 3500, 'pay_max_cents' => 4800, 'pay_basis' => 'hourly']);
    $this->actingAs($owner);
    $page = visit('/job-marketing')->on()->mobile()
        ->select('listing', (string) $job->id)->fill('name', 'Spring career fair')->press('Create sharing kit')
        ->assertSee('Campaign results')->assertScript('document.querySelector("canvas").width === 1080')
        ->select('channel', 'linkedin')->assertScript('document.querySelector("[data-kit-post]").value.includes("/linkedin")')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    // Observe the exported image and the print frame without invoking an OS dialog.
    $page->script(<<<'JS'
        (() => {
            const click = HTMLAnchorElement.prototype.click;
            HTMLAnchorElement.prototype.click = function () {
                if (!this.download) return click.call(this);
                window.exported = this.download + ':' + this.href.split(',')[0];
                HTMLAnchorElement.prototype.click = click;
            };
            const observer = new MutationObserver(() => {
                const frame = document.querySelector('iframe[title="Hiring flyer"]');
                if (!frame) return;
                observer.disconnect();
                frame.contentWindow.print = () => {
                    window.flyerHeight = frame.contentDocument.querySelector('img').naturalHeight;
                    frame.contentWindow.dispatchEvent(new Event('afterprint'));
                };
            });
            observer.observe(document.body, {childList: true});
        })()
        JS);
    $page->select('format', 'wide')->assertScript('document.querySelector("canvas").width === 1200')
        ->press('Download PNG')->assertScript('window.exported === "hiring-wide.png:data:image/png;base64"')
        ->select('theme', 'light')->press('Print flyer / Save PDF')
        ->assertScript('window.flyerHeight === 2200 && !document.querySelector(\'iframe[title="Hiring flyer"]\')')
        ->assertScript('document.querySelector("canvas").height === 2200')
        ->assertScript('document.querySelector("canvas").toDataURL().startsWith("data:image/png")')
        ->press('Pause campaign')->click('dialog[open] .primary')->assertSee('Campaign paused')
        ->assertNoJavaScriptErrors();

    expect(JobCampaign::sole()->active)->toBeFalse();
});
