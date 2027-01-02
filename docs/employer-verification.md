# Employer identity verification

Phase 44.1 is free on every plan. Company approval controls posting. Business verification records a separate review of the business and the owner’s authority. Current verification earns a public business badge. Recruiter authorization and subscriptions are separate.

## Company owners

Open **Companies → Verify business** on an approved company’s card. The dialog keeps that company’s name visible during verification and updates its card when you submit or withdraw. Notification links open the same dialog. Only the owner can submit or withdraw a request.

- **Email and domain** — Enter an address at the company website host, excluding a leading `www.`. Enter the latest eight-digit code within 15 minutes. Add the displayed TXT value at `_carbizjobs.<domain>` and check the record. Complete both steps and submit within seven days. You may remove the record after submission.
- **Manual review** — A shop without a company mailbox or DNS access can explain the owner’s role and give independently checkable information such as a public registry listing. Submitting a manual request replaces unfinished domain checks.

Both paths require consent. An optional redacted business registration or license can be a PDF, PNG or JPEG up to 3 MB. Omit personal IDs, tax numbers and financial records. The statement, email and document are encrypted and removed after a decision, withdrawal or invalidation. A decision retains status, dates, business name, domain, reviewer and any owner-facing feedback. A declined request can be resubmitted with fresh evidence.

## Staff review

Open **Moderation → Business verification**. The permission is `employers.verify`, separate from company approval. The dashboard and queue show actionable requests. Reviewers cannot decide their own requests.

Open **Review** to inspect the request and any attachment. Match the business name and location to independent records. Confirm the owner's authority through a source independent of the submission, such as a call to a publicly listed business number. Email and DNS checks alone do not establish that authority. Record a decision without copying sensitive information into feedback. Explain declines to the owner. The audit log records inspections, document access and decisions.

## Expiry and maintenance

Verification lasts one year. Owners can renew during the final 30 days or after expiry. Early approval adds a year to the existing expiry date. An unsuccessful renewal does not shorten the current term. Expiration is checked when reading the status, even if the scheduler is offline.

Use **Verified → Revoke verification** to end a term immediately with a reason. Revocation cancels pending renewals. Company suspension, deletion or changes to the business name, website or owner invalidate active verification and pending evidence.

Run the standard Laravel scheduler. The daily `employers:verification-maintenance` task deletes unfinished seven-day checks and sends one reminder per expiring term unless review is already pending. Decisions and reminders respect notification preferences. Business email codes use the configured mail transport directly. TXT checks use the web server’s DNS resolver.

## Public employer trust indicators

Visitors see **Verified business** on job search cards and previews, regional listings, the company directory and hiring event cards. Expand **Employer details** below the header on a named direct listing, company profile or active event to see the review and expiration dates. The badge uses the current approval on each page load and disappears on expiry or revocation. Review evidence, methods, staff identities and comments stay private. Confidential and partner listings carry no company indicators. The Trust & Safety page explains the labels.

**Member since** uses the month and year the company profile was created. Founding Employer status, paid promotions and subscriptions have no effect on verification or responsiveness.

**Usually responds** uses the first meaningful response from Phase 33.5 for 90 complete UTC days ending a week ago. Only Quick Apply submissions for named, non-sample positions matching the current company name and owner qualify. We exclude deleted jobs and withdrawals before a response. Unanswered submissions count against the rate. With at least 10 distinct applicants, the shortest window covering at least 80% of eligible submissions appears (24 hours, 48 hours or one week). Otherwise the label stays hidden. Only this aggregate result is cached for up to 15 minutes per company, owner, name and UTC date.

## Recruitment fraud prevention

- **Application links** on stored direct and partner jobs use local address checks. HTTP, shorteners, payment and messaging hosts, certain shared forms, encoded domains and addresses resembling the displayed employer’s website trigger a warning. The employer domain comparison is skipped for confidential listings. Separate live search results retain their provider HTTPS allowlist.
- **Check the application link** shows the host and reasons. A visitor can return, report the job in a dialog or continue. Only continuing records the usual outbound activity. A signed confirmation expires after ten minutes, checks that the job is still visible and binds the destination to the URL reviewed. These checks do not inspect page contents or follow redirects.
- **Before you respond** offers guidance for common English payment, sensitive information and off-platform contact requests in incoming introductions, invitations, messages, Quick Apply questions and updates. Rules run locally. Warnings can miss requests or flag legitimate wording. They never send conversation text to a scanning service, file reports, suspend users or hide listings automatically.
- **Report this job** and **Report** under an incoming message use the existing job and message review queues. Staff receive the selected message and reporter’s explanation. Safety prompts are excluded from evidence.
- **Employer details → Report company impersonation** opens a high-priority support request tied to a public company. Guests confirm by email. Support staff can link job reports and reviewers with employer management permissions can record a decision. Only the relevant moderation controls change company or listing access.
- **Appeal messaging restriction** opens a case for the paused account. **Dispute verification decision** is available from declined and revoked reviews. Safety cases keep their original subject record and require a staff decision. Sending a decision preserves the history and leaves the actual restriction or verification change to the authorized moderator.

## Employer trust analytics

Open **Admin → Analytics → Employer trust** or use **Employer trust** in the business verification queue. Staff need `reports.view`. Access to private reviews, messages and support cases remains subject to each queue’s own permissions. The report contains aggregate figures only.

Choose 7, 30 or 90 days to compare with the preceding period. Dates use UTC and include today through the time of the request.

- **Adoption** shows the share of active companies with eligible employer accounts that have a current badge. Renewals never count a company twice. The pending queue also reflects current eligibility across all dates.
- **Review completion** counts requests submitted during each period that have received an approval or decline so far. Renewals and withdrawals stay in the submitted count. A previous period can change as pending requests receive decisions.
- **Review time** measures elapsed time from submission to decision for reviews finished in the selected period. The method breakdown includes approval rates. Later revocation, expiry or replacement preserves the original approval.
- **Suspected recruitment fraud** tracks job and message reports by submission date and support cases by confirmation date. The same incident may reach multiple channels. An allegation against a company does not establish wrongdoing.
- **Confirmed employer violations** count distinct direct listings and employer-sent messages with confirmed findings in the period, grouped by company. Two or more count as a repeat. These totals depend on retained links to the original listings and conversations. In **Reported jobs**, use **Confirm employer violation** only after establishing that the posting company violated policy. This creates an audited decision without changing the listing. **Mark resolved** and **Dismiss** do not record violations.
- **Candidate engagement** compares actions on named direct listings by the company’s badge status at the time. Each percentage is the verified share of that action, independent of the other rows. These counts follow the existing event deduplication rules. They measure activity and cannot establish that a badge caused an application.

Run the Phase 44.5 migration before deploying the tracking code. It adds a nullable status flag to listing events and indexes submission and review dates. Only eligible signed-in candidate actions receive a flag. Historical events remain unknown and are excluded along with anonymous visits, confidential listings, sample jobs and partner listings.

## Recruiter profiles

Open **Companies & teams → Hiring teams**. Each company authorizes its own profiles. This is free and uses the existing owner and recruiter roles.

1. An accepted recruiter opens **Shared with me → Create recruiter profile**, enters a job title and optional introduction, and consents to sharing their account name and these details with candidates. Viewers and pending team members cannot submit.
2. The owner reviews the exact profile under **Your team** and chooses **Approve profile** or **Decline profile**. The owner can also opt into **Add my sender profile** for existing and new outreach. Hiring team notification preferences cover submissions and approvals.
3. The owner can select an authorized **Recruiting contact** when sending a contact request or job invitation. The candidate can expand the identity to see details. The owner remains the sender and the only employer with access to the private thread. A named recruiter gets no new candidate access. The interview screen uses the actual additional interviewer and keeps the separate candidate consent step. Event invitations identify the owner when they have published their profile.
4. **Company authorized** means the owner approved the profile. **Verified affiliation** also requires current business verification. It makes no claim about personal credentials. Expiration removes the verified label immediately on the next read.
5. Recruiters can withdraw their profiles. Owners can revoke authorization without removing a teammate. Changing a profile requires a fresh submission and approval. Leaving the team, removal or demotion clears the profile and its links to older outreach. Changing the representative’s account name or email, account suspension, company suspension or changes to company name, website or ownership also remove affected profiles. Rejoining never restores a previous authorization.
