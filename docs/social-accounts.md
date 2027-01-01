# Social sign-in and connected accounts

Verified candidates and employers can connect one account per provider using **Account security → Connected accounts**. Administrators use [separate staff policies](#administrator-social-authentication). Existing password sign-in remains available.

## Registration and sign-in

- On **Create an account**, choose a provider. Review the suggested name and email, supply any missing information, choose an available role and optionally add a backup password. Email-only registration still requires a password. A personal invitation fixes the role and email. The review is valid for 15 minutes. Choose **Use another account** to discard it.
- The signup runs through the same Fortify form, registration limits, invitation checks, referral choices and onboarding as email signup. The account and connection are created together. Verify your email to open the dashboard. If you sign out first, use the same provider to resume passwordless verification or use your password if you set one. Resetting a password before verification discards pending connections.
- On **Sign in**, select a provider previously connected to the account. A matching email alone cannot sign in or connect a new identity. Existing users should sign in with their password and confirm the connection under Account security.
- A social sign-in with two-factor authentication must complete the Fortify challenge within five minutes. Revoking the connection or disabling its provider invalidates the challenge. Sign-in history records the provider for single-factor social logins and the two-factor outcome for challenged logins.
- Provider availability depends on both the environment and the [administrator policy](#administrator-controls). Members who lose access to their only sign-in method can recover by email.

## Recovery and account security

- **Lost access to a provider** — On the sign-in page choose **Recover by email**. Use the email address on the Car Business Jobs account, which may differ from the provider address. The existing Fortify reset link allows the member to set a first password. The request screen gives the same response for known and unknown addresses. The link expires after the configured password broker lifetime (60 minutes by default).
- **After recovery** — All existing sessions end. Sign in again using the new password and complete two-factor authentication if enabled. Verified members can opt to disconnect all social sign-ins during recovery if they suspect a provider account is compromised. Interview calendars remain independent.
- **While signed in** — Open **Account security**. Members without a password can confirm access with a single-use eight-digit email code tied to the signed-in browser, account, email and security version. A new code replaces the old one for that session. Five incorrect attempts or ten minutes invalidate it. The code unlocks security settings for ten minutes. The email code cannot sign anyone in or replace a second factor.
- **Backup access** — Set a password in Account security or connect a second enabled provider. The last enabled connection cannot be removed without another usable method. Disabled connections do not count. Assigning staff access requires a password because staff cannot use social sign-in.

Run the nullable-password migration before enabling social signup. Rolling it back is blocked while passwordless members exist. Use a shared cache with session locks and working transactional mail for confirmation codes. Verify recovery email delivery and the mobile confirmation flow in staging before launch.

## Enable a provider

Run `composer install` and `php artisan migrate` when deploying. All three providers default to disabled. Configure only the providers you want in the environment. Use separate credentials for each environment and keep client secrets out of version control and frontend builds.

| Provider | Enable flag | Client ID and secret | Callback path |
| --- | --- | --- | --- |
| Google web application | `GOOGLE_LOGIN_ENABLED=true` | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | `/auth/google/callback` |
| Sign In with LinkedIn using OpenID Connect | `LINKEDIN_LOGIN_ENABLED=true` | `LINKEDIN_CLIENT_ID`, `LINKEDIN_CLIENT_SECRET` | `/auth/linkedin/callback` |
| Facebook Login for Web | `FACEBOOK_LOGIN_ENABLED=true` | `FACEBOOK_CLIENT_ID`, `FACEBOOK_CLIENT_SECRET` | `/auth/facebook/callback` |

Register the full redirect URI on the provider. With `PORTAL_DOMAIN=carbizjobs.test` the Google callback is `https://app.carbizjobs.test/auth/google/callback`. Without a portal domain, the base is `APP_URL`. Use a provider-approved test host if local domains are restricted. Keep the callback and account settings on the same origin and ensure the session cookie is available on the return trip. Omit OAuth query strings from access logs and monitoring.

Use dedicated sign-in credentials. Google Calendar and Outlook use the separate [interview calendar configuration](interview-calendars.md). Connecting a social account grants no interview calendar access. Clear the configuration cache locally or regenerate it at deployment and restart long-running processes after configuration changes.

## Administrator controls

Open **Admin → System → Social sign-in** with `settings.manage`. Each provider shows its effective status, configured callback URL, connected members and how many lack a backup. The environment must enable the provider and supply both credentials. The policy can be staged before setup. A ready configuration still needs a real consent test.

| Policy | Sign in with a current connection | Register or connect another account |
| --- | --- | --- |
| Enabled (default) | Yes | Yes, subject to registration and account rules |
| Sign-in only | Yes | No |
| Paused | No | No |

Confirm a change to save it. The audit log records who changed the policy and its previous and new values. Reload a stale form before saving. Pending provider callbacks, final confirmations and two-factor challenges respect the current policy. Changes preserve active sessions, existing links and interview calendars.

A pause is blocked if it would remove anyone’s last usable sign-in method. Use **Sign-in only** while members add a password or connect a second available provider. Environment switches take precedence, including during emergency shutdown. Verify email recovery works before disabling a provider in the environment.

## Administrator social authentication

Run the staff connection migration before deploying the updated code. Existing links remain member links. In **System → Social sign-in → Administrators and staff**, each provider starts **Paused**. Select **Enabled** to allow staff to connect and sign in or **Sign-in only** to pause new connections. Provider credentials and environment switches apply to both groups.

1. Sign in to an existing staff account with a verified email and a local password. Enable two-factor authentication under **Account security** and complete the challenge in the current session.
2. Open **Connected accounts**, confirm the password when prompted and connect the provider. A member link made before promotion cannot authorize staff access. Disconnect and reconnect that provider to approve it as staff.
3. Sign out, choose the provider on the shared sign-in page and complete the CarBizJobs second factor. When only staff can use a provider, the sign-in button says **staff only**. Registration never grants administrator access.

Staff policy changes and staff connections and removals appear in the administrator audit log. The log records the provider and connection type. Password recovery can remove all connections. A staff link cannot be used for member access after the staff role is removed.

## Adoption analytics

Open **Admin → Analytics → Social sign-in** with `reports.view`. Overall member and connection counts include staff and reflect current links, including those retained during a pause. Adoption by role measures the share of active, email-verified accounts in that role with at least one connection. Members with both roles count in both groups and once in the overall member total.

The chart compares 7, 30 or 90 UTC calendar days through today with the preceding period. Daily counters start when the social analytics migration runs. Earlier days have no data, so comparisons spanning that date are incomplete.

- Registrations count committed social signups. Passwordless signups are a subset.
- New links count connections added through Account security. Removing a connection changes the current snapshot and leaves historical counts intact.
- Sign-ins count completed social logins, including successful two-factor challenges. Signup, cancelled requests and failed challenges do not count as sign-ins.

The daily table stores provider, date and totals only. Reporting failures are logged separately so they do not interrupt authentication.

## Test a connection

1. Open Connected accounts as an eligible user and confirm with your password or email code if prompted. An enabled provider appears only when both credentials are configured.
2. Choose **Connect** and authorize the provider within ten minutes. Review the account label and choose **Confirm connection** within five minutes. Cancelling leaves the account unchanged. Starting a second flow replaces the first.
3. Check the connected date and security notification. Disconnect using the confirmation dialog. Disabling a provider hides new connections and leaves existing ones removable. Disconnecting removes the local association. You can also revoke access in the provider's own settings.

The provider name and a SHA-256 hash of its stable account ID identify the connection. An encrypted masked email or display name helps the user recognize it. Email matches never merge accounts, change the local email or verify a user. Provider tokens and raw profiles are discarded. Database constraints prevent two users linking the same identity. Deleting the local user removes their connections.

Run `vendor/bin/pest tests/Feature/Auth` for simulated exchanges through all three Socialite drivers. Run `vendor/bin/pest --configuration=phpunit.browser.xml tests/Browser/SocialAdministrationTest.php tests/Browser/SocialAuthTest.php tests/Browser/ConnectedAccountsTest.php` for mobile signup, sign-in and disconnection. The browser suite redirects to a local callback with simulated provider responses. Neither suite needs live credentials.

Before enabling a provider for members, verify a real test account can grant and cancel consent, complete signup, verify its email, sign out and sign back in through the same provider. Check that disconnecting prevents another social login.
