# AI log

How AI was used on this project, what it got wrong, and how that was caught.

**Tool used:** Claude (chat), working from the assignment text in a single session, producing the code, tests and documents in this repository.

**Honest limits of this log:** it records what actually happened in that session. The AI had no PHP interpreter in its working environment, so it could syntax-check the JavaScript (`node --check`) but **could not run any PHP or the database**. Nothing in the PHP has been executed by the AI. Running `php tests/run.php` and the manual plan in `TEST_PLAN.md` is the owner's job, and anything that fails there should be added below as a new entry (see "Add your own entries").

---

## 1. Prompt: the assignment, pasted as-is
**Asked:** build the Visitor Photo Slideshow and all required repository files.
**AI did:** chose plain PHP + MySQL on XAMPP (the stack the student already works with, so every part can be explained), proposed the data model, and planned the repository: documents, tests and a commit history built feature by feature.
**Why it matters:** the grading is about decisions, so the stack choice and the rejected alternatives are written down in ARCHITECTURE.md.

## 2. Decision: how to recognise a returning visitor
**Options the AI weighed:** (a) name only, (b) cookie only, (c) cookie + name/code fallback, (d) e-mail login.
**Chosen:** (c). Name-only is ambiguous and lets anyone claim another person's photos; cookie-only loses the visitor when they change phone; e-mail collects personal data the brief does not need.
**Result:** hashed cookie token + 6-character code. See ASSUMPTIONS A5–A10.

## 3. AI was wrong (design): replaying the photos the visitor had just uploaded
**What the AI first designed:** one upload request per photo (so each photo plays as soon as its own upload completes), and "if the visitor has earlier photos, queue them for replay" checked on every upload.
**The mistake:** with one request per photo, the second photo of a first-time visitor sees the first one as an "earlier photo" and queues it again, so it plays twice, and every later photo in the batch repeats the replays.
**How it was noticed:** the AI traced a first-time visitor sending 3 photos through the queue logic before writing the upload code.
**Fix:** a *visit* is defined as 30 minutes of activity (`VISIT_GAP_MINUTES`). Only photos older than that are replayed, and replays are queued at most once per visit. See `enqueue_replays()` in `lib/queue.php` and ASSUMPTIONS A10.
**Still to verify by running it:** manual tests T07 and T08.

## 4. AI was wrong (design): a race-prone way to hand slides to the display
**What the AI first planned:** `SELECT ... FOR UPDATE` on the next queue row, then `UPDATE` it.
**The mistakes:** it needs a transaction per poll, it locks joined tables as well, and the variant that locks only the queue table (`FOR UPDATE OF`) is not supported by MariaDB, which is what XAMPP installs. Written the simple way, two displays or a double poll could receive the same slide.
**How it was noticed:** while thinking about "several people upload at once" and what XAMPP actually ships with.
**Fix:** one atomic statement, `UPDATE playback_queue SET claimed_at=NOW(), claim_token=? WHERE claimed_at IS NULL ORDER BY (kind='replay'), id LIMIT 1`, followed by a read by the unique claim token. Works on both MySQL and MariaDB. See `claim_next()` in `lib/queue.php`.
**Still to verify by running it:** manual test T13.

## 5. AI was wrong (code): a leftover handler that would have broken deleting photos
**What happened:** the "Delete" form in `my.php` was first written with the inline attribute `onsubmit="return false"` while the AI was switching from inline confirm prompts (used in an earlier project) to a small external script, because this project's Content-Security-Policy forbids inline scripts.
**The mistake:** the leftover attribute cancels the form submit, so the Delete button could never work in any browser that runs inline handlers. Under this project's CSP the browser blocks the handler instead (with only a console error), so the bug would have stayed hidden until someone relaxed the CSP, which is exactly why it was easy to miss.
**How it was noticed:** a `grep -n onsubmit` pass over all PHP files after writing the page.
**Fix:** commit `bc88533` removes it; confirmation now comes from `data-confirm` attributes handled in `assets/confirm.js`.
**Lesson:** after changing an approach, search the whole code base for the old one.

## 6. Prompt/decision: privacy and consent
**Asked (by the assignment):** address privacy because photos of people are shown publicly.
**AI proposed:** explicit un-ticked checkbox with a plain statement (stored with a version and timestamp), EXIF/GPS stripping by re-encoding, withdrawal through "My photos", automatic deletion after 30 days, a moderation page, no third-party scripts or fonts, and a CSP.
**Judgement call to review:** the app cannot verify consent of *other people* in a photo; it relies on the visitor's statement and moderation. That is stated openly in ASSUMPTIONS A18.

## 7. Prompt/decision: file validation and concurrency
**AI proposed:** decide type from file *content* (not name), check pixel count before decoding, re-encode, random names; one file per request; atomic queue claim; per-visitor and queue-length limits.
**Caveat recorded:** the queue-length check is not locked, so a burst can exceed the limit slightly (A29).

## 8. AI limitation: the pixel-bomb test is a guess
The unit test builds a PNG header that claims 20000 × 20000 pixels. The AI could not run it, and it was not sure which type PHP's `finfo` reports for such a crafted file. So the test only asserts "rejected" (any status), not a specific one. If you run it and it passes with a specific status, tighten the assertion.

## 9. AI was wrong (UX): sign-in and the app were mixed on one page
**What the AI first built:** a single `index.php` that showed the sign-up form when you were signed out and the upload page when you were signed in, plus a "sign in with code" form tucked inside a collapsible section. After a successful code sign-in the visitor was bounced back to `index.php` again.
**The mistake:** it felt like the app kept asking you to "go to the login page" instead of having one clear login page and one clear landing page. The owner pointed this out and asked for a separate sign-in page, a landing page after login, and a better looking interface.
**How it was noticed:** reported by the owner, not by the AI.
**Fix:** `login.php` is now the only signed-out page (tabs: "I'm new here" / "I've been before"), `index.php` is a dashboard that redirects to `login.php` when nobody is signed in, `recover.php` and sign-up both finish on the dashboard, and `logout.php` returns to the sign-in page. Every redirect was re-checked with `grep`. See ASSUMPTIONS A32 and manual tests T27 to T29.
**Still to verify by running it:** T27 to T30.

## 10. Prompt: "give it its appropriate dark theme, make it look like the best UI"
**AI did:** replaced the plain stylesheet with a "midnight ink" theme (deep blue-black, apricot-to-rose gradient accent, mint and lilac secondary accents), a sidebar app shell with inline SVG icons, a split-screen sign-in page with a decorative polaroid collage made only from CSS gradients, stat cards, a drag-and-drop upload box and a gallery.
**Constraint kept on purpose:** the Content-Security-Policy still forbids inline scripts and styles, so the design uses only the stylesheet and inline SVG (no web fonts, images or CDNs). A grep for `style="`, `onclick=` and `onsubmit=` over all PHP files found none.
**Small slip while writing it:** a stray, meaningless attribute (`style-note=""`) was typed into the "Delete everything" card in `my.php`. It was spotted in a read-through before the commit and removed. It would have been harmless but it is the kind of thing a reviewer should look for in AI output.
**Limit:** the theme has not been looked at in a browser by the AI. Check it on a phone, a laptop and the TV, and tell the AI what looks wrong.

---

## Add your own entries

The assignment asks you to explain every part of what you submit. Before submitting:

1. Run `php tests/run.php` and the manual plan. Expect to find things; the code above was never executed.
2. For each real problem, add an entry here: the prompt you gave, what the AI answered, how you noticed it was wrong, and the fix (with the commit hash).
3. Ask the AI to explain any file you cannot explain yet, and write down what you learned.
