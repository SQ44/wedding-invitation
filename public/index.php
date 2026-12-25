<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
$token = $_GET['token'] ?? '';
$invite = null;
if ($token !== '') {
 if (!is_string($token) || !preg_match('/^[a-f0-9]{48}$/D',$token)) { http_response_code(404); exit('Invitation not found'); }
 $q=db()->prepare('SELECT * FROM invitations WHERE token=? AND revoked=0'); $q->execute([$token]); $invite=$q->fetch();
 if (!$invite) { http_response_code(404); exit('Invitation not found'); }
 if ($_SERVER['REQUEST_METHOD']==='POST') {
  check_csrf();
  $deadline=getenv('WEDDING_RSVP_DEADLINE'); if($deadline && time()>=strtotime($deadline)){http_response_code(403);exit('RSVP has closed. Please contact the organiser.');}
  $n=filter_var($_POST['attendance']??null,FILTER_VALIDATE_INT);
  if ($n===false || $n<0 || $n>$invite['seats']) { http_response_code(422); exit('Invalid attendance'); }
  $d=db(); $d->beginTransaction();
  try { $q=$d->prepare('UPDATE invitations SET attendance=?, responded_at=CURRENT_TIMESTAMP WHERE id=? AND revoked=0 AND (attendance IS NULL OR attendance<>?)'); $q->execute([$n,$invite['id'],$n]); if($q->rowCount()) { $d->prepare('INSERT INTO responses(invitation_id,attendance) VALUES(?,?)')->execute([$invite['id'],$n]); } else { $check=$d->prepare('SELECT id FROM invitations WHERE id=? AND revoked=0'); $check->execute([$invite['id']]); if(!$check->fetch()) throw new RuntimeException('Invitation revoked'); } $d->commit(); } catch(Throwable $ex){$d->rollBack();http_response_code(409);exit('Unable to save response. Please try again.');}
  header('Location: /?token='.$token, true,303); exit;
 }
 if(isset($_GET['calendar']) && (int)$invite['attendance']>0){
  header('Content-Type: text/calendar; charset=utf-8'); header('Content-Disposition: attachment; filename="wedding.ics"');
  echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Wedding//Invitation//EN\r\nBEGIN:VEVENT\r\nUID:wedding-20270102@prudence.namataa.xyz\r\nDTSTAMP:".gmdate('Ymd\\THis\\Z')."\r\nDTSTART:20270102T083000Z\r\nSUMMARY:Prudence & Namataa Wedding\r\nLOCATION:Obama Kingdom Hall\\, Lusaka\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";exit;
 }
}
$deadlineRaw=getenv('WEDDING_RSVP_DEADLINE');
$deadlineAt=$deadlineRaw ? strtotime($deadlineRaw) : false;
$rsvpOpen=!$deadlineRaw || ($deadlineAt!==false && time()<$deadlineAt);
$luncheonTime=trim((string)getenv('WEDDING_LUNCHEON_TIME')) ?: '1:30 PM';
$photosTime=trim((string)getenv('WEDDING_PHOTOS_TIME')) ?: '11:45 AM';
$organiserPhone=preg_replace('/[\s()+-]/','',(trim((string)getenv('WEDDING_ORGANISER_WHATSAPP')) ?: '260974178303'));
$whatsapp=preg_match('/^[1-9][0-9]{7,14}$/D',$organiserPhone)
 ? 'https://wa.me/'.$organiserPhone.'?text='.rawurlencode('Hello, I need assistance with Prudence and Namataa’s wedding invitation.')
 : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta property="og:title" content="Prudence &amp; Namataa — Wedding invitation">
<meta property="og:description" content="Join us on Saturday, 2 January 2027 at 10:30 AM in Lusaka.">
<meta property="og:image" content="https://prudence.namataa.xyz/img/couple.jpg">
<meta property="og:type" content="website">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Prudence and Namataa's Wedding & Luncheon</title>
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<link rel="stylesheet" href="/assets/wedding.css?v=<?= (int)filemtime(__DIR__.'/assets/wedding.css') ?>">
</head>
<body>
<a class="skip" href="#main">Skip to invitation</a>
<nav class="nav" aria-label="Invitation navigation"><a class="monogram" href="#main" aria-label="Prudence and Namataa — home">P &amp; N</a><div id="react-menu"></div><ul id="invitation-links"><li><a href="#events">Events</a></li><li><a href="#guest-help">Guest Help</a></li></ul></nav>
<main id="main">
<header class="hero">
<div class="say">
<p class="kicker">You Are Invited To:</p>
<h1>Prudence and Namataa’s</h1>
<p class="who">Wedding &amp; Luncheon</p>
<p class="when"><time datetime="2027-01-02T10:30:00+02:00">Saturday, 2 January 2027 · 10:30 AM</time><br>Lusaka, Zambia</p>
<p class="theme"><span class="swatches" aria-hidden="true"><i class="sage"></i><i class="white"></i><i class="black"></i></span><span><strong>Theme:</strong> Sage Green, White &amp; Black</span></p>
<div class="go" id="rsvp">
<?php if ($invite): ?>
<section class="rsvp" aria-label="Your RSVP">
<p><strong>Dear <?= e($invite['name']) ?>,</strong></p>
<p>Reserved for <?= (int)$invite['seats'] ?> <?= (int)$invite['seats']===1?'guest':'guests' ?>.</p>
<?php if($invite['attendance']!==null): ?><p class="saved" role="status">Response saved: <?= (int)$invite['attendance']===0?'Not attending':(int)$invite['attendance'].' attending' ?>.</p><?php endif; ?>
<?php if($rsvpOpen): ?>
<form method="post"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
<label for="attendance">Will you be attending?</label><div id="react-rsvp"></div>
<select id="attendance" name="attendance" required>
<option value="" disabled <?= $invite['attendance']===null?'selected':'' ?>>Select your response</option>
<?php for($n=(int)$invite['seats'];$n>=0;$n--): ?>
<option value="<?= $n ?>" <?= $invite['attendance']!==null&&(int)$invite['attendance']===$n?'selected':'' ?>><?= $n===0?'Unfortunately, cannot attend':($n===1?($invite['seats']==1?'I’ll be there':'One guest will attend'):$n.' guests will attend') ?></option>
<?php endfor; ?></select>
<button class="btn" type="submit"><?= $invite['attendance']===null?'Confirm attendance':'Update response' ?></button>
</form>
<?php else: ?><p>RSVP has closed. Please contact the organiser if your plans change.</p><?php endif; ?>
<?php if($deadlineAt!==false): ?><p class="deadline">RSVP deadline: <?= e((new DateTimeImmutable('@'.$deadlineAt))->setTimezone(new DateTimeZone('Africa/Lusaka'))->format('j F Y, g:i A')) ?> (Zambia time).</p><?php endif; ?>
<?php if((int)$invite['attendance']>0): ?>
<div class="calendar"><a class="btn secondary" href="?token=<?= e($token) ?>&amp;calendar=1">Add to calendar (.ics)</a><a class="link" href="https://calendar.google.com/calendar/render?action=TEMPLATE&amp;text=Prudence%20%26%20Namataa%20Wedding&amp;dates=20270102T083000Z/20270102T083000Z&amp;location=Obama%20Kingdom%20Hall%2C%20Lusaka" target="_blank" rel="noopener noreferrer">Google Calendar</a></div>
<?php endif; ?>
</section>
<?php else: ?>
<div class="rsvp"><p><strong>Confirm Your Attendance</strong></p><p>Please open your personalised invitation link to respond.</p><a class="link" href="#guest-help">Need help finding your invitation?</a></div>
<?php endif; ?>
<a class="btn secondary" href="#events">View wedding details</a>
</div>
</div>
<div class="pic"><picture><?php if(is_file(__DIR__.'/../img/couple.webp')): ?><source media="(max-width: 899px)" type="image/webp" srcset="/img/couple.webp"><?php endif; ?><img src="/img/couple.jpg" fetchpriority="high" decoding="async" width="960" height="975" alt="Prudence and Namataa smiling together on the beach"></picture></div>
</header>
<section class="note"><p>We’re getting married, and we would love to celebrate with you!</p></section>
<section class="count" aria-labelledby="ch"><h2 id="ch">The Wedding Starts In</h2>
<div class="clock" id="clock" role="timer" aria-live="off">
<div><b id="d">–</b><span>Days</span></div><div><b id="h">–</b><span>Hours</span></div><div><b id="m">–</b><span>Minutes</span></div><div><b id="s">–</b><span>Seconds</span></div>
</div><div id="react-clock"></div><noscript>Saturday, 2 January 2027 at 10:30 AM (Zambia time).</noscript></section>
<section id="events" aria-labelledby="events-heading"><h2 class="section-heading" id="events-heading">Our Wedding Celebration</h2>
<div class="programme" aria-label="Wedding day programme"><a href="#wedding-talk"><time datetime="2027-01-02T10:30:00+02:00">10:30 AM</time><span>Wedding Talk</span></a><a href="#photos"><strong><?= $photosTime!==''?e($photosTime):'Time TBC' ?></strong><span>Photo Session</span></a><a href="#luncheon"><strong><?= e($luncheonTime) ?></strong><span>Send-Off Luncheon</span></a></div>
<div class="day">
<article id="wedding-talk" class="stop"><picture><?php if(is_file(__DIR__.'/../img/hall.webp')): ?><source type="image/webp" srcset="/img/hall.webp"><?php endif; ?><img src="/img/hall.jpg" loading="lazy" decoding="async" width="800" height="863" alt="The Kingdom Hall: a brown building with a green roof and a flowering bush by the door"></picture>
<div><h3>Wedding Talk</h3><p class="venue">Obama Kingdom Hall of Jehovah’s Witnesses</p><p>Chelstone Obama, Lusaka, Zambia</p><p class="time">10:30 AM · Saturday, 2 January 2027</p><a class="link" target="_blank" rel="noopener noreferrer" href="https://maps.google.com/?q=-15.34517423712974%2C28.37476034626682">Get directions to Kingdom Hall</a></div></article>
<article id="photos" class="stop"><picture><?php if(is_file(__DIR__.'/../img/orchard.webp')): ?><source type="image/webp" srcset="/img/orchard.webp"><?php endif; ?><img src="/img/orchard.jpg" loading="lazy" decoding="async" width="800" height="1067" alt="A garden walkway under white pillars and dark beams strung with lights, lined with flower beds and lawn"></picture>
<div><h3>Photo Session</h3><p class="venue">The Orchard</p><p>Lusaka, Zambia</p><p class="time"><?= $photosTime!==''?e($photosTime):'Time to be confirmed' ?></p><a class="link" target="_blank" rel="noopener noreferrer" href="https://maps.google.com/?q=-15.346208%2C28.506278">Get directions to The Orchard</a></div></article>
<article id="luncheon" class="stop"><picture><?php if(is_file(__DIR__.'/../img/luncheon.webp')): ?><source type="image/webp" srcset="/img/luncheon.webp?v=<?= (int)filemtime(__DIR__.'/../img/luncheon.webp') ?>"><?php endif; ?><img src="/img/luncheon.jpg?v=<?= (int)filemtime(__DIR__.'/../img/luncheon.jpg') ?>" loading="lazy" decoding="async" width="800" height="600" alt="A reception hall under draped white fabric and chandeliers, with gold chairs at dark-clothed tables and tall flower centrepieces"></picture>
<div><h3>Send-Off Luncheon</h3><p class="venue">Glochi Events Centre 2</p><p>Lusaka, Zambia</p><p class="time"><?= $luncheonTime!==''?e($luncheonTime):'Starting time to be confirmed' ?></p><a class="link" target="_blank" rel="noopener noreferrer" href="https://maps.google.com/?q=-15.435674%2C28.338788">Get directions to Glochi Events Centre 2</a></div></article>
</div></section>
<section class="assistance" id="guest-help" aria-labelledby="help-heading"><h2 id="help-heading">Guest Assistance</h2>
<p>For help with your invitation or questions about the wedding, please contact our organiser, Br Siwale Godfrey.</p>
<?php if($whatsapp!==''): ?><a class="btn" href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer">WhatsApp the organiser</a><?php else: ?><p style="margin-top:10px">If you do not have the organiser’s contact details, reply to the person who sent your invitation.</p><?php endif; ?>
<details><summary>I have lost my invitation link. What should I do?</summary><p>Ask the organiser or the person who invited you to resend your personalised link. Please do not share someone else’s link.</p></details>
<details><summary>Can I change my response?</summary><p>Yes. Reopen your own invitation link to update your attendance before the RSVP deadline, if one is set. After it closes, contact the organiser.</p></details>
<details><summary>Where are the venues?</summary><p>Use the directions links in the <a href="#events">event details</a>. For questions about parking or dress code, please contact the organiser.</p></details>
</section></main>
<footer>Prudence &amp; Namataa · 2 January 2027 · Organiser: Br Siwale Godfrey</footer>
<script>
{
const $=i=>document.getElementById(i), start=Date.parse('2027-01-02T10:30:00+02:00');
const tick=()=>{
  if(document.documentElement.classList.contains('react-countdown')){clearInterval(timer);return}
  const t=Math.floor((start-Date.now())/1000);
  if(t<=0){$('clock').hidden=true;$('clock').style.display='none';$('ch').textContent='Saturday 2 January 2027: The Day Is Here';clearInterval(timer);return}
  $('d').textContent=Math.floor(t/86400);
  for(const [k,v] of [['h',t/3600%24],['m',t/60%60],['s',t%60]])$(k).textContent=String(Math.floor(v)).padStart(2,'0');
};
const timer=setInterval(tick,1000);tick();
}
</script>

<?php if(is_file(__DIR__."/assets/invitation.js")): ?><script defer src="/assets/invitation.js?v=<?= (int)filemtime(__DIR__.'/assets/invitation.js') ?>"></script><?php endif; ?>
</body>
</html>
