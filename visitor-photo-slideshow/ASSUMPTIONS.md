# Assumptions

The brief left gaps. Each one is listed with the choice made and why. Items marked **(setting)** can be changed in `.env`.

## Who uses it and where

| # | Gap | Assumption | Why |
|---|---|---|---|
| A1 | What is the "display"? | One TV or projector running a browser, opened at `display.php?key=...`. Visitors use their own phones on the same network. | Works on any smart TV browser or laptop; no app to install. |
| A2 | How many displays? | Exactly one. If two browsers open the display they split the slides between them, because each slide is handed out once. | Keeps the queue simple and avoids the same photo being shown twice. |
| A3 | Is the venue network trusted? | No. Anyone on the network can reach the upload page, so every input is validated server-side. The display and admin pages are protected by secrets. | Uploads are public-facing by nature. |
| A4 | HTTPS? | Local/event use is plain HTTP. The app sets `Secure` cookies automatically when it is served over HTTPS. A real deployment must use HTTPS. | Cannot get a certificate for `localhost` or a LAN address. |

## Identifying a returning visitor

| # | Gap | Assumption | Why |
|---|---|---|---|
| A5 | Is a name enough? | No. Names are not unique ("Rahul" ×20) and anyone could type another person's name to see or replace their photos. | Name-only identification is both ambiguous and spoofable. |
| A6 | How is a returning visitor recognised? | Primary: a random 256-bit token in a long-lived `HttpOnly` cookie (1 year). Only its SHA-256 hash is stored. Fallback on a new device: **name + 6-character visitor code**, shown to the visitor after sign-up. | No passwords or e-mail to collect; the code is easy to type; a stolen database does not reveal usable cookie tokens. |
| A7 | Shared device (a kiosk tablet) | The sidebar shows who is signed in, with a **Sign out** button that removes the cookie on this device (photos stay saved) and returns to the sign-in page. | Cheapest protection against the next guest uploading as the previous one. |
| A8 | Guessing codes | 6 characters from a 31-symbol alphabet (about 887 million values) plus the name must match. Wrong attempts are limited to 10 per IP per 15 minutes. The error message does not say whether the name or code was wrong. | Makes brute force impractical without needing accounts. |
| A9 | Lost cookie and lost code | The visitor is treated as a new person; the old photos stay until they expire. | There is no e-mail or phone number to verify identity with, and adding one would collect more personal data. |
| A10 | What counts as "visiting again"? | A visit is a burst of activity. Photos uploaded less than 30 minutes ago belong to the **current** visit and are never replayed. Photos older than that are "previous photos". **(setting: VISIT_GAP_MINUTES)** | Without this, the second photo of a batch would trigger a replay of the first. |

## Slideshow behaviour

| # | Gap | Assumption | Why |
|---|---|---|---|
| A11 | "A specific duration" | Every slide shows for 8 seconds. **(SLIDE_SECONDS)** | Long enough to look at, short enough that a queue moves. |
| A12 | Order | New uploads always play before replays. Otherwise first come, first served. | "As soon as an upload completes" is the headline requirement. |
| A13 | Which previous photos? | The visitor's 10 most recent earlier photos, oldest first, queued **once per visit**, after their new photo. **(REPLAY_LIMIT)** | Bounded so one person cannot take over the screen. |
| A14 | Nothing in the queue | The display shows a welcome screen with the address to open on a phone. It does not loop old photos by itself. | Photos are only shown when their owner is actually there, which is what they consented to. |
| A15 | Display switched off while people upload | Slides waiting longer than 120 minutes are dropped from the queue (the photo itself is kept). **(QUEUE_TTL_MINUTES)** | Stops a huge backlog from playing hours later. |
| A16 | Captions | The visitor's name is shown under the photo. | The brief asks for a name, and a caption makes the screen social. It is part of what the consent text says. |

## Privacy and consent

| # | Gap | Assumption | Why |
|---|---|---|---|
| A17 | Consent | An unticked-by-default checkbox with a plain-language statement, required before the first upload. The consent version and time are stored. The text covers: shown publicly with name, shown again on later visits, rights to the photo, people in the photo, how to delete, automatic deletion. | Photos of people are displayed publicly; consent must be explicit, informed and recorded. |
| A18 | Photos of other people / children | The visitor confirms they have the right to share and that people shown are happy for it. The app cannot check this, so an admin page exists to remove photos at once. | Technical checks cannot detect consent of third parties. Moderation is the realistic control. |
| A19 | Withdrawing consent | "My photos" lets a visitor delete any photo, or everything about themselves (photos, name, code, device tokens) immediately. | Withdrawing consent should be as easy as giving it. |
| A20 | Retention | Photos are deleted automatically 30 days after upload. **(RETENTION_DAYS)** | Data minimisation. The side effect is that returning visitors after 30 days start fresh. |
| A21 | Location data | All photos are decoded and re-encoded, which removes EXIF (including GPS position, camera and time). Orientation is applied to the pixels first. | Phones embed the exact location of a photo; a public screen must not leak it. |
| A22 | Who can see stored photos | Files have random 128-bit names and sit in `uploads/`. The folder has no directory listing and runs no scripts. Anyone who is given a photo's URL can open it. | Unguessable URLs are good enough here because the same photos are shown publicly on the screen anyway. |
| A23 | Personal data kept | Name, visitor code, hashed device tokens, photos, consent time, and IP addresses of failed sign-ins for 1 day. No e-mail, phone, analytics or third-party scripts or fonts. | Collect only what the feature needs. |
| A24 | Admin | One shared admin password from `.env`. The admin page refuses to work while the placeholder `change-me` is set. | Enough for one event; a full account system is out of scope. |

## Files, limits and concurrency

| # | Gap | Assumption | Why |
|---|---|---|---|
| A25 | Allowed formats | JPEG, PNG, WebP, decided by the file **content**, not by name or browser-reported type. HEIC and GIF are refused with a helpful message. | Names and MIME types are controlled by the sender. HEIC is not decodable by PHP's GD. |
| A26 | Size limits | 8 MB per file **(MAX_FILE_MB)**, at most 40 million pixels and 12 000 px per side, 5 photos per selection **(MAX_FILES_PER_SELECTION)**, 50 photos stored per visitor **(MAX_PHOTOS_PER_VISITOR)**, 10 uploads per minute per visitor **(UPLOADS_PER_MINUTE)**. | Stops disk, memory and screen hogging. The pixel limit stops "decompression bombs". |
| A27 | Stored size | Photos are shrunk to at most 1920 px on the long side and saved as JPEG quality 85. | Full-HD is the biggest screen we target; small files load fast on the display. |
| A28 | Several people upload at once | Each photo is its own request with a random file name and its own database rows. The display takes slides from a queue with one atomic `UPDATE`, so none is lost or shown twice. When more than 60 new slides are waiting, new uploads are refused with a "busy" message. **(MAX_PENDING_NEW)** | Everyone gets a fair place in line and is told roughly how long the wait is. |
| A29 | The pending-queue limit | It is checked before inserting, not locked, so a burst can exceed 60 by a few. | A hard lock is not worth the complexity for a soft limit. |
| A30 | Browsers | Any current browser with JavaScript. The upload page does not work without JavaScript. | Progress bars and one-at-a-time sending need it. |
| A31 | Language | English only. | Not requested. |
| A32 | Page flow | A signed-out visitor can only reach `login.php`; every other visitor page redirects there. After signing up or signing in the visitor lands on the dashboard (`index.php`). | One clear entry point, and no page that mixes sign-in with the app. |
| A33 | Look and feel | Dark theme only, built from CSS (no images, web fonts or CDNs). The photo collage on the sign-in page is decorative colour shapes, not real photos. | Works offline on a venue network and shows nobody's photos to people who have not signed in. |
