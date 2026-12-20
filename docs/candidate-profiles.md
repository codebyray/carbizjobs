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

Either participant can archive a thread independently. Sending a new message returns it to both inboxes. Ending a conversation or blocking the employer immediately revokes access for both participants. Unblocking does not restore the conversation. Closing a request retains its encrypted history. Deleting the request deletes its messages. Use **Report a concern** to open a support request. No conversation text is sent to support automatically.

Messages are plain text up to 3,000 characters, encrypted in storage. The default limit is 12 send attempts per minute per account in `config/recruiting.php`. Visible conversations check for replies every 15 seconds. Opening the latest messages marks the thread read through the last message loaded when the reader reaches the bottom. Read status is private.

One notification per unread group links to the thread. The notification contains no message text. Reading the thread clears its alert and suppresses pending email. Delivery rechecks access and the recipient’s notification preferences.
