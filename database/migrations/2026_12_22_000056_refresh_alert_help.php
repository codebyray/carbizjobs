<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->updateDefault(false);
    }

    public function down(): void
    {
        $this->updateDefault(true);
    }

    private function updateDefault(bool $rollback): void
    {
        $old = [
            'summary' => 'Select Get alerts for this search on the jobs page. Manage daily or weekly updates under Job alerts in your dashboard.',
            'body' => "1. Run a [job search](/jobs) with the location and filters you want.\n2. Sign in as a verified candidate and choose **Get alerts for this search**.\n3. Name the alert and choose daily or weekly delivery. Weekly is the default.\n\n## Pause an alert\n\nOpen **Job alerts** to change the search, pause it or delete it. You can also follow the unsubscribe link in an alert email and confirm to pause that search. Other alerts continue.",
        ];
        $new = [
            'summary' => 'Preview current matches, choose instant, daily or weekly delivery, and send yourself a test email from Job alerts.',
            'body' => "1. Run a [job search](/jobs) with the location and filters you want.\n2. Sign in as a verified candidate and choose **Get alerts for this search**.\n3. Check the match count, name the alert and choose instant, daily or weekly delivery. Weekly is the default. You can set a preferred local time and time zone for daily and weekly alerts.\n4. Save the alert. Use **Send test email** under **Job alerts** to preview it without changing your schedule.\n\n## When updates arrive\n\nInstant alerts check for new openings every minute. Imported jobs can match after they reach our board. We skip sample listings, live-only searches and jobs already sent through the same channel. Control email and inbox delivery in **Notifications → Preferences**.\n\n## Pause an alert\n\nOpen **Job alerts** to change the search, pause it or delete it. You can also follow the unsubscribe link in an alert email and confirm to pause that search. Other alerts continue.",
        ];

        // Preserve administrator edits to the default article.
        DB::table('help_articles')->where('slug', 'job-alerts')->where($rollback ? $new : $old)
            ->update($rollback ? $old : $new);
    }
};
