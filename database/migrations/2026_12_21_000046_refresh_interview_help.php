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
        // Update only exact copies of the original articles, preserving local edits.
        foreach ([
            'track-applications' => ["## Submitted applications\n\nOpen a receipt to see when you applied and whether the employer marked it reviewed. **Withdraw application** removes the employer’s access here. The receipt stays in your history and you cannot reapply to that listing.\n\n## Private tracker\n\nChoose **Track application** on a listing or open **Private tracker** in your dashboard. Saved jobs also appear here. Update the status, add notes or set a reminder. These private updates never send or withdraw an application.\n\n## Interview invitations\n\nOpen **Submitted applications** to respond to a phone, video or in-person invitation. Choose **I’m interested** or **Decline invitation** and confirm. You can reply once. The employer will email you to arrange a time if you’re interested. Declining leaves your application on file.\n\nYou can see hiring decisions on the same receipt. Manage Quick Apply emails and inbox alerts in **Notifications → Preferences**.", "## Submitted applications\n\nOpen a receipt to see when you applied and whether the employer marked it reviewed. **Withdraw application** removes the employer’s access here. The receipt stays in your history and you cannot reapply to that listing.\n\n## Private tracker\n\nChoose **Track application** on a listing or open **Private tracker** in your dashboard. Saved jobs also appear here. Update the status, add notes or set a reminder. These private updates never send or withdraw an application.\n\n## Interview invitations\n\nOpen **Submitted applications** to respond to a phone, video or in-person invitation. Choose **I’m interested** or **Decline invitation** and confirm. You can reply once. If you’re interested, the employer can offer up to three times. Open your application or **Interviews** to confirm one or request different times. Declining leaves your application on file.\n\nOnce confirmed, download a calendar file from **Interviews**. Your original appointment stays booked until you confirm a replacement. Withdrawing your application cancels its interview. Update any downloaded calendar events after changes.\n\nYou can see hiring decisions on the same receipt. Manage Quick Apply emails and inbox alerts in **Notifications → Preferences**."],
            'post-a-job' => ["1. Open [For employers](/employers) and register as an employer.\n2. Verify your email and add your dealership, repair shop or automotive business.\n3. Draft the job with its title, location, compensation and description.\n4. Choose an external link or accept Quick Apply applications on Car Business Jobs. You can add up to three job-related questions. Candidates must answer each one.\n5. Preview the listing and submit it. Open the listing in your dashboard to review applications.\n\nCompany approval is required. Your dashboard shows whether a job also needs review. You can draft jobs while your company is under review.\n\n## Follow up with applicants\n\nOpen **Applicants** to review Quick Apply submissions. As the listing owner, choose a message template, check the preview and confirm to send an interview invitation or a final decision. If the candidate is interested, email them to schedule the interview. Pipeline stages and notes stay private.\n\nUnder **Analytics**, compare how many people open the form with how many finish it. Applications completed on other sites aren’t tracked.", "1. Open [For employers](/employers) and register as an employer.\n2. Verify your email and add your dealership, repair shop or automotive business.\n3. Draft the job with its title, location, compensation and description.\n4. Choose an external link or accept Quick Apply applications on Car Business Jobs. You can add up to three job-related questions. Candidates must answer each one.\n5. Preview the listing and submit it. Open the listing in your dashboard to review applications.\n\nCompany approval is required. Your dashboard shows whether a job also needs review. You can draft jobs while your company is under review.\n\n## Follow up with applicants\n\nOpen **Applicants** to review Quick Apply submissions. As the listing owner, choose a message template, check the preview and confirm to send an interview invitation or a final decision. After the candidate replies **I’m interested**, choose **Schedule interview**. Enter meeting details, a time zone and up to three start times. The candidate must confirm a time before it’s booked. Use **Interviews** to offer replacements or cancel. Cancel any active appointment before sending a rejection. Pipeline stages and notes stay private.\n\nUnder **Analytics**, compare how many people open the form with how many finish it. Applications completed on other sites aren’t tracked."],
        ] as $slug => [$old, $new]) {
            $query = DB::table('help_articles')->where('slug', $slug);
            $expected = $rollback ? $new : $old;
            if ($query->value('body') === $expected) {
                $query->where('body', $expected)->update(['body' => $rollback ? $old : $new]);
            }
        }
    }
};
