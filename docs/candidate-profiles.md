# Candidate profiles

Candidates can create one private draft under **Professional profile**. Handles are permanent, lowercase and unique. A URL such as `/candidates/@alex-rivera` stays the same after a move. The editor previews the last saved version. Changing visibility is a separate confirmed action. Edits to a shared profile are visible immediately.

| Audience | Direct access | Optional directory discovery | Search indexing |
| --- | --- | --- | --- |
| Private | Owner preview only | Off | Off |
| Employers only | Verified active employers with an approved company | Approved employers only | Off |
| Public | Anyone with the URL | Anyone | Separate opt-in |

The directory at `/candidates` uses the same audience restrictions as the page and photo. Only visible, opted-in profiles contribute to results or counts. Disabling the directory in Platform settings leaves shared links active. Only active, verified candidates with profile access are eligible. Only public profiles with an indexing opt-in enter the sitemap. Search engines and social networks may retain previous copies.

## Personal information

The candidate chooses a display name and optional city and state. The public view does not use the account email, saved jobs, applications or private work history. Each job has separate visibility and employer-name controls. Work history is encrypted at rest and excluded from directory search. Visible free text and website links can reveal personal details.

Photos require PHP GD with JPEG, PNG and WebP support. The app stores only a cropped, re-encoded JPEG on the private local disk. A request for the image checks current access before serving it. Changing visibility does not move or duplicate files.

## Certifications

Verified candidates can manage up to 40 entries under **Profile & resumes → Certifications** on the app host. Add one ASE code (such as A5) or one manufacturer credential per entry. Both dates are optional. Update the same entry after renewal. A credential stays current through its expiration date. If the date is blank, it stays current until edited or removed.

**Only me** is the default. **Approved employers** shares the name with approved employers who already have profile access. **Profile audience** shows it to everyone allowed to view the profile. Directory search also requires profile discovery to be enabled. A private profile remains private. The owner preview labels employer-only entries. Credentials are self-reported. The site does not validate them with an issuer.

The independent **Use for private job matching** option starts enabled. Current entries with that option contribute to job matches, comparisons and recommendations even if their profile visibility is private. Saving an equivalent certification moves it out of private job preferences. A duplicate there cannot override an expired or disabled entry. Separately written profile text stays visible according to the profile settings until the candidate changes it.

Only the owner can see issue dates, expiration dates or documents. Upload one PDF, PNG or JPEG per entry, up to 5 MB and 25 megapixels for images. The app encrypts the file on the private local disk under `certifications/{user_id}`, plus its original filename and the credential name in the database. Nonprivate entries also store a searchable display label. Replacing or removing the document deletes the old file after the transaction commits. Deleting the account removes its certification directory.

## Employer shortlists

A verified employer can save a visible profile from the directory or a direct link. **Candidate shortlists** at `/shortlists` on the app host belongs to that employer’s individual account. A candidate can appear in multiple lists with one private, encrypted note. Deleting a list keeps its candidates. Removing a candidate deletes the bookmark, memberships and note.

Saving stores a reference to the profile. The app checks the current audience and account eligibility for results, list counts and edits. Directory discovery only controls whether someone appears in the directory. When profile access is withdrawn, saved details and notes are hidden. They reappear if the same profile becomes accessible again. Deleting the profile removes its bookmarks and notes.

## Employer contact requests

Requests default to off. Candidates can allow them under **Professional profile** with either the Public or Employers only audience. A shared link works without directory discovery. Turning requests off or going private closes pending requests. A private profile also disappears from the sender’s history.

Verified employer accounts can choose an active company, introduce themselves and optionally attach one of its live, non-confidential listings. **Contact** appears in the directory, on the profile and in shortlists. **Sent requests** tracks outcomes. The listing link disappears if the job becomes unavailable.

Candidates manage requests under **Contact requests** on the app host. Accepting opens a private conversation without sharing account email addresses. Declining closes the request. Blocking stops new requests from the sender across all their companies without telling them about the block. Unblocking leaves prior requests closed. Use the support form to report concerns.

The limits in `config/recruiting.php` apply across companies. Each account can send five requests per rolling hour and twenty per rolling day. Pending and accepted requests prevent repeats. A decline, closure or unblock starts a 30-day waiting period.

Introductions are encrypted in storage. Notifications omit the text and point to the request in the recipient’s account. Candidates and employers can set separate inbox and email preferences for new requests and responses. Queued emails recheck access and request status before delivery.

## Private messages

On the app host, **Messages** at `/messages` shows accepted introductions, including those accepted before messaging launched. Each request is a thread between the original employer account and the candidate. Access requires a visible candidate profile, active verified participants with their portal permissions, and a still-approved company owned by the sender. Changing a profile to private pauses access for both participants. Disabling new requests leaves accepted conversations available.

Either participant can archive a thread independently. Sending a new message returns it to both inboxes. Ending a conversation or blocking the employer immediately revokes access for both participants. Unblocking does not restore the conversation. Closing a request retains its encrypted history. Deleting the request deletes its messages. Use **Contact support** for a general issue or **Report** on a received message for a safety review.

Messages are plain text up to 3,000 characters, encrypted in storage. The default limit is 12 send attempts per minute per account in `config/recruiting.php`. Visible conversations check for replies every 15 seconds. Opening the latest messages marks the thread read through the last message loaded when the reader reaches the bottom. Read status is private.

One notification per unread group links to the thread. The notification contains no message text. Reading the thread clears its alert and suppresses pending email. Delivery rechecks access and the recipient’s notification preferences.

## Message safety and moderation

Only the recipient can report an individual reply in an accessible conversation. Submit the report before blocking or ending the conversation. One report is allowed per message, with six attempts per minute per account. **My reports** at `/messages/reports` on the app host shows review progress without displaying private notes.

**Message reports** at `/message-reports` on the admin host requires `admin.access` and `messages.moderate`. The admin role gets this new permission. Neither participant can inspect or decide their own case. Opening the review dialog records an audit event and retrieves the reported message and explanation. The queue and notification payloads omit message content. Evidence and internal notes are encrypted. The report retains a separate copy after the original message or account is deleted. No automated evidence expiry is configured.

- Dismiss a report to leave the conversation unchanged.
- Confirm a violation to close the specific conversation. A prior block remains in force.
- Confirm and pause sending to also stop outgoing messages and new contact requests across companies. Reading, reporting and access to support remain available. The pause expires automatically after the interval in `config/recruiting.php` (seven days by default). Restoring sending early leaves the conversation closed.

Pausing and restoring also require account moderation authority for the sender. Use the account page for broader sanctions. Review decisions and restorations require an internal note. Notifications and the audit log omit the note.

## Shared hiring teams

Open **Hiring → Hiring teams** at `/hiring-teams` on the app host. Each approved company has its own team. The company owner chooses an existing verified employer account by email and confirms the role. An invitation expires after seven days. Only the invited account can accept or decline it under **Shared with me**. An owner can revoke an invitation or invite again after expiry.

| Role | Company access |
| --- | --- |
| Viewer | See the pipeline, candidate profiles on its cards, team activity, assignments, follow-ups and aggregate recruiting analytics. |
| Recruiter | All viewer access plus add candidates from their own shortlist or contacts, change stages, write notes, assign recruiters and manage follow-ups. |
| Owner | Manage the team, delete pipeline entries and handle interviews with their own accepted contacts. |

Roles apply per company. They never grant platform permissions, company editing, billing, listing management, private conversations, interview details or access to another person's shortlists. Company owners need `company.own.update` to manage membership. The hiring team shares all current and future cards at that company. Losing company approval, changing ownership or losing the original owner’s recruiting access stops sharing. A private profile disappears from the pipeline for the entire team.

- Open **Activity** to assign a card to an accepted recruiter. Choose **Assigned to me** to filter the board or list. The owner retains the card when the person who added it leaves. Removing a member, leaving or switching a recruiter to Viewer clears their assignments.
- Notes default to **Private**. Only the author can read a private note, including notes created before hiring teams. Choose **Team** to share a note with current and future members. Both kinds are encrypted. Team activity records who changed a stage, wrote a team note, assigned a recruiter or changed a follow-up.
- The company selector in **Analytics → Recruiting** includes shared companies. **Listing performance** continues to show only owned listings.

## Recruiting pipeline

Open **Hiring → Recruiting pipeline** at `/pipeline` on the app host. Verified employers need `jobs.own.view` and `applications.own.view` to read their own and shared records. Changes also require `applications.own.update`.

- Choose **Add to pipeline** from a shortlist or a pending or accepted sent request, then select a live job at an approved company. The same person can be considered once per position, with separate notes and history. Removing a shortlist save or closing a listing leaves the existing pipeline intact.
- Move a card by dragging it or choosing a stage. The seven stages are Shortlisted, Contacted, Interested, Interviewing, Offer extended, Hired and Rejected. They are manual employer records. Changes never send messages, grant contact access or update the candidate’s application tracker.
- Filter by company, position and stage, or search visible profile fields. The board shows the ten most recently updated entries per stage. **View all** opens the filtered list, which shows 20 entries per page.
- Select **Activity** for encrypted notes, assignments and stage history. A link to messages appears only for an accessible conversation at that company. Removing an entry permanently deletes its notes and history for that position.
- A hidden profile, suspended account or loss of company approval prevents access. Deleting a profile or position deletes its entries and activity. An outdated edit requires a refresh before retrying.

## Recruiting follow-ups

Select **Follow up** or the date on a pipeline card to set a team follow-up for that position. Use the same dialog to reschedule, mark complete or clear the date. Activity history records each change. Moving to Hired or Rejected clears the date. Interview details also link to the associated card.

The employer dashboard links to outstanding follow-ups. The board and list have **Follow-ups**, **Due now** and **Overdue** tabs. Due now includes today and earlier dates in Eastern time. Overdue includes earlier dates only. Filtered results put the oldest dates first. The [notification guide](notifications.md#recruiting-reminders) covers delivery and preferences.

## Interview scheduling

Employers start from **Schedule** on a recruiting pipeline card or **Schedule interview** in its Activity dialog. Use a candidate who accepted a contact request from the company that owns the position. Hired and rejected cards cannot start a new invitation. Both participants can manage appointments from **Account → Interviews** on the app host at `/interviews`.

1. Choose video, phone or in person, a duration of 15 to 120 minutes and up to three start times within the next year. The candidate sees the company and position even for a confidential listing. Use an existing HTTPS meeting link for video. The candidate sees the host before confirmation and the full link afterward.
2. Choose a US time zone, including supported territories. The browser suggests a zone and shows the viewer’s local equivalent on the details page. Times are stored in UTC. Skipped and repeated daylight saving times are rejected.
3. Candidates can choose a time, decline, or ask for other times. Use Messages to discuss availability. Proposed times do not reserve a slot. Confirmation checks the owner, candidate and any approved interviewer for conflicting Car Business Jobs appointments.
4. Either person can cancel before the start. The employer can offer replacement times and the candidate can request them. The current booking remains in place until a replacement is confirmed or the meeting is cancelled. A new meeting type, location or duration requires a new invitation. Only one active invitation or appointment is allowed for the same candidate and position across the pipeline and Quick Apply.
5. Use **Calendar (.ics)** to download a confirmed upcoming appointment. The file contains private meeting details. After rescheduling, update the calendar event or download it again. Remove cancelled events manually. External calendar sync and meeting creation are outside this workflow.

Choose an additional interviewer from the company’s accepted recruiters when scheduling or editing a round. The candidate can approve or decline the person independently of the time. Once approved and confirmed, the recruiter sees the job title, round, meeting time and instructions through **Interviews**. The assignment grants no access to application materials, messages, preparation notes, attendance or calendar downloads. The candidate can withdraw approval before the interview starts. Replacing the recruiter requires new approval.

Open **Interviews → Calendar** to review appointments by day. After a meeting, record the outcome under **Attendance**. The employer can schedule another round from a completed appointment. Preparation notes are encrypted and private to the owner. Attendance is also private. Neither appears on a calendar download.

Interview changes leave pipeline stages, notes and candidate applications untouched. Removing a pipeline entry requires closing any active interview first. History remains available to the original participants while they retain access to the conversation and listing. Closing the conversation or blocking the employer revokes interview access. A messaging pause prevents new invitations, offers, requests and confirmations. Declines and cancellations remain available.

The existing inbox and email preferences include **Interview invitations and schedule changes**. Notifications omit meeting details. Pending mail checks access and the current revision before delivery. Both participants need application viewing permission, and changes require application update permission. Employers also need access to their own jobs. Meeting locations, phone instructions and video links are encrypted in storage.

## Interview feedback

The listing owner marks the appointment **Completed** to open scorecards. The owner and the approved interviewer can then open **Interviews → Scorecards**. The interviewer's scorecard identifies the position, round and time. It does not reopen meeting instructions, reveal the candidate's name or grant access to a profile or application.

A draft stays private to its author. On submission, the owner can read the feedback and compare it with other submitted reviews for that round. The candidate and other team members cannot see scorecards. Submitting locks the card and attendance. If the owner corrects attendance before submission, an existing draft is accessible only while the round is marked completed.

The interviewer needs the original approved assignment and a current recruiter role to access their card. Removing the assignment ends that access. A submitted review remains with the listing owner while the owner retains interview access. Withdrawing a Quick Apply submission or blocking the original recruiting connection closes access to the corresponding scorecards.

## Job offers

A shortlist, shared application or interviewer assignment alone gives no access to an offer. Only the listing owner and intended candidate can open the letter and its version history. The app stores the letter terms encrypted. Offers never appear on a profile, public listing or shared pipeline card.

A Quick Apply offer uses the application name. Withdrawing the application cancels any pending offer for the position and removes access to letters tied to that application. A profile-based offer uses the shared display name and requires the accepted conversation to remain available. Blocking the contact removes access. A withdrawn or rejected application prevents a new offer through that connection for the same position.

## Recruiting analytics

Open **Hiring → Analytics → Recruiting** or **Recruiting analytics** on the pipeline. The report at `/analytics/recruiting` on the app host uses the same view permissions as the pipeline. Choose 7, 30 (default), 90 or 365 calendar days including today in UTC. Compare companies or positions, select a company to see its positions and select a position to drill in. The link back to the pipeline keeps the company and position filters.

- **Hire rate** is the share of pipeline entries added in the period that are currently Hired. A candidate considered for two positions counts once for each. Average pipeline time measures elapsed time from entry to the latest move into Hired. An entry created as Hired with no later move into Hired has no measurable interval.
- **Progression** counts distinct entries reaching each stage. Advanced is the share of those entries that moved from that stage to a later stage at least once, excluding rejection. Skipping a stage leaves it uncounted. Average stay uses all completed visits, including repeat visits and visits ending in rejection.
- **Current** shows where those entries are today. Average age measures time since the latest move into the current open stage. Hired and Rejected have no age or advancement rate.
- **Interview acceptance** divides invitations with a confirmed time by all invitations sent in the period, including invitations for earlier pipeline entries. Offering new times or rescheduling does not create another invitation. A later cancellation preserves the acceptance. Withdrawn means cancelled before confirmation. Confirmation does not establish attendance.

**Hiring outcomes** covers only the viewer’s own positions. The company, position and period filters apply. Each person counts once per position, regardless of the number of interview rounds or letter revisions.

- **Confirmed hires** counts accepted offers the owner marked hired during the period. **Average time to hire** measures the time from Quick Apply submission to confirmation. For sourced candidates it starts at pipeline entry, falling back to the original contact request if the card was removed.
- **Interview to offer** is the share of candidates with a completed interview ending in the selected period who received their first offer for that position after a qualifying interview. Applicants later marked Not selected still contribute to the denominator while their application remains accessible.
- **Offer acceptance** counts first offers sent during the period and uses the current version’s decision. Confirmed hires count as accepted. Offers still pending, expired, withdrawn or declined remain in the denominator.

A dash indicates no applicable measurement. Totals use all matching records across pages. The report reads existing visible records each time it runs. Removing a card removes its contribution to hiring metrics. Interview history can still count while the employer retains access. Loss of access to a company, profile or conversation can change prior results. Reporting uses existing records without a scheduled aggregation task.
