# Interview calendar connections

Open **Interviews → Availability → Connected calendars** in the signed-in app. Each person can connect one Google Calendar and one Microsoft Outlook calendar. Weekly hours and calendar connections work independently.

## What a participant sees

- **Connect** opens the provider’s consent screen. A successful check of the primary calendar activates the connection. **Reconnect** replaces that account only after another successful check.
- **Check now** tests calendar access for the next day. A failed check shows a status on that person’s settings page. After a permissions change, reconnect to grant access again.
- **Disconnect** removes the tokens stored here. You can also revoke the app in your Google or Microsoft account. Deleting a Car Business Jobs account removes its calendar connections.
- On both Quick Apply and pipeline interviews, busy times block manual proposals and narrow the two-week self-scheduling invitation. Enabled weekly buffers apply around busy periods. The owner cannot see a candidate’s hours, events or conflicts. Candidate conflicts narrow only the candidate’s options. An additional interviewer joins checks after candidate approval. Approving an interviewer on an existing booking checks their availability first.
- Confirmation checks the selected time again. When access fails or availability changes, try again or request new times. Participants can still cancel, decline or request a change. A replacement leaves the original booking intact until accepted.
- Checks happen on demand. A later external calendar edit does not cancel an interview. Use the existing **Calendar (.ics)** download to add a confirmed appointment. Update imported copies after changes. An imported event marked busy also blocks overlapping times.

## Enable providers

Run `php artisan migrate` and build the assets. Set the following values in the environment for each provider you enable. Use separate web app registrations for testing and production. Register the exact HTTPS callback on your signed-in app host, replacing `app.example.com` below. Keep the same browser session throughout consent.

| Provider | Environment variables | Web redirect URI |
| --- | --- | --- |
| Google Calendar | `GOOGLE_CALENDAR_CLIENT_ID`, `GOOGLE_CALENDAR_CLIENT_SECRET` | `https://app.example.com/interviews/calendars/google/callback` |
| Microsoft Outlook | `MICROSOFT_CALENDAR_CLIENT_ID`, `MICROSOFT_CALENDAR_CLIENT_SECRET` | `https://app.example.com/interviews/calendars/microsoft/callback` |

1. For Google, enable Calendar API and configure the consent screen and a [web application OAuth client](https://developers.google.com/identity/protocols/oauth2/web-server). Allow your test users. The app requests offline access and `https://www.googleapis.com/auth/calendar.freebusy` for [FreeBusy](https://developers.google.com/workspace/calendar/api/v3/reference/freebusy/query).
2. For Microsoft, register a web app for organizational and personal accounts using the [authorization code flow](https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-auth-code-flow). Configure delegated `Calendars.ReadBasic` and `offline_access`. The [calendar view](https://learn.microsoft.com/en-us/graph/api/calendar-list-calendarview?view=graph-rest-1.0) request selects start, end, availability and cancellation status. Free and cancelled events are ignored. Other events, including tentative ones, block time. A partial response, including a paginated result beyond the requested 1,000 entries, stops the check.
3. Refresh cached configuration after setting credentials. Keep the app encryption key stable and use a shared cache for token refresh locks. Exclude callback query strings, OAuth credentials and provider responses from HTTP logs. Busy intervals are used in memory. The database holds encrypted tokens, expiry, provider and check timestamps.
4. Test with a provider-accepted host and dedicated test accounts. Create a busy event during weekly hours and verify the slot disappears. Move it, offer new times and confirm a free slot. Add a conflict after opening a second invitation and confirm booking is blocked. Disconnect and check that existing appointments remain.

The automated tests in `tests/Feature/InterviewCalendarTest.php` and the interview suites use simulated provider responses and require no external credentials.
