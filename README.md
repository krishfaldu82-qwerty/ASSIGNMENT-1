[README.txt](https://github.com/user-attachments/files/36456510/README.txt)
==============================================================================
 VISITOR PHOTO SLIDESHOW - HOW TO SET UP AND RUN (plain-text guide)
==============================================================================

WHAT IT DOES
  Visitors sign in on their phone and upload photos. Each photo shows on a
  TV or projector as soon as its upload finishes. Returning visitors see their
  earlier photos replayed after their new one.

WHAT YOU NEED
  - A Windows/macOS/Linux computer running XAMPP (PHP 8.1 or newer, Apache,
    MySQL). Download from https://www.apachefriends.org
  - A TV or projector with a web browser (or a laptop connected to it)
  - Phones on the same Wi-Fi as the computer


==============================================================================
 PART 1 - ONE-TIME SETUP
==============================================================================

STEP 1  Start the servers
  Open the XAMPP Control Panel and click START next to Apache and next to
  MySQL. Both turn green.

STEP 2  Put the project in the web folder
  Copy the folder "visitor-photo-slideshow" into:
      C:\xampp\htdocs\
  You should now have this file:
      C:\xampp\htdocs\visitor-photo-slideshow\index.php
  (Linux: /var/www/html/visitor-photo-slideshow/)

STEP 3  Create the database
  a) Open  http://localhost/phpmyadmin   (no password needed on XAMPP)
  b) Click the "Import" tab
  c) Click "Choose file" and pick  database.sql  from the project folder
  d) Scroll down and click "Import"
  The left list now shows "photo_slideshow" with 5 tables.
  WARNING: importing again erases all data.

STEP 4  Create your settings file
  a) In the project folder, COPY the file  .env.example  and rename the copy
     to  .env   (make sure it is not ".env.txt"; on Windows turn on
     View > File name extensions)
  b) Open .env in Notepad and change these two lines to your own secrets:
         ADMIN_PASSWORD=choose-a-long-password
         DISPLAY_KEY=choose-another-secret
  c) Leave the database lines alone (user "root", empty password) - that is
     what XAMPP uses.

STEP 5  Check PHP extensions (usually already fine)
  Open  http://localhost/dashboard/phpinfo.php  and press Ctrl+F to search
  for: gd, fileinfo, mbstring, exif. If one is missing, open
  C:\xampp\php\php.ini, remove the ";" at the start of its "extension=" line,
  save, and Stop/Start Apache.


==============================================================================
 PART 2 - WHERE TO GO (ALL URLS)
==============================================================================

  BASE ADDRESS (on the XAMPP computer):
      http://localhost/visitor-photo-slideshow/

  BASE ADDRESS (phones, TV): use the computer's IP address instead, e.g.
      http://192.168.1.20/visitor-photo-slideshow/
  (find it with  ipconfig  on Windows -> "IPv4 Address")

  +------------------+-------------------------------+------------------------+
  | PAGE             | ADD THIS TO THE BASE ADDRESS  | WHO USES IT            |
  +------------------+-------------------------------+------------------------+
  | Sign in/sign up  | login.php                     | Visitors (start here)  |
  | Dashboard        | index.php                     | Visitors, after login  |
  | My photos        | my.php                        | Visitors               |
  | TV display       | display.php?key=YOUR_KEY      | TV / projector         |
  | Admin            | admin.php                     | Staff                  |
  | phpMyAdmin       | (http://localhost/phpmyadmin) | You, for setup only    |
  +------------------+-------------------------------+------------------------+

  YOUR_KEY is the DISPLAY_KEY you wrote in .env.

  Files used behind the scenes (do not open them yourself):
      upload.php   recover.php   logout.php   api/next.php

  If a visitor opens index.php or my.php without being signed in, they are
  sent to login.php automatically. After signing up or signing in they are
  sent to index.php (the dashboard).


==============================================================================
 PART 3 - RUNNING IT
==============================================================================

A) QUICK TEST ON YOUR OWN COMPUTER
  1. Open  http://localhost/visitor-photo-slideshow/login.php
  2. On the tab "I'm new here": type a name, tick the consent box, click
     "Create my visit". You land on the dashboard. Write down your VISITOR
     CODE (shown on the right).
  3. Open a second browser window:
         http://localhost/visitor-photo-slideshow/display.php?key=YOUR_KEY
     Click once on it to go full screen.
  4. On the dashboard, drop a JPEG into the upload box (or click "Choose
     photos"). Within about 3 seconds it appears on the display with your
     name underneath, for 8 seconds.

B) REAL EVENT WITH PHONES AND A TV
  1. Connect the computer, the TV and the phones to the SAME Wi-Fi.
  2. Find the computer's IP address (example: 192.168.1.20).
  3. Windows asks to allow Apache through the firewall the first time: choose
     "Private networks". (Later: Windows Defender Firewall > Allow an app >
     tick Apache HTTP Server for Private.)
  4. On the TV browser open (use the IP address, NOT localhost):
         http://192.168.1.20/visitor-photo-slideshow/display.php?key=YOUR_KEY
     The TV shows the address visitors should type on their phones.
  5. Visitors open  http://192.168.1.20/visitor-photo-slideshow/  on their
     phones, sign up, and upload.
  6. Staff open  http://192.168.1.20/visitor-photo-slideshow/admin.php  and
     sign in with ADMIN_PASSWORD to remove any photo.

C) COMING BACK LATER
  - Same phone: just open the site. You stay signed in (private cookie).
    Upload a new photo: it plays first, then your earlier photos.
  - A different phone: open login.php, click the tab "I've been before",
    enter your name and your visitor code.
  - To sign out of a phone: click "Sign out" in the left bar (top bar on
    phones). Your photos are kept.


==============================================================================
 PART 4 - AUTOMATIC TESTS
==============================================================================

  Open Command Prompt:
      cd C:\xampp\htdocs\visitor-photo-slideshow
      C:\xampp\php\php.exe tests\run.php
  Expect lines starting with PASS and a final "N passed, 0 failed".
  The manual test checklist (with a results column) is in TEST_PLAN.md.


==============================================================================
 PART 5 - SETTINGS YOU CAN CHANGE (file .env)
==============================================================================

  SLIDE_SECONDS=8            seconds each photo stays on the screen
  MAX_FILE_MB=8              biggest allowed photo
  MAX_FILES_PER_SELECTION=5  photos per selection
  MAX_PHOTOS_PER_VISITOR=50  photos one visitor may keep
  UPLOADS_PER_MINUTE=10      speed limit per visitor
  MAX_PENDING_NEW=60         slides allowed to wait before "screen is busy"
  QUEUE_TTL_MINUTES=120      waiting slides older than this are dropped
  REPLAY_LIMIT=10            earlier photos replayed for a returning visitor
  VISIT_GAP_MINUTES=30       photos newer than this count as "this visit"
  RETENTION_DAYS=30          photos are deleted automatically after this long
  TIMEZONE=Asia/Kolkata
  Changes apply on the next page load. No restart needed.


==============================================================================
 TROUBLESHOOTING
==============================================================================

  "Something went wrong on the server..."
      MySQL is not running or database.sql was not imported (Part 1, 1 and 3).
  Blank page / syntax error
      PHP older than 8.1. Install a newer XAMPP.
  "Call to undefined function mb_... / imagecreatefrom..."
      A PHP extension is missing. See Part 1, step 5.
  Phone cannot open the address
      Different Wi-Fi, firewall blocking Apache, or you used "localhost" on the
      phone. Use the computer's IP address. Some public Wi-Fi blocks devices
      from talking to each other.
  Display says "Display key missing or wrong"
      The key= in the address must match DISPLAY_KEY in .env exactly.
  Admin says "switched off"
      ADMIN_PASSWORD is still "change-me" or empty. Edit .env.
  "That file is too large for this server"
      Raise upload_max_filesize and post_max_size in C:\xampp\php\php.ini
      (at least 8M and 10M) and restart Apache.
  iPhone photo refused
      It is probably HEIC. iPhone: Settings > Camera > Formats > "Most
      Compatible", or share the photo as JPEG.
  Photo uploaded but not on the display
      Check the display page is open with the right key and is not showing
      "Reconnecting". Slides waiting longer than QUEUE_TTL_MINUTES are dropped.
  "This form has expired"
      Refresh the page and try again.
  Start again from zero
      Re-import database.sql and delete the photos in the "uploads" folder
      (keep .htaccess and .gitkeep).

==============================================================================
