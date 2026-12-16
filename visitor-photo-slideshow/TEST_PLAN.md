# Test plan

## 1. Automated tests (no database needed)

```
php tests/run.php
```

Covers name validation, visitor-code generation, and every upload rule: large JPEG is shrunk, transparent PNG converted, text file renamed `.jpg` rejected, GIF rejected, over-size file rejected, empty file rejected, huge-pixel header rejected, PHP's own size error mapped, non-HTTP file refused.

| Date run | PHP version | Passed / failed | Notes |
|---|---|---|---|
| _fill in_ | _fill in_ | _fill in_ | _fill in_ |

## 2. Manual tests (need Apache + MySQL)

**Set up first:** import `database.sql`, copy `.env.example` to `.env`, set `ADMIN_PASSWORD` and `DISPLAY_KEY`. Open the display on one screen: `http://<computer-ip>/visitor-photo-slideshow/display.php?key=<DISPLAY_KEY>`. Use two phones, or two different browsers (or one normal + one private window) to act as two visitors.

Write **Pass** or **Fail** (and what you saw) in the Result column. A failed test is not a problem to hide: record it in `AI_LOG.md` with how you fixed it.

| ID | Area | Steps | Expected | Result |
|---|---|---|---|---|
| T01 | Consent | Open `login.php`, type a name, leave the box unticked, press Create my visit | Blocked, message asks you to tick the box; nothing stored (check `visitors` table) | |
| T02 | Name rules | Try names `<b>x</b>`, an empty name, and a 41-letter name | Each refused with a message; `José` and `O'Brien` accepted | |
| T03 | First upload | Sign up, upload one JPEG | Row status says on screen now; the photo appears on the display within about 3 s and stays 8 s with the name as caption | |
| T04 | Duration | Upload 3 photos together; time the display | Each shows for about `SLIDE_SECONDS` seconds, in order | |
| T05 | Idle screen | Wait until the queue is empty | Display shows the welcome screen and the join address | |
| T06 | Returning (same device) | Close the tab, wait 31 minutes (or set `VISIT_GAP_MINUTES=1`), reopen, upload a new photo | "Welcome back"; the new photo plays first, then earlier photos (oldest first, captions say welcome back) | |
| T07 | No repeat in one visit | In a first-ever visit upload 3 photos together | Each plays exactly once; no replays | |
| T08 | Replay only once per visit | After T06, upload another photo right away | New photo plays; replays are not queued again | |
| T09 | Returning (new device) | On the other browser use "Sign in with your visitor code" with the right name and code | Signed in; "My photos" shows the earlier photos | |
| T10 | Wrong code / throttling | Enter a wrong code 11 times | Same generic error each time, then "Too many wrong attempts" | |
| T11 | Too big | Upload a file larger than `MAX_FILE_MB` | Refused with a clear message; nothing on screen | |
| T12 | Not a photo | Rename a `.txt` file to `.jpg` and upload; also upload a `.gif` | Both refused: "Only JPEG, PNG or WebP" | |
| T13 | Simultaneous uploads | Two or more visitors each select 5 photos and press upload at the same moment | All photos arrive, none lost or duplicated on the display, order is first come first served, uploaders see an estimated wait | |
| T14 | Queue full | Set `MAX_PENDING_NEW=3`, switch off the display, upload 4+ photos | Later uploads refused with "screen is very busy" | |
| T15 | Delete one photo | In "My photos" delete a photo that is waiting in the queue | Gone from the page and never shown; file is gone from `uploads/` | |
| T16 | Delete everything | "Delete everything about me" | Photos, visitor row and tokens gone (check the tables and `uploads/`); the old code no longer signs in | |
| T17 | Other people's photos | Take the id of a photo that belongs to visitor A, submit the delete form as visitor B (edit the hidden field in dev tools) | "That photo was not found"; the photo stays | |
| T18 | Admin off by default | Open `admin.php` with `ADMIN_PASSWORD=change-me` | "Admin is switched off" | |
| T19 | Admin moderation | Set a real password, sign in, remove a photo, clear waiting slides | Photo and file removed; queue cleared | |
| T20 | Display key | Open `display.php` and `api/next.php` without or with a wrong key | 403 for both | |
| T21 | GPS removed | Upload a phone photo with location on; download the stored file from `uploads/` and inspect it (for example with an online EXIF viewer or `exiftool`) | No EXIF data, no GPS | |
| T22 | Rotation | Upload a portrait photo taken on a phone | Shown upright on the display | |
| T23 | Scripts blocked in uploads | Browse to `uploads/test.php` (create the file by hand) | 403 Forbidden, code is not executed | |
| T24 | Retention | Set `RETENTION_DAYS=1`, edit one photo's `created_at` in phpMyAdmin to 3 days ago, upload any photo (this runs housekeeping; wait 10 minutes after the last run or delete `uploads/.last_cleanup`) | The old photo and its file are deleted | |
| T25 | Shared device | After signing up on a browser, press **Sign out** | `login.php` is shown; the earlier visitor's photos still exist and the code still signs in | |
| T26 | Display recovers | Stop MySQL for 10 s with the display open, then start it | Display shows "Reconnecting" then resumes by itself | |
| T27 | Signed-out redirect | Signed out, open `index.php` and `my.php` directly | Both redirect to `login.php` | |
| T28 | Landing page | Sign up, then separately sign in with name + code on the other browser | Both end on the dashboard (`index.php`) with a greeting and the upload box | |
| T29 | Already signed in | While signed in, open `login.php` | Redirects to the dashboard | |
| T30 | Phone layout | Open the dashboard on a phone (or narrow the window below 980 px) | Sidebar becomes a top bar, stats stack, upload box is usable with one thumb | |

## 3. Results summary (fill in after testing)

| Total | Passed | Failed | Fixed by (commit) |
|---|---|---|---|
| 30 | | | |
