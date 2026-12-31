<?php

namespace Database\Seeders;

use App\Models\HelpArticle;
use App\Models\HelpCategory;
use Illuminate\Database\Seeder;

final class HelpCenterSeeder extends Seeder
{
    public function run(): void
    {
        $search = $this->topic('finding-jobs', 'Finding jobs', 'Search by location, save openings and get job alerts.', 'magnifying-glass', 10);
        $tracking = $this->topic('applications', 'Applications', 'Apply here or on an employer site and track your next steps.', 'briefcase', 20);
        $hiring = $this->topic('hiring', 'Hiring & listings', 'Post a job, manage your company and compare upgrades.', 'building-office', 30);
        $account = $this->topic('account', 'Account & security', 'Manage sign-in, passwords and active devices.', 'shield-check', 40);

        $this->guide($search, 'search-nearby', 'How do I find automotive jobs near me?', 'candidate', true,
            'Enter a city or ZIP code and choose a search radius. Add a job title or department to narrow the results.',
            "1. Open [Find jobs](/jobs) and enter a title, keyword or company. Try **service advisor** or **parts manager**.\n2. Enter your city and state or a five-digit ZIP code. Choose how far you want to travel.\n3. Select **Search jobs**, then narrow the list by department, employment type or workplace.\n\n## Too few results?\n\nTry a wider radius or remove the title and pick a department instead. A shop might advertise a mechanic opening as an automotive technician role.");

        $this->guide($search, 'save-a-job', 'How do I save a job for later?', 'candidate', true,
            'Sign in with a verified candidate account and select the bookmark on a listing. Open Saved jobs from your dashboard to return to it.',
            "## Save an opening\n\nLook for the bookmark beside a search result or choose **Save job** on the listing. You can save direct openings and eligible partner listings.\n\n## Remove a bookmark\n\nChoose **Remove saved job**. If you already updated the entry in your application tracker, your notes and progress stay there. An untouched Saved entry disappears when you remove the bookmark.");

        $this->guide($search, 'job-alerts', 'How do I set up or stop job alerts?', 'candidate', true,
            'Preview current matches, choose instant, daily or weekly delivery, and send yourself a test email from Job alerts.',
            "1. Run a [job search](/jobs) with the location and filters you want.\n2. Sign in as a verified candidate and choose **Get alerts for this search**.\n3. Check the match count, name the alert and choose instant, daily or weekly delivery. Weekly is the default. You can set a preferred local time and time zone for daily and weekly alerts.\n4. Save the alert. Use **Send test email** under **Job alerts** to preview it without changing your schedule.\n\n## When updates arrive\n\nInstant alerts check for new openings every minute. Imported jobs can match after they reach our board. We skip sample listings, live-only searches and jobs already sent through the same channel. Control email and inbox delivery in **Notifications → Preferences**.\n\n## Pause an alert\n\nOpen **Job alerts** to change the search, pause it or delete it. You can also follow the unsubscribe link in an alert email and confirm to pause that search. Other alerts continue.");

        $this->guide($search, 'follow-employers', 'How do I follow a dealership or repair shop?', 'candidate', false,
            'Select Follow on a company card or profile to hear about new openings at that employer.',
            "Sign in as a verified candidate and open **Companies**. Find a business by name or location and choose **Follow**. You can also follow an employer from a direct listing that shows the company name.\n\nOpen **Following** in your dashboard to change the frequency, pause updates or unfollow the company. Following a company is separate from saving an individual job.");

        $this->guide($tracking, 'apply-for-a-job', 'How do I apply for a job?', 'candidate', true,
            'Choose Quick Apply to apply on Car Business Jobs, or follow the employer’s link.',
            "## Quick Apply\n\nSign in with a verified candidate account. Add a file in **My resumes** before you start, or apply with a short experience summary.\n\n1. Choose **Quick Apply**. Check the selected resume or use your experience summary only.\n2. Answer any employer questions and add a cover letter if you like.\n3. Choose **Review application**. Check your name, email, answers and attachment. Choose **Edit** to make changes.\n4. Agree to share the details and choose **Submit application**. You can apply once per listing.\n\n**Submitted applications** keeps a copy of what you sent. Changing your saved resume won’t change that copy. Withdrawing removes the employer’s access here, but they may have downloaded a copy.\n\n## Apply on another site\n\n**Apply now** opens an external application form. **View job details** opens instructions. Partner jobs may take you to the provider first. Follow the employer’s instructions and look for their confirmation. Opening a link alone does not submit an application.");

        $this->guide($tracking, 'track-applications', 'How do I track an application?', 'candidate', true,
            'Open Submitted applications for jobs you applied to here. Use the private tracker to organize your job search.',
            "## Submitted applications\n\nOpen a receipt to see when you applied and whether the employer marked it reviewed. **Withdraw application** removes the employer’s access here. The receipt stays in your history and you cannot reapply to that listing.\n\n## Private tracker\n\nChoose **Track application** on a listing or open **Private tracker** in your dashboard. Saved jobs also appear here. Update the status, add notes or set a reminder. These private updates never send or withdraw an application.\n\n## Interview invitations\n\nOpen **Submitted applications** to respond to a phone, video or in-person invitation. Choose **I’m interested** or **Decline invitation** and confirm. You can reply once. If you’re interested, the employer can propose times or let you choose from available openings. Open your application or **Interviews** to confirm one or request different times. Declining leaves your application on file.\n\nUnder **Interviews → Availability**, you can connect Google Calendar or Microsoft Outlook when available. Busy times on your primary calendar are hidden from your choices. Employers cannot see your schedule. If a check fails, try **Check now** or reconnect. You can also request new times.\n\nOnce confirmed, download a calendar file from **Interviews**. Your original appointment stays booked until you confirm a replacement. Withdrawing your application cancels its interview. Update any downloaded calendar events after changes.\n\nYou can see hiring decisions on the same receipt. Manage Quick Apply emails and inbox alerts in **Notifications → Preferences**.");

        $this->guide($tracking, 'report-a-listing', 'How do I report a job listing?', 'candidate', false,
            'Use Report this job in the job preview or on the full listing to send the listing to our review team.',
            "Open the listing and select **Report this job**. Choose the reason, describe what happened and submit the form. For example, mention a broken application link or a role that appears to be closed.\n\nKeep passwords, payment information and private application documents out of the report.");

        $this->guide($hiring, 'post-a-job', 'How do I post a job for free?', 'employer', true,
            'Create an employer account, verify your email and add your company. Standard listings are free. Check For employers for the current listing period.',
            "1. Open [For employers](/employers) and register as an employer.\n2. Verify your email and add your dealership, repair shop or automotive business.\n3. Draft the job with its title, location, compensation and description.\n4. Choose an external link or accept Quick Apply applications on Car Business Jobs. You can add up to three job-related questions. Candidates must answer each one.\n5. Preview the listing and submit it. Open the listing in your dashboard to review applications.\n\nCompany approval is required. Your dashboard shows whether a job also needs review. You can draft jobs while your company is under review.\n\n## Follow up with applicants\n\nOpen **Applicants** to review Quick Apply submissions. As the listing owner, choose a message template, check the preview and confirm to send an interview invitation or a final decision. After the candidate replies **I’m interested**, choose **Schedule interview**. Enter meeting details, a time zone and up to three start times. The candidate must confirm a time before it’s booked. Use **Interviews** to offer replacements or cancel. Cancel any active appointment before sending a rejection. Pipeline stages and notes stay private.\n\nUnder **Analytics**, compare how many people open the form with how many finish it. Applications completed on other sites aren’t tracked.");

        $this->guide($hiring, 'listing-review', 'Why is my listing not live yet?', 'employer', true,
            'Your company needs approval and your job may also need review. Check both records in your employer dashboard for the latest review status.',
            "## Check the company first\n\nOpen **Companies** and review the company status. Changes to a name, website, logo or cover image can trigger a new review.\n\n## Check the job\n\nA draft still needs to be submitted. If the reviewer requested changes, read the feedback, edit the listing and resubmit it. The free listing period begins on publication.");

        $this->guide($hiring, 'listing-upgrades', 'What do Highlighted, Featured and Bump do?', 'employer', true,
            'Highlighted adds a gold background. Featured places the job above matching results. A bump moves the job up once when sorted by newest.',
            "## Choose a placement\n\n- **Highlighted** makes your listing stand out in matching results.\n- **Featured** puts it in the featured section.\n- **One-time bump** moves it to the top of matching direct jobs sorted by newest. Newer postings can move ahead of it.\n\n## Check availability\n\nSee [listing options and prices](/employers#pricing). Open a published job in your dashboard to see eligible upgrades. Timed placements need enough time left to run in full. A featured listing cannot also be highlighted or bumped.");

        $this->guide($hiring, 'close-or-renew', 'Can I close or renew a job?', 'employer', true,
            'Close a filled position from your dashboard. Once a listing expires, you can resubmit it for another free listing period.',
            "## Close a filled position\n\nOpen the published job in your employer dashboard and choose the close action. Closing ends public visibility and any active upgrades.\n\n## Renew an expired position\n\nCheck the job description, pay and application method before resubmitting. The new listing period starts on publication. Previous paid upgrades do not carry over.");

        $this->guide($account, 'reset-password', 'How do I reset my password?', 'everyone', true,
            'Open Sign in, select Forgot password and enter the email address associated with your account.',
            "Open the reset email and follow its link to choose a new password. If the message is missing, check the email address and your spam folder before requesting another link.\n\nResetting your password signs out all devices. If you are already signed in, you can change your password under **Settings → Security** and keep your current session.");

        $this->guide($account, 'review-sessions', 'How do I sign out another device?', 'everyone', false,
            'Open Settings → Security → Review sessions and sign-ins to see active sessions and revoke another device.',
            "Confirm your password if prompted. Check the browser, operating system, IP address and last activity. Select **Revoke session** beside the device and confirm.\n\nThe device will be signed out on its next request. Remembered sign-ins are cleared across devices. Other active sessions stay open. If you see activity you do not recognize, change your password.");

        $this->guide($account, 'two-factor-authentication', 'How do I enable two-factor authentication?', 'everyone', false,
            'Open Settings → Security and select Enable 2FA. You’ll need an authenticator app to finish setup.',
            "1. Confirm your account password if prompted.\n2. Scan the QR code with your authenticator app and enter its current code.\n3. Store the recovery codes somewhere private so you can sign in if you lose your phone.\n\nAt your next sign-in, enter the current code after your password. A recovery code can be used once if the app is unavailable.");
    }

    private function topic(string $slug, string $name, string $description, string $icon, int $position): HelpCategory
    {
        return HelpCategory::firstOrCreate(compact('slug'), compact('name', 'description', 'icon', 'position'));
    }

    private function guide(HelpCategory $category, string $slug, string $title, string $audience, bool $faq, string $summary, string $body): void
    {
        HelpArticle::firstOrCreate(compact('slug'), compact('title', 'audience', 'summary', 'body') + [
            'help_category_id' => $category->id, 'is_faq' => $faq, 'status' => 'published',
        ]);
    }
}
