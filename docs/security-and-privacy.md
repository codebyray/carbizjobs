# Security and privacy review

## Access checks

Use [OWASP’s authorization guidance](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html) when adding routes. Keep permission checks and record ownership checks on the server for HTML pages, Livewire actions, JSON, previews and downloads.

| Area | Access rule | Regression tests under `tests/Feature` |
| --- | --- | --- |
| Installable portal | Only the dedicated app origin serves the stateless manifest and service worker. Launch uses the authenticated dashboard. Installed shortcuts contain fixed paths shared across accounts. The server resolves each destination using the current verified member’s permissions. The worker handles same-origin document GET navigations and returns a generic screen on network failure. It keeps no account data or offline request queue. Deferring a release stores only a timestamp in tab session storage. Each tab controls its own reload. | PortalAppTest, PortalNavigationTest |
| Browser push | Only verified app members can register and manage their own devices. Encrypt subscriptions at rest, restrict delivery to recognized push providers, and recheck the recipient, device, permissions and inbox state at dispatch. The lock screen shows generic text and opens the authenticated inbox. | PushDeviceTest |
| Administration | Require a verified staff account with `admin.access`, the relevant capability and any required staff two-factor challenge. Keep at least one active, verified administrator when deleting an admin account. | AdminRolesTest, AccountSecurityTest, PrivacyTest |
| Candidate profiles | Start private. Public links, directory discovery and search engine indexing are separate choices. Only public profiles can opt into the sitemap. Check current visibility again on photo requests. A shared hiring card grants its assigned team access only within the existing company permissions. | CandidateProfileTest, Employer/ShortlistTest |
| Certification badges | Candidates opt in per approved decision. Check the active profile, viewer, certification audience, expiration and latest decision at read time. Include only the shared label and badge in recruiting views. Consent to staff document review never enables a badge. | CredentialBadgeTest, CertificationReviewTest, AdminCertificationReviewTest |
| Verification analytics | Admin reporting access provides counts, rates and durations only. Review access is separate. Apply the viewer’s badge visibility checks before counting employer engagement with a profile. | VerificationAnalyticsTest |
| Certification follow-ups | Each renewal, corrected submission or appeal needs fresh consent. Appeals require the same proof as the declined request. Candidate history excludes staff notes. Expired credentials are inaccessible to reviewers even if the scheduler is delayed. | CertificationLifecycleTest |
| Resumes | The library belongs to its candidate. Quick Apply submits an independent copy. The listing owner needs an eligible company, and the assigned recruiter needs candidate consent and current team access. Withdrawal ends employer access. | CandidateResumeTest and application submission tests |
| Support | Require the requester, an unexpired ticket-specific guest grant or authorized support staff. Only staff can access internal notes and their attachments. | SupportTicketTest, SupportAdministrationTest |
| Live portal updates | A verified candidate or employer may subscribe only to the private channel derived from their account and security version. An empty signal triggers an authenticated refresh. The server rechecks thread membership and visibility. Browser-originated socket events are disabled. | PortalUpdatesTest, PrivateMessageTest |
| Messaging | Require eligible participants in the accepted conversation. Authorized moderation uses the reported evidence, without granting access to the rest of the thread. | PrivateMessageTest, MessageReportTest |

Private uploads live outside the web root. The local disk has generic file serving disabled. Keep the public storage link limited to public assets. Check that the web server and CDN honor private, no-store responses for account and admin pages, candidate pages, files and signed links. Verify private uploads on every application server. File validation does not include malware scanning.

## Rate limits and account recovery

- Allow five sign-in attempts per minute per normalized username and IP, with an overall ceiling of 30 per IP per minute. Registration and reset requests each have a separate five-per-minute IP budget. Reset submissions allow ten per minute per IP. The reset broker also limits repeat emails.
- Validly formatted reset requests return the same confirmation for unknown addresses, accepted requests and broker cooldowns. Check delivery using a controlled test mailbox in staging.
- Directory and profile reads each allow 60 requests per minute, photos 120 and ticket attachments 60. Signed-in requests use the account key and guests use the client IP. Review HTTP 429 rates behind the production proxy before changing these limits. Use a shared cache across instances.
- Test with `php artisan test --filter=PrivacyTest`. Run the full suites described in the [README](../README.md#checks) before release. The dependency job audits both lockfiles on pushes and pull requests.

## Retention and account deletion

| Data | Current behavior |
| --- | --- |
| Password reset tokens | Expire after 60 minutes. The scheduler clears expired rows hourly. Password changes, email changes and account deletion retire outstanding links. |
| Sign-in history | Daily cleanup removes inactive records older than 90 days and preserves active sessions. |
| Unverified guest requests | Hourly cleanup removes unverified tickets older than one day and their attachments. |
| Listing events, search totals, conversion visits and alert send events | Daily cleanup uses a 180-day window. Delivery deduplication records may remain. |
| Verification activity | One row per approved employer account, UTC day and action. No candidate ID, credential, document, search text or IP address. Daily cleanup keeps 180 days. Deleting the employer account removes its rows. |
| Employer prospects | Staff with `prospects.manage` can read the shared directory and contact history. Contact details are searchable. Note bodies are encrypted with the application key and excluded from notifications and audit events. Closing a prospect retains the record. Account deletion clears the account link but retains the registration date, original prospect email and outreach history. Review this separate record when processing an erasure request. No automatic purge is configured. |
| Campaign attribution | Guest sessions hold a visit reference and rotating random value. An email waitlist entry can carry the visit reference. A signup within 30 days can attach one account and role to a visit. Deletion clears the account reference, leaving a signup count. Reports aggregate first published jobs and Quick Apply submissions from existing records. No raw referrer, IP, session ID or contact details are stored in the visit table. The daily analytics cleanup keeps 180 UTC dates and clears expired waitlist references. Campaign definitions, generated tags and admin audit history remain. |
| Referrals | Anonymous sessions hold a link reference for up to seven days. New waitlist requests can retain that reference through approval. Referral records store account references, outcomes and credit dates. Deleting a referred user clears their account reference. Deleting the sender removes links and associated referrals. Redeemed orders remain in credit history. |
| Candidate and employer accounts | Self-service deletion requires the current password. Open subscription billing must be closed first. Related profiles, saved jobs and ordinary private conversations are removed. After commit the app deletes stored profile photos, resume folders including submitted copies, and owned company uploads including archived company images. |
| Verified support cases and files, reported message evidence, billing and audit records | These can survive account deletion. Reusing an email address does not grant access to the deleted account’s tickets. No automatic purge period was added for these records. |

Before launch, approve retention periods for the remaining records, storage backups and external services with the business owner. Document how staff will review removal requests and verify cleanup after restoring a backup. Review the draft privacy policy against those decisions. A visibility change cannot recall downloaded files or remove previously indexed pages from external services immediately.
