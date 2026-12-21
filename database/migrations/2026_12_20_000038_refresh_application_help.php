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
            ['help_categories', 'applications', 'description', 'Apply on employer sites and track your next steps.', 'Apply here or on an employer site and track your next steps.'],
            ['help_articles', 'apply-for-a-job', 'summary', 'Select Apply now or View job details on the listing. Complete the application on the site that opens.', 'Choose Apply here to send an application through Car Business Jobs, or follow the employer’s link.'],
            ['help_articles', 'apply-for-a-job', 'body', "## Before you leave the listing\n\nCheck the location, schedule and employer. Save the job if you want to find it again.\n\n## Finish your application\n\n**Apply now** takes you to the application page. **View job details** opens more information and instructions. Partner jobs may take you to the provider first.\n\nFollow the employer’s instructions and look for a confirmation from their hiring system. Opening a link alone does not submit an application.", "## Apply here\n\nSign in with a verified candidate account. Check the job and employer, enter your relevant experience and review the name and email you’ll share. Give consent and confirm **Submit application**. You can apply once per listing.\n\n## Apply on another site\n\n**Apply now** opens an external application form. **View job details** opens instructions. Partner jobs may take you to the provider first. Follow the employer’s instructions and look for their confirmation. Opening a link alone does not submit an application."],
            ['help_articles', 'track-applications', 'summary', 'Choose Track application on a listing. After you submit your application to the employer, update its status to Applied in your tracker.', 'Open Submitted applications for jobs you applied to here. Use the private tracker to organize your job search.'],
            ['help_articles', 'track-applications', 'body', "1. Sign in as a verified candidate and select **Track application** on an opening.\n2. Open **Applications** in your dashboard. Saved jobs also appear here.\n3. Update the status, add private notes and choose a follow-up date if you want a reminder.\n\nThe tracker is your private record. Changing a status here does not send a message to the employer or withdraw an application.", "## Submitted applications\n\nOpen a receipt to see when you applied and whether the employer marked it reviewed. **Withdraw application** removes the employer’s access here. The receipt stays in your history and you cannot reapply to that listing.\n\n## Private tracker\n\nChoose **Track application** on a listing or open **Private tracker** in your dashboard. Saved jobs also appear here. Update the status, add notes or set a reminder. These private updates never send or withdraw an application."],
            ['help_articles', 'post-a-job', 'body', "1. Open [For employers](/employers) and register as an employer.\n2. Verify your email and add your dealership, repair shop or automotive business.\n3. Draft the job with its title, location, compensation and description.\n4. Add a public link to the specific application or job details page. Preview the listing and submit it.\n\nCompany approval is required. Your dashboard shows whether a job also needs review. You can draft jobs while your company is under review.", "1. Open [For employers](/employers) and register as an employer.\n2. Verify your email and add your dealership, repair shop or automotive business.\n3. Draft the job with its title, location, compensation and description.\n4. Choose an external link or accept applications on Car Business Jobs. Preview the listing and submit it.\n\nCompany approval is required. Your dashboard shows whether a job also needs review. You can draft jobs while your company is under review."],
            ['help_articles', 'close-or-renew', 'body', "## Close a filled position\n\nOpen the published job in your employer dashboard and choose the close action. Closing ends public visibility and any active upgrades.\n\n## Renew an expired position\n\nCheck the job description, pay and application link before resubmitting. The new listing period starts on publication. Previous paid upgrades do not carry over.", "## Close a filled position\n\nOpen the published job in your employer dashboard and choose the close action. Closing ends public visibility and any active upgrades.\n\n## Renew an expired position\n\nCheck the job description, pay and application method before resubmitting. The new listing period starts on publication. Previous paid upgrades do not carry over."],
        ] as [$table, $slug, $column, $old, $new]) {
            $query = DB::table($table)->where('slug', $slug);
            $expected = $rollback ? $new : $old;
            if ($query->value($column) === $expected) {
                $query->where($column, $expected)->update([$column => $rollback ? $old : $new]);
            }
        }
    }
};
