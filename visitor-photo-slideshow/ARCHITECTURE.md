# Architecture

## Stack and why

| Layer | Choice | Reason |
|---|---|---|
| Server | **PHP 8.1+** (plain, no framework), Apache | I can explain every line; runs on XAMPP on a laptop at an event; no build step. |
| Database | **MySQL / MariaDB** (InnoDB) via PDO prepared statements | Foreign keys with cascading deletes make "delete everything about me" one statement; transactions and atomic `UPDATE` make the queue safe under concurrency. |
| Images | PHP **GD** + `finfo` | Decode and re-encode every upload (validates content, strips EXIF) without extra software. |
| Browser | Plain HTML, CSS and JavaScript, no libraries, no CDN | Works offline on a venue network; nothing external can see visitors; strict Content-Security-Policy with no inline scripts. |
| Display transport | **Polling** (`api/next.php` every ~2 s when idle) | Smart-TV browsers handle `fetch` everywhere; WebSockets would need a second server process. 2 s delay is fine for "as soon as it uploads". |

Considered and rejected: Node + WebSockets (instant push, but a second runtime to install and run); SQLite (simpler, but weaker concurrency for several simultaneous uploaders); Firebase (puts visitor photos on a third party).

## Components

```mermaid
flowchart LR
  subgraph Phone["Visitor's phone"]
    P1[login.php<br/>sign up / sign in]
    P0[index.php<br/>dashboard + upload]
    P2[assets/app.js<br/>sends one photo at a time]
    P3[my.php<br/>delete photos]
  end
  subgraph Server["PHP + Apache"]
    U[upload.php]
    R[recover.php]
    N[api/next.php]
    A[admin.php]
    IMG[lib/images.php<br/>validate + re-encode]
    Q[lib/queue.php]
    FS[(uploads/<br/>random-name JPEGs)]
  end
  DB[(MySQL<br/>visitors, tokens, photos,<br/>playback_queue)]
  subgraph TV["TV / projector"]
    D[display.php + display.js]
  end

  P1 --> DB
  P1 --> P0
  P2 -->|POST photo| U --> IMG --> FS
  U --> DB
  U --> Q --> DB
  P3 --> DB
  D -->|poll| N --> Q
  D -->|load image| FS
  A --> DB
```

## Data model

```mermaid
erDiagram
  visitors ||--o{ visitor_tokens : "has devices"
  visitors ||--o{ photos : uploads
  photos   ||--o{ playback_queue : "queued as"

  visitors {
    int id PK
    varchar name
    char code UK "6 chars, for other devices"
    varchar consent_version
    datetime consent_at
    datetime created_at
    datetime last_seen_at
  }
  visitor_tokens {
    char token_hash PK "SHA-256 of cookie value"
    int visitor_id FK
    datetime created_at
  }
  photos {
    int id PK
    int visitor_id FK
    char filename UK "32 random hex + .jpg"
    smallint width
    smallint height
    int bytes
    datetime created_at
  }
  playback_queue {
    bigint id PK
    int photo_id FK
    enum kind "new | replay"
    datetime enqueued_at
    datetime claimed_at "NULL = waiting"
    char claim_token
  }
  login_attempts {
    int id PK
    enum kind "recover | admin"
    varchar ip
    datetime attempted_at
  }
```

All foreign keys are `ON DELETE CASCADE`: deleting a visitor removes their device tokens, photos and queue entries; deleting a photo removes its queue entries. Files on disk are deleted by the PHP code at the same moment.

## What happens when a photo is uploaded

```mermaid
sequenceDiagram
  participant V as Visitor phone
  participant U as upload.php
  participant DB as MySQL
  participant D as Display
  V->>U: POST photo (cookie + CSRF header)
  U->>U: check CSRF, identify visitor from cookie
  U->>U: limits: photos per visitor, per minute, queue length
  U->>U: process_upload: size, real type, pixels, decode, rotate, shrink, re-encode as JPEG
  U->>DB: BEGIN, insert photo, queue 'new', queue 'replay' x N (once per visit), COMMIT
  U-->>V: ok + "on screen in about N seconds"
  loop every slide / every 2 s when idle
    D->>DB: one atomic UPDATE claims the next waiting slide ('new' before 'replay')
    DB-->>D: filename + name
    D->>D: preload image, cross-fade, show for 8 s
  end
```

## Pages and redirects

```mermaid
flowchart LR
  S[Signed out] --> L[login.php]
  L -->|sign up| I[index.php dashboard]
  L -->|name + code, via recover.php| I
  I --> M[my.php]
  I -->|Sign out, via logout.php| L
  I -. no cookie .-> L
  M -. no cookie .-> L
```

Every visitor page checks `current_visitor()` first and redirects to `login.php` when there is none. `login.php` redirects to `index.php` when the visitor is already signed in.

## Key design decisions

1. **Returning visitors** are identified by a hashed cookie token, with a name + code fallback (see ASSUMPTIONS A5–A10).
2. **One request per photo.** Each photo reaches the screen the moment its own upload finishes, a failure only affects one photo, and PHP's `post_max_size` is never an issue for a batch.
3. **Atomic claim.** `UPDATE playback_queue SET claimed_at=NOW(), claim_token=? WHERE claimed_at IS NULL ORDER BY (kind='replay'), id LIMIT 1` is a single statement, so concurrent requests can never receive the same slide. (A "SELECT then UPDATE" would be a race, and `SELECT ... FOR UPDATE OF` is not supported by MariaDB, which ships with XAMPP.)
4. **Re-encode, never store the original.** Proves the file is an image, removes EXIF/GPS, and removes anything hidden in the file.
5. **Consent is data.** The version and time of consent are stored per visitor; withdrawing is one click in "My photos".
6. **No inline scripts or styles.** The Content-Security-Policy is `default-src 'self'`, so an injected script would not run even if an escaping mistake slipped in. All output goes through `htmlspecialchars` and all JavaScript uses `textContent`.

## Security summary

| Threat | Control |
|---|---|
| SQL injection | PDO prepared statements everywhere; the few interpolated numbers are cast integers from settings |
| XSS via name or file name | Name whitelist on input, `htmlspecialchars` on output, `textContent` in JavaScript, CSP |
| CSRF | Session token on every POST (header for uploads) |
| Malicious file (PHP in a "JPEG", pixel bomb) | Content sniffing, dimension check before decode, full re-encode, random `.jpg` name, scripts denied in `uploads/` |
| Guessing visitor codes or admin password | Attempt limits per IP, generic error message, constant-time comparison |
| Draining the queue / watching the display feed | `DISPLAY_KEY` required |
| Someone deleting another person's photo | Ownership enforced inside the delete query |
| Flooding | Per-file, per-minute, per-visitor and queue-length limits |
