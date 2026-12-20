<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->refreshDefaults(false);
    }

    public function down(): void
    {
        $this->refreshDefaults(true);
    }

    private function refreshDefaults(bool $rollback): void
    {
        // Match the complete shipped field so editorial changes are preserved.
        foreach ([
            ['post-a-job', 'summary', 'Create an employer account, verify your email and add your company. A standard listing runs free for 30 days from publication.', 'Create an employer account, verify your email and add your company. Standard listings are free. Check For employers for the current listing period.'],
            ['post-a-job', 'body', "1. Open [For employers](/employers) and register as an employer.\n2. Verify your email and add your dealership, repair shop or automotive business.\n3. Draft the job with its title, location, compensation and description.\n4. Add a public link to the specific application or job details page. Preview the listing and submit it for review.\n\nWe review your company first and each job separately. You can draft jobs while your company is under review.", "1. Open [For employers](/employers) and register as an employer.\n2. Verify your email and add your dealership, repair shop or automotive business.\n3. Draft the job with its title, location, compensation and description.\n4. Add a public link to the specific application or job details page. Preview the listing and submit it.\n\nCompany approval is required. Your dashboard shows whether a job also needs review. You can draft jobs while your company is under review."],
            ['listing-review', 'summary', 'Your company and each job need approval. Check both records in your employer dashboard for the latest review status.', 'Your company needs approval and your job may also need review. Check both records in your employer dashboard for the latest review status.'],
            ['listing-upgrades', 'body', "## Choose a placement\n\n- **Highlighted** makes your listing stand out in matching results for seven days.\n- **Featured** puts it in the featured section for seven days.\n- **One-time bump** moves it to the top of matching direct jobs sorted by newest. Newer postings can move ahead of it.\n\n## Check availability\n\nSee [listing options and prices](/employers#pricing). Open a published job in your dashboard to see eligible upgrades. Timed placements need enough time left to run in full. A featured listing cannot also be highlighted or bumped.", "## Choose a placement\n\n- **Highlighted** makes your listing stand out in matching results.\n- **Featured** puts it in the featured section.\n- **One-time bump** moves it to the top of matching direct jobs sorted by newest. Newer postings can move ahead of it.\n\n## Check availability\n\nSee [listing options and prices](/employers#pricing). Open a published job in your dashboard to see eligible upgrades. Timed placements need enough time left to run in full. A featured listing cannot also be highlighted or bumped."],
            ['close-or-renew', 'summary', 'Close a filled position from your dashboard. Once a listing expires, you can resubmit it for another free 30 days.', 'Close a filled position from your dashboard. Once a listing expires, you can resubmit it for another free listing period.'],
            ['close-or-renew', 'body', "## Close a filled position\n\nOpen the published job in your employer dashboard and choose the close action. Closing ends public visibility and any active upgrades.\n\n## Renew an expired position\n\nCheck the job description, pay and application link before resubmitting. The new listing period starts on approval. Previous paid upgrades do not carry over.", "## Close a filled position\n\nOpen the published job in your employer dashboard and choose the close action. Closing ends public visibility and any active upgrades.\n\n## Renew an expired position\n\nCheck the job description, pay and application link before resubmitting. The new listing period starts on publication. Previous paid upgrades do not carry over."],
        ] as [$slug, $column, $old, $new]) {
            $query = DB::table('help_articles')->where('slug', $slug);
            $expected = $rollback ? $new : $old;
            if ($query->value($column) === $expected) {
                $query->where($column, $expected)->update([$column => $rollback ? $old : $new]);
            }
        }
    }
};
