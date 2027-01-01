# Finding candidates

Suggestions and saved search alerts require the candidate directory and the approved company owner’s advanced search access. With plan enforcement enabled, the default plans that include advanced search are Pro and Premium. Hiring team membership alone does not grant access to another person’s searches.

## Suggested candidates

Open **Find candidates → Suggested candidates**, or use the shortcut on an active listing preview. Choose a company and listing to see up to 24 suggestions. Save candidates to a shortlist or use the standard contact request. The composer preselects the job only if it is publicly attributed. The normal consent, contact limits and blocking rules apply.

The ranking uses words in shared employment titles, desired roles, headlines and skills, plus exact matches for automotive specialties, brands and listed credentials. Workplace, location and availability can lift an existing match. Restricted remote roles require a listed eligible state. Reasons describe overlap and can include self-reported claims. Only an explicitly shared document review earns a badge. The ranking cannot establish years of experience or whether a candidate meets every requirement.

Suggestions require discovery and eligibility for a new contact request. They exclude existing applicants and pipeline entries for the job. Private job preferences, hidden roles, former employer names, proof documents and contact information are excluded from scoring.

## Talent pools

Open **Find candidates → Talent pools** on the app host. Choose an approved company, then **New pool**. You can also create a pool while adding the first candidate. Pools use existing hiring team permissions and seat limits. Advanced search access is still required for suggestions and saved search alerts.

1. Choose **Add to pool** from a shortlist, candidate search, suggestion, search alert, applicant or candidate record. Check the company before saving. The picker only offers the application’s company for an applicant.
2. Choose a pool or create one. Add up to ten comma-separated tags and an optional team note. Saving a candidate does not contact them, create a pipeline entry or transfer private shortlist notes.
3. Filter by source, name, role or tag. Click a tag to see other entries in the same pool. An entry links to its shared profile or the original applicant record.
4. Use **Tags & note** to update the shared note. The last editor and update time appear with the entry. Refresh before retrying if someone else saved changes first.

Owners and accepted recruiters with editing permission can create pools, add or remove entries and change tags and notes. Viewers have read-only access. Only owners can rename or delete a pool. A person can appear in multiple pools and once per pool. Removing a person deletes that pool’s note and tags. Deleting a pool leaves applications, profiles, shortlists and pipeline cards intact.

- **Prospects** require discovery and a visible profile. A team member can open that specific employer-visible profile without gaining access to the full employer directory. A private or unlisted profile disappears from pool results and counts.
- **Previous applicants** can be included even after a hiring decision. Only users with current access to the original Quick Apply submission can see the entry, tags and note. Recruiters need explicit sharing consent and the current assignment. A withdrawal hides the entry. The pool stores a reference to the application and never copies its résumé or contact details.
- The company, owner, membership and source permissions are checked again on access. Pool notes are encrypted at rest. Keep names and tags general and use the note for job-related observations.

## Saved search alerts

Under **Find candidates → Candidate search**, apply filters and choose **Save current search**. Choose **Off** (default), **Instant**, **Daily** or **Weekly**. Use the bell beside a saved search to change its frequency. Set email and inbox delivery under **Notifications → Preferences**. Push is optional per device.

- New and reactivated alerts start from the current results. Instant checks run on the next scheduler minute. Daily and weekly checks run one or seven days after activation or the last check. Actual delivery depends on queue processing.
- Each check follows the saved filters, including any contact or reviewed-credential requirements. It excludes blocks. It compares shared search fields, shared current credentials and badge status. Hidden edits and timestamp changes alone do not count as updates to existing matches.
- Notices carry counts and a link. They omit names, search terms and profile details. The link shows only profiles still eligible for that alert. If a profile changes again it can move to a newer alert. Mail and push recheck access before delivery.
- Turning alerts off clears the search’s match records. Loss of company approval, directory access or plan access turns alerts off at the next check. Choose a frequency again after access returns.

The scheduler runs `php artisan candidates:search-alerts` each minute and queues one unique check per due search on the existing alerts queue. Use `--dry-run` to count due searches without sending. Platform health monitors the scheduler task. Local development uses `composer workers`. Checks scan live results in batches and store profile references, change fingerprints and a batch identifier. Monitor worker latency as the directory and number of instant searches grow.

## Invitations to apply

Choose **Invite to apply** on a candidate profile, directory result, suggestion, saved search match, shortlist, pool prospect, recruiting record or accepted contact. Select an opening, personalize the message and check its preview before confirming. Suggestions preselect their job. Manage private reusable messages under **Find candidates → Job invitations → Invitation templates**. The placeholders `{first_name}`, `{job}` and `{company}` use the candidate’s display name, job title and company name. Both the draft and personalized message must be 20–1,500 characters and omit links, email addresses and phone numbers.

- Only a verified owner of an approved company with recruiting edit permissions can invite. A hiring team seat alone grants no access to another sender’s invitations or templates. Both are encrypted at rest.
- The directory must be enabled. A candidate must be discoverable, visible to the owner and open to contact. Contact blocks, sending pauses, pending outreach and cooldowns apply across the sender’s companies. An accepted contact can receive a job invitation.
- Each invitation uses one monthly company contact and counts toward the same hourly and daily limits as introductions. A candidate can receive one invitation per listing. Previous Quick Apply applicants are excluded. The listing must be live and non-confidential.
- Invitations expire after 14 days or when the listing expires, whichever comes first. Closing the job, changing its publication date or making it confidential disables responses. Turning off contact or discovery closes pending invitations.
- **Add to recruiting pipeline** is optional. A new team card starts at Contacted with automatic progression enabled. Existing cards retain their settings, notes and assignment. The owner can see the invitation and response in the position’s activity history.

Candidates use **Account → Job invitations** to view the job and accept or decline. Acceptance signals interest in that job. It grants no messaging permission and sends no application or résumé. The candidate completes Quick Apply separately or follows the external listing instructions. External submissions cannot be tracked.

Quick Apply links a submission to a current pending or accepted invitation for the same candidate, job and owner. Applying directly leaves the explicit response timestamp empty. Acceptance or application advances eligible automated cards to Interested without moving a later stage backwards. Application sharing still requires candidate consent and recruiter assignment. Withdrawal detaches the application and preserves the sourced card.

Under **Notifications → Preferences**, candidates control **Invitations to apply** and employers control **Candidate responses to job invitations**. Existing contact notification preferences apply until changed. Device push requires opt-in. Notification text omits the personalized message.

## Sourcing analytics

Open **Analytics → Sourcing** or **Job invitations → Sourcing analytics** on the app host. Approved company owners with access to listings, applications and advanced analytics can view the report. Hiring team seats alone do not grant access. Select a company, optionally narrow to one position, then choose 7, 30, 90 or 365 days. The default is 30 calendar days including today, measured in UTC.

- **Suggestion engagement** counts distinct candidate and position pairs shown in the period. Opening a profile, shortlisting, adding to a pool, requesting contact or inviting someone from a suggestion counts as engagement. Repeated views count once. A pair can have several different actions. Actions credit the day the suggestion appeared.
- **Invitations** groups by send date. Acceptance and application rates divide explicit acceptances and linked Quick Apply submissions respectively by all eligible invitations sent in the period. Declines and unanswered invitations stay in the denominator. A candidate can apply without replying. Off-site applications are unavailable.
- **Outcomes** uses the date of each application, completed interview or confirmed hire. Multiple completed rounds count once for a candidate and position within the period. For example, a December invitation with a January application appears in December’s invitation conversion rate and January’s application total.
- **Results by channel** uses the source recorded when an invitation or contact request started. A linked application carries the invitation source into later interviews and hires. A separate conversation does not claim an unrelated Quick Apply submission. Invitations without a recorded source remain unattributed.
- **Talent pool results** credits only the pool where an invitation started, even when a person belongs to several pools. Deleting a pool removes its individual row and retains the broader talent pool channel.

The report shows aggregate counts and uses current visibility rules. Totals can change after a withdrawal, a block or a profile visibility change. Source information travels in a short-lived encrypted token bound to the signed-in user and candidate, with company and position checks where applicable. It expires after 24 hours and grants no access. Tracking starts after deployment. The scheduler keeps 365 UTC calendar days of suggestion data. No historical sources are inferred.
