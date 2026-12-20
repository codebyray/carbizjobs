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

## Follow-up

Before expanding discovery, consider candidate-controlled contact requests, individual blocking and a dedicated report action. The support form currently accepts concerns.
