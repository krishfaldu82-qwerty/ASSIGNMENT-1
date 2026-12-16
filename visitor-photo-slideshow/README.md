# Visitor Photo Slideshow

Visitors sign in on their phone and upload photos. **Each photo appears on a TV or projector the moment its upload finishes** and stays for a fixed time. When someone **comes back**, their earlier photos play too, after their new one.

- Dark "midnight ink" interface: split-screen sign-in page, a dashboard after login, a photo gallery, a TV display, and a staff page
- Returning visitors are recognised by a private cookie, or by name + visitor code on a new phone
- Explicit consent, EXIF/GPS removal, "delete my photos", automatic deletion after 30 days, admin moderation
- Every file is checked by content, size and pixel limits; many people can upload at once

**Deployed link:** none. It runs on a laptop at the venue (see below).

## Tech stack

PHP 8.1+ · MySQL/MariaDB · Apache (XAMPP) · plain HTML, CSS and JavaScript. No framework, no CDN, no external fonts. Details and diagrams: [ARCHITECTURE.md](ARCHITECTURE.md).

---

## Where to go: every page and its URL

Base address on the computer running XAMPP: `http://localhost/visitor-photo-slideshow/`
On phones and the TV, replace `localhost` with the computer's network address, for example `http://192.168.1.20/visitor-photo-slideshow/`.

| Page | URL (after the base address) | Who | What it does |
|---|---|---|---|
| **Sign in / sign up** | `login.php` | Visitors | The only page a signed-out visitor sees. Tab "I'm new here" = name + consent. Tab "I've been before" = name + visitor code. |
| **Dashboard** | `index.php` | Visitors | Where you land after signing in. Upload box, stats, recent photos, your visitor code. Redirects to `login.php` if you are not signed in. |
| **My photos** | `my.php` | Visitors | Gallery. Delete a photo, or delete everything about you. |
| **TV display** | `display.php?key=YOUR_DISPLAY_KEY` | The TV or projector | The slideshow. Click once for full screen. |
| **Admin** | `admin.php` | Staff | Remove any photo, clear the waiting queue. Needs `ADMIN_PASSWORD`. |
| phpMyAdmin | `http://localhost/phpmyadmin` | You, once | Import `database.sql`. |

Pages used behind the scenes (you never open these yourself): `upload.php`, `recover.php`, `logout.php`, `api/next.php`.

### The three flows

```
VISITOR  login.php --(sign up or sign in)--> index.php (dashboard) --> upload photos --> my.php
TV       display.php?key=...   (welcome screen until a photo arrives, then the slideshow)
STAFF    admin.php --(password)--> remove photos / clear queue
```

---

## Setup (XAMPP)

1. Install XAMPP (PHP 8.1 or newer). Open the XAMPP Control Panel and **Start** Apache and MySQL.
2. Copy the `visitor-photo-slideshow` folder into `C:\xampp\htdocs\` (so `index.php` is at `C:\xampp\htdocs\visitor-photo-slideshow\index.php`).
3. Open `http://localhost/phpmyadmin` → **Import** → choose `database.sql` → **Import**. This creates the `photo_slideshow` database.
4. In the project folder copy `.env.example` to `.env` and set your own `ADMIN_PASSWORD` and `DISPLAY_KEY`. Leave `DB_USER=root` and an empty `DB_PASS=` (the XAMPP defaults). The admin page stays off while the password is `change-me`.
5. Check PHP has the `gd`, `fileinfo` and `mbstring` extensions (on by default in XAMPP; `exif` is used to rotate phone photos if present).

## Run

1. **Try it on your computer.** Open `http://localhost/visitor-photo-slideshow/login.php`, create a visit, and you land on the dashboard.
2. **Open the display** in a second window: `http://localhost/visitor-photo-slideshow/display.php?key=YOUR_DISPLAY_KEY`.
3. **Upload a photo** on the dashboard. It appears on the display within about 3 seconds, with your name underneath.
4. **For real phones and a TV**, connect everything to the same Wi-Fi, find the computer's IP address (`ipconfig` on Windows, look for IPv4 Address), allow Apache through the firewall for private networks, and open the display with that IP address (not `localhost`), because the welcome screen shows visitors the address to type.

A longer step-by-step guide with troubleshooting is in [README.txt](README.txt).

## Settings (`.env`)

`SLIDE_SECONDS`, `MAX_FILE_MB`, `MAX_FILES_PER_SELECTION`, `MAX_PHOTOS_PER_VISITOR`, `UPLOADS_PER_MINUTE`, `MAX_PENDING_NEW`, `QUEUE_TTL_MINUTES`, `REPLAY_LIMIT`, `VISIT_GAP_MINUTES`, `RETENTION_DAYS`. Their meaning and reasons are in [ASSUMPTIONS.md](ASSUMPTIONS.md). Changes apply on the next page load; no restart is needed.

## Tests

```
C:\xampp\php\php.exe tests\run.php      (or:  php tests/run.php)
```

The manual plan, with a results column, is in [TEST_PLAN.md](TEST_PLAN.md).

## Project layout

| Path | What it is |
|---|---|
| `login.php`, `recover.php`, `logout.php` | Sign up, sign in on another device, sign out |
| `index.php` | Dashboard (upload page) |
| `upload.php` | Receives one photo, validates, stores, queues |
| `my.php` | Gallery and deletion |
| `display.php`, `api/next.php`, `assets/display.js` | The TV slideshow |
| `admin.php` | Moderation |
| `lib/` | `validation.php`, `images.php`, `photos.php`, `queue.php`, `layout.php` |
| `assets/` | `style.css` (dark theme), `app.js`, `display.js`, `confirm.js` |
| `config.php` | Settings, database, visitor cookie, CSRF, throttling |
| `database.sql` | Schema |
| `uploads/` | Stored photos (never committed) |

## Documents

[ASSUMPTIONS.md](ASSUMPTIONS.md) · [ARCHITECTURE.md](ARCHITECTURE.md) · [AI_LOG.md](AI_LOG.md) · [TEST_PLAN.md](TEST_PLAN.md)

## Known limits

- One display at a time; use HTTPS for a real deployment.
- HEIC and GIF are refused; the site needs JavaScript.
- The app cannot verify that other people in a photo agreed; moderation exists for that.
- The code has not been run by its AI author (no PHP in that environment). See AI_LOG.md, "Honest limits".
