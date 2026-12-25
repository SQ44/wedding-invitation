#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
tmp=$(mktemp -d)
pid=''
trap 'if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; fi; rm -rf "$tmp"' EXIT
export WEDDING_DB="$tmp/test.sqlite"
export WEDDING_ADMIN_HASH="$(php -r 'echo password_hash("test-only-password", PASSWORD_DEFAULT);')"
unset WEDDING_RSVP_DEADLINE WEDDING_LUNCHEON_TIME WEDDING_PHOTOS_TIME WEDDING_ORGANISER_WHATSAPP
token=$(php -r '$d=new PDO("sqlite:".getenv("WEDDING_DB"));$d->exec(file_get_contents("database/schema.sql"));$t=bin2hex(random_bytes(24));$d->prepare("INSERT INTO invitations(name,seats,token) VALUES(?,?,?)")->execute(["Test Couple",2,$t]);echo $t;')
php -S 127.0.0.1:8765 -t public >"$tmp/server.log" 2>&1 &
pid=$!
base=http://localhost:8765
for i in {1..30}; do if curl -fsS "$base/" >/dev/null 2>&1; then break; fi; sleep 0.2; done
url="$base/?token=$token"
status(){ curl -sS -o "$tmp/body" -w '%{http_code}' "$@"; }
csrf(){ sed -n 's/.*name="csrf" value="\([a-f0-9]*\)".*/\1/p' "$tmp/body" | head -1; }
[[ $(status "$base/") == 200 ]]
grep -q "Guest Assistance" "$tmp/body"
grep -q "Sage Green, White &amp; Black" "$tmp/body"
grep -q "<h3>Photo Session</h3>" "$tmp/body"
grep -q "Obama Kingdom Hall" "$tmp/body"
grep -q "Glochi Events Centre 2" "$tmp/body"
grep -q "q=-15.435674%2C28.338788" "$tmp/body"
grep -q "The Orchard" "$tmp/body"
grep -q "q=-15.346208%2C28.506278" "$tmp/body"
grep -q "/img/orchard.jpg" "$tmp/body"
grep -q '/assets/wedding.css?v=' "$tmp/body"
if grep -q '<a href="#rsvp">RSVP</a>\|<summary>How do I RSVP?' "$tmp/body"; then exit 1; fi
[[ $(status "$base/assets/wedding.css") == 200 ]]
grep -q 'object-fit:contain' "$tmp/body"
[[ $(status "$base/") == 200 ]]
grep -q "1:30 PM" "$tmp/body"
if grep -q "12:30 PM" "$tmp/body"; then exit 1; fi
grep -q "11:45 AM" "$tmp/body"
grep -q "https://wa.me/260974178303" "$tmp/body"
grep -q "Please open your personalised invitation link" "$tmp/body"
if grep -q 'name="attendance"' "$tmp/body"; then exit 1; fi
[[ $(status "$base/?token=invalid") == 404 ]]
[[ $(status -c "$tmp/cookies" "$url") == 200 ]]
grep -q 'Test Couple' "$tmp/body"
grep -q 'Reserved for 2 guests' "$tmp/body"
grep -q 'name="attendance"' "$tmp/body"
key=$(csrf); test -n "$key"
[[ $(status -b "$tmp/cookies" -d 'attendance=2' "$url") == 403 ]]
[[ $(status -b "$tmp/cookies" -d "csrf=$key&attendance=3" "$url") == 422 ]]
for n in 2 2 1 0 2; do
 [[ $(status -b "$tmp/cookies" -d "csrf=$key&attendance=$n" "$url") == 303 ]]
done
[[ $(status -b "$tmp/cookies" "$url") == 200 ]]
grep -q 'Response saved: 2 attending' "$tmp/body"
grep -q 'Update response' "$tmp/body"
php -r '$d=new PDO("sqlite:".getenv("WEDDING_DB"));if((int)$d->query("SELECT attendance FROM invitations")->fetchColumn()!==2||(int)$d->query("SELECT COUNT(*) FROM responses")->fetchColumn()!==4)exit(1);'
[[ $(status -b "$tmp/cookies" "$url&calendar=1") == 200 ]]
grep -q 'DTSTART:20270102T083000Z' "$tmp/body"
grep -q 'LOCATION:Obama Kingdom Hall' "$tmp/body"
[[ $(status -c "$tmp/admin" "$base/admin.php?export=1") == 200 ]]
grep -q 'Administrator sign in' "$tmp/body"
grep -q '/assets/admin.css?v=' "$tmp/body"
key=$(csrf); test -n "$key"
login(){ status -b "$tmp/admin" -c "$tmp/admin" -d "csrf=$key&action=login&username=$1&password=$2" "$base/admin.php"; }
userpass=$(php deployment/set-admin.php guesthost | sed -n 's/^Password: //p'); test -n "$userpass"
[[ $(login nobody test-only-password) == 200 ]]
grep -q 'Incorrect username or password' "$tmp/body"
[[ $(login guesthost test-only-password) == 200 ]]
[[ $(login admin "$userpass") == 200 ]]
[[ $(login Guesthost "$userpass") == 303 ]]
[[ $(status -b "$tmp/admin" "$base/admin.php?export=1") == 200 ]]
grep -q 'Test Couple' "$tmp/body"
rm "$tmp/admin"
[[ $(status -c "$tmp/admin" "$base/admin.php") == 200 ]]
key=$(csrf); test -n "$key"
[[ $(login admin test-only-password) == 303 ]]
[[ $(status -b "$tmp/admin" "$base/admin.php?export=1") == 200 ]]
grep -q 'Test Couple' "$tmp/body"
[[ $(status -b "$tmp/admin" "$base/admin.php") == 200 ]]
key=$(csrf); test -n "$key"
post(){ status -b "$tmp/admin" -L --data-urlencode "csrf=$key" "$@" "$base/admin.php"; }
# Bulk add: numbering stripped, blank lines ignored, existing and repeated names skipped
[[ $(post -d action=bulk -d seats=1 --data-urlencode $'names=1. Mr Bulk One\n\n12Ms Bulk Two\n  test couple \nMr Bulk One') == 200 ]]
grep -q 'Created 2 invitations. Skipped 2 already on the list: test couple, Mr Bulk One.' "$tmp/body"
grep -q '<h3>Mr Bulk One</h3>' "$tmp/body"
grep -q '<h3>Ms Bulk Two</h3>' "$tmp/body"
php -r '$d=new PDO("sqlite:".getenv("WEDDING_DB"));if((int)$d->query("SELECT COUNT(*) FROM invitations")->fetchColumn()!==3||(int)$d->query("SELECT COUNT(DISTINCT token) FROM invitations")->fetchColumn()!==3)exit(1);'
[[ $(post -d action=bulk -d seats=1 --data-urlencode $'names=\n  \n') == 200 ]]
grep -q 'Paste at least one name' "$tmp/body"
# Edit: rename and change seats; cannot drop seats below confirmed attendance
id=$(php -r '$d=new PDO("sqlite:".getenv("WEDDING_DB"));echo $d->query("SELECT id FROM invitations WHERE name=\"Ms Bulk Two\"")->fetchColumn();')
[[ $(post -d action=edit -d id="$id" -d seats=2 --data-urlencode 'name=Ms Bulk Two & Partner') == 200 ]]
grep -q 'Name and seats saved.' "$tmp/body"
grep -q '<h3>Ms Bulk Two &amp; Partner</h3>' "$tmp/body"
php -r '$d=new PDO("sqlite:".getenv("WEDDING_DB"));$r=$d->query("SELECT name,seats FROM invitations WHERE id='"$id"'")->fetch();if($r[0]!=="Ms Bulk Two & Partner"||(int)$r[1]!==2)exit(1);'
tid=$(php -r '$d=new PDO("sqlite:".getenv("WEDDING_DB"));echo $d->query("SELECT id FROM invitations WHERE name=\"Test Couple\"")->fetchColumn();')
[[ $(post -d action=edit -d id="$tid" -d seats=1 -d name=Renamed) == 200 ]]
grep -q 'Test Couple: 2 guests have already confirmed' "$tmp/body"
php -r '$d=new PDO("sqlite:".getenv("WEDDING_DB"));if($d->query("SELECT name FROM invitations WHERE id='"$tid"'")->fetchColumn()!=="Test Couple")exit(1);'
[[ $(post -d action=edit -d id="$id" -d seats=1 -d 'name= ') == 200 ]]
grep -q 'Enter a name and 1–20 seats.' "$tmp/body"
[[ $(post -d action=response -d id="$id" -d attendance=1) == 200 ]]
grep -q 'Attendance saved.' "$tmp/body"
grep -q '1 of 2 attending' "$tmp/body"
# Sent marker: starts unsent, can be marked and unmarked, and the page script's fetch gets 204
grep -q 'Not sent yet' "$tmp/body"
[[ $(post -d action=sent -d id="$id" -d sent=1) == 200 ]]
grep -q 'Marked as sent.' "$tmp/body"
grep -q '✓ Sent ' "$tmp/body"
grep -q 'Mark as not sent' "$tmp/body"
php -r '$d=new PDO("sqlite:".getenv("WEDDING_DB"));if($d->query("SELECT sent_at FROM invitations WHERE id='"$id"'")->fetchColumn()===null)exit(1);'
[[ $(post -d action=sent -d id="$id" -d sent=0) == 200 ]]
grep -q 'Marked as not sent.' "$tmp/body"
php -r '$d=new PDO("sqlite:".getenv("WEDDING_DB"));if($d->query("SELECT sent_at FROM invitations WHERE id='"$id"'")->fetchColumn()!==null)exit(1);'
[[ $(status -b "$tmp/admin" -H 'X-Requested-With: fetch' --data-urlencode "csrf=$key" -d action=sent -d id="$id" -d sent=1 "$base/admin.php") == 204 ]]
[[ $(status -b "$tmp/admin" -H 'X-Requested-With: fetch' --data-urlencode "csrf=$key" -d action=sent -d id=999999 -d sent=1 "$base/admin.php") == 404 ]]
[[ $(status -b "$tmp/admin" "$base/admin.php?export=1") == 200 ]]
grep -q 'Sent at' "$tmp/body"
[[ $(status -b "$tmp/admin" "$base/admin.php") == 200 ]]
[[ $(post -d action=revoke -d id="$id") == 200 ]]
grep -q 'Invitation revoked.' "$tmp/body"
[[ $(status -b "$tmp/cookies" "$url") == 200 ]]
grep -q 'Test Couple' "$tmp/body"
php -r '$d=new PDO("sqlite:".getenv("WEDDING_DB"));$d->exec("UPDATE invitations SET revoked=1");'
[[ $(status "$url") == 404 ]]
echo "HTTP integration tests passed"
