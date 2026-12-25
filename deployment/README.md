# Ubuntu deployment
Use a dedicated PHP 8.4 FPM pool and HTTPS virtual host. Do not expose the repository root.
1. Clone the private repository to /opt/wedding-invitation using a read-only deploy key.
2. Install PHP-FPM, PHP SQLite extension, nginx, sqlite3 and webp using packages supported by your Ubuntu release.
3. Run bash deployment/optimise-images.sh from the repository. Inspect output sizes.
4. Create /var/lib/wedding owned by the dedicated PHP pool user, mode 0700. Initialise /var/lib/wedding/wedding.sqlite using sqlite3 and database/schema.sql as that user.
5. Generate a password hash interactively using PHP password_hash with PASSWORD_DEFAULT; never commit the password or hash. Configure the pool environment WEDDING_ADMIN_HASH and WEDDING_DB=/var/lib/wedding/wedding.sqlite. Optional WEDDING_RSVP_DEADLINE must be an ISO 8601 timestamp with +02:00 offset. Leave unset until the couple chooses a deadline. Optional `WEDDING_LUNCHEON_TIME` overrides the confirmed local time of 12:30 PM. Optional `WEDDING_PHOTOS_TIME` sets the photo session time at The Orchard (for example `11:30 AM`); until it is set the page shows "Time to be confirmed". Optional `WEDDING_ORGANISER_WHATSAPP` overrides the approved public organiser contact (default: 260974178303); use international format (digits only, no leading zero). Reload PHP-FPM after changing the pool environment. Never commit guest tokens or unapproved contact details.
   Give each organiser a personal login with `sudo -u wedding env WEDDING_DB=/var/lib/wedding/wedding.sqlite php deployment/set-admin.php <username>`. It prints a new random password once; run it again to reset a forgotten password. On an existing database, apply database/schema.sql first to add the `admins` table. The shared WEDDING_ADMIN_HASH password signs in with the username `admin`.
6. Configure deployment/nginx.conf with the actual PHP socket, checkout path and valid TLS certificate. Run nginx -t before reloading. Enable PHP OPcache.
7. Test /admin.php, create a test invitation, and complete the acceptance checklist. Revoke the test invitation.
8. Schedule deployment/backup.sh with WEDDING_DB and WEDDING_BACKUP_DIR outside the web root. Restrict backup permissions and test restoration separately.
## React, Tailwind CSS and Framer Motion frontend
The self-hosted, compiled React/Framer Motion bundle is committed at `public/assets/invitation.js`. Tailwind CSS 3.4 compiles the guest and administrator stylesheets into `public/assets/wedding.css` and `public/assets/admin.css`; both share the light green, white and black colour tokens in `tailwind.config.cjs`. Edit `frontend/wedding.css` and `frontend/admin.css` to adjust styles, then rebuild. A normal Git pull deploys it without Node or a package installation on the PHP server. It never loads application JavaScript from a third-party CDN. PHP renders the original form, countdown and navigation independently, so visitors with JavaScript disabled can still RSVP. To change the React source, install Node.js 20 or newer on a development machine, run `npm ci`, `npm run build`, and `npm test`, then commit the updated source and compiled assets. Keep the private invitation tokens out of test fixtures.
## Acceptance checklist
- Verify the public invitation shows guest-help instructions but no RSVP submission form. Confirm guest navigation, venue links, image alignment and countdown at 320, 375, 768 and 1440px. Confirm that the luncheon time and organiser WhatsApp link match approved details. The production entry point is `public/index.php`; the root `index.html` is a legacy prototype and must not be served.
- Confirm React enhancements load from `/assets/invitation.js` and test mobile menu, countdown, RSVP choice synchronisation, and administrator filters. Confirm both compiled Tailwind stylesheets return HTTP 200. Disable JavaScript and verify the PHP form still submits. Verify confirmed totals after a real round trip using a disposable guest invitation. The admin overview reflects the latest server-rendered data after page load; it does not poll in the background.
- Anonymous admin access denied; invalid password rejected; CSRF rejected.
- Individual and couple links show correct name; invalid and revoked links return 404.
- Confirm, decline, partial attendance, repeat and change response; refresh and verify persistence and dashboard totals.
- Confirm calendar download and Google Calendar date/time on Android and iOS. Confirm end time with organisers before launch.
- Verify CSV access requires admin; verify manual corrections.
- Verify deadline on both page and POST.
- Verify WebP response and JPEG fallback; measure cold-cache mobile LCP and transfer bytes with browser network throttling. Target LCP <1.5s on good 4G, initial transfer <200KB; do not claim success until measured.
- Check WhatsApp preview uses generic wedding details. Never share live guest tokens in logs or test reports.
## Rollback
Back up database before changes. Restore previous known-good code revision and configuration; do not overwrite live RSVP data without reconciliation.
