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
        // Leave edited help articles alone.
        foreach ([
            ['apply-for-a-job', 'summary', 'Choose Apply here to send an application through Car Business Jobs, or follow the employer’s link.', 'Choose Quick Apply to apply on Car Business Jobs, or follow the employer’s link.'],
            ['apply-for-a-job', 'body', "## Apply here\n\nSign in with a verified candidate account. Check the job and employer, enter your relevant experience and review the name and email you’ll share. Give consent and confirm **Submit application**. You can apply once per listing.\n\n## Apply on another site\n\n**Apply now** opens an external application form. **View job details** opens instructions. Partner jobs may take you to the provider first. Follow the employer’s instructions and look for their confirmation. Opening a link alone does not submit an application.", "## Quick Apply\n\nSign in with a verified candidate account. Add a file in **My resumes** before you start, or apply with a short experience summary.\n\n1. Choose **Quick Apply**. Check the selected resume or use your experience summary only.\n2. Answer any employer questions and add a cover letter if you like.\n3. Choose **Review application**. Check your name, email, answers and attachment. Choose **Edit** to make changes.\n4. Agree to share the details and choose **Submit application**. You can apply once per listing.\n\n**Submitted applications** keeps a copy of what you sent. Changing your saved resume won’t change that copy. Withdrawing removes the employer’s access here, but they may have downloaded a copy.\n\n## Apply on another site\n\n**Apply now** opens an external application form. **View job details** opens instructions. Partner jobs may take you to the provider first. Follow the employer’s instructions and look for their confirmation. Opening a link alone does not submit an application."],
            ['post-a-job', 'body', "1. Open [For employers](/employers) and register as an employer.\n2. Verify your email and add your dealership, repair shop or automotive business.\n3. Draft the job with its title, location, compensation and description.\n4. Choose an external link or accept applications on Car Business Jobs. Preview the listing and submit it.\n\nCompany approval is required. Your dashboard shows whether a job also needs review. You can draft jobs while your company is under review.", "1. Open [For employers](/employers) and register as an employer.\n2. Verify your email and add your dealership, repair shop or automotive business.\n3. Draft the job with its title, location, compensation and description.\n4. Choose an external link or accept Quick Apply applications on Car Business Jobs. You can add up to three job-related questions. Candidates must answer each one.\n5. Preview the listing and submit it. Open the listing in your dashboard to review applications.\n\nCompany approval is required. Your dashboard shows whether a job also needs review. You can draft jobs while your company is under review."],
        ] as [$slug, $column, $old, $new]) {
            $query = DB::table('help_articles')->where('slug', $slug);
            $expected = $rollback ? $new : $old;
            if ($query->value($column) === $expected) {
                $query->where($column, $expected)->update([$column => $rollback ? $old : $new]);
            }
        }
    }
};
