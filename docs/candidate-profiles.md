# Candidate profiles • Proposed Phase 18

Revisit this proposal after Phase 17. Decide the visibility model and employer access rules before implementing the directory.

## What candidates can share

Give a candidate one professional page they can send to a dealership, repair shop or recruiter, or share on social media. A path like `/candidates/@alex-rivera` stays useful when the candidate moves. Offer a unique, case-insensitive handle with reserved names and a clear rename policy. Use city and state as optional directory filters. State pages can follow later if there are enough public profiles.

## Proposed sequence

1. **Private profile and preview.** Start with a private draft. Include display name, city and state, headline, introduction, skills, automotive specialties, licenses and certifications, training, work history, target roles and dream career. Let candidates choose which roles or employers appear. Offer interests, hobbies and a project highlight as optional ways to show personality.
2. **Photo and presentation.** Evaluate Spatie Media Library for profile photos, cropping and thumbnails. Plan for file validation, metadata removal, deletion and access controls on private originals and generated images. Show candidates exactly what a visitor will see before publishing.
3. **Visibility and sharing.** Offer private, unlisted and public modes. Explain that anyone with an unlisted link can forward it. Make employer directory discovery a separate opt-in for public profiles. Cover copy link, native sharing and a social preview card using visible fields only. Keep private and unlisted pages out of sitemaps. Explain external preview caching before sharing and test what happens when visibility changes.
4. **Employer discovery.** Decide whether only verified, approved employers may search. Filter by skills, location, desired roles, work preferences and availability. Show only permitted details in results, counts and previews. Consider a candidate-controlled contact request that keeps personal contact information private.
5. **Safety and launch review.** Include reporting, blocking, moderation and withdrawal from discovery. Check every visibility change across URLs, search, media, cached pages and previews. Keep account email, home address, private notes, saved jobs and application activity private. Measure profile completion, shares and employer interest without exposing a candidate’s private search activity.

## Decisions for the planning session

- Should a public profile be eligible for search engine indexing by default or only after a separate choice?
- Should a current employer be blockable from directory results? A public link remains visible to signed-out visitors.
- Should employers request contact through the platform or use a candidate-selected external link?
- What should happen to existing share links when a handle changes or a candidate leaves?
