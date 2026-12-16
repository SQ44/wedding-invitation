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
  echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Wedding//Invitation//EN\r\nBEGIN:VEVENT\r\nUID:wedding-20270102@prudence.namataa.xyz\r\nDTSTAMP:".gmdate('Ymd\\THis\\Z')."\r\nDTSTART:20270102T083000Z\r\nSUMMARY:Prudence & Namataa Wedding\r\nLOCATION:Ranchdale Kingdom Hall\\, Lusaka\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";exit;
 }
}
$deadlineRaw=getenv('WEDDING_RSVP_DEADLINE');
$deadlineAt=$deadlineRaw ? strtotime($deadlineRaw) : false;
$rsvpOpen=!$deadlineRaw || ($deadlineAt!==false && time()<$deadlineAt);
$luncheonTime=trim((string)getenv('WEDDING_LUNCHEON_TIME')) ?: '12:30 PM';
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
<title>Prudence &amp; Namataa's Wedding & Luncheon</title>
<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<style>
:root{color-scheme:light;--green:#dceccf;--sage:#a8c992;--soft:#f3f7ef;--forest:#294330;--white:#fff;--ink:#171b17;--line:#c3d3bb;--show:Georgia,serif;--pad:clamp(20px,5vw,72px)}
*{box-sizing:border-box;min-width:0}html{scroll-behavior:smooth;scroll-padding-top:16px}body{margin:0;background:var(--white);color:var(--ink);font:400 17px/1.55 system-ui,sans-serif}
h1,h2,h3,p{margin:0}h1,h2,h3{font-family:var(--show);font-weight:400;line-height:1.12;text-wrap:balance}img{display:block;width:100%;height:auto}a{color:inherit}
:focus-visible{outline:3px solid var(--forest);outline-offset:4px}.skip{position:absolute;left:12px;top:-100px;background:white;color:var(--ink);padding:12px;z-index:3}.skip:focus{top:12px}
.btn{display:inline-flex;align-items:center;justify-content:center;min-height:48px;padding:12px 22px;border:1px solid transparent;border-radius:6px;background:var(--ink);color:var(--white);font:700 16px/1.3 system-ui,sans-serif;text-decoration:none;text-align:center;cursor:pointer;white-space:normal}.btn:hover{background:var(--forest)}.btn.secondary{background:transparent;border-color:currentColor;color:inherit}.btn.secondary:hover{background:var(--soft)}
.link{display:inline-flex;align-items:center;min-height:44px;font-weight:650;text-underline-offset:4px;text-decoration-thickness:2px}
.nav{display:flex;align-items:center;justify-content:space-between;gap:8px 24px;flex-wrap:wrap;padding:12px var(--pad);background:var(--white);color:var(--ink);border-bottom:1px solid var(--line)}.monogram{font:400 26px/1 var(--show);color:var(--forest);text-decoration:none}.nav ul{display:flex;flex-wrap:wrap;gap:4px clamp(10px,3vw,32px);margin:0;padding:0;list-style:none}.nav li a{display:flex;align-items:center;min-height:44px;text-decoration:none;font-size:15px}.nav li a:hover{text-decoration:underline}
.hero{display:grid;align-items:center;background:var(--green);color:var(--ink);grid-template-columns:minmax(0,1fr);max-width:1440px;margin:0 auto;border-bottom:1px solid var(--line)}
.hero .pic{order:1;width:100%;max-width:540px;margin:0 auto;padding:0 var(--pad) 28px}.hero picture{display:block}.hero .pic img{width:100%;height:auto;object-fit:contain;border-radius:8px;border:4px solid var(--white);box-shadow:0 0 0 1px var(--sage)}
.hero .say{order:0;align-self:center;padding:clamp(28px,5vw,64px) var(--pad)}
.hero .kicker{color:var(--forest);text-transform:uppercase;letter-spacing:.15em;font-weight:650;font-size:13px;margin-bottom:14px}
.hero h1{font-size:clamp(42px,8vw,88px);color:var(--ink);margin-bottom:10px;line-height:1.04;overflow-wrap:anywhere}
.hero .who{font-family:var(--show);font-size:clamp(24px,4vw,34px);line-height:1.2}.hero .when{font-size:clamp(16px,2vw,20px);margin-top:18px}.hero .go{display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin-top:22px}.hero .go .link{color:var(--forest)}
@media(min-width:900px){.hero{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:clamp(28px,4vw,60px);padding:clamp(28px,4vw,60px) var(--pad)}.hero .pic{order:0;max-width:600px;padding:0}.hero .say{order:1;padding:20px 0}.hero h1{font-size:clamp(48px,5vw,80px)}}
.note{background:var(--white);padding:clamp(30px,5vw,72px) var(--pad);text-align:center}.note p{font:400 clamp(25px,4vw,46px)/1.2 var(--show);max-width:930px;margin:auto}
.section-heading{background:var(--soft);padding:32px var(--pad) 18px;font-size:clamp(32px,4vw,48px);text-align:center}
.day{display:grid;background:var(--soft)}.stop{display:flex;flex-direction:column}.stop picture{display:block}.stop img{aspect-ratio:16/10;object-fit:cover}.stop:first-child img{object-position:50% 45%}.stop:last-child img{object-position:50% 78%}
.stop div{flex:1;padding:26px var(--pad) 30px}.stop:first-child div{background:var(--soft)}.stop:last-child div{background:var(--green)}.stop h3{font-size:clamp(29px,3.4vw,42px)}.stop .venue{font-weight:700;font-size:19px;margin-top:12px}.stop .time{margin:8px 0 2px;font-weight:600}.stop .link{margin-top:10px}
@media(min-width:700px){.day{grid-template-columns:1fr 1fr}.stop img{aspect-ratio:16/10}}
.count{background:var(--ink);color:var(--white);text-align:center;padding:clamp(24px,4vw,48px) var(--pad)}.count h2{font-size:clamp(25px,3.4vw,40px)}.clock{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;max-width:700px;margin:22px auto 0}.clock b{display:block;color:var(--green);font:400 clamp(29px,8vw,66px)/1 var(--show);font-variant-numeric:tabular-nums}.clock span{font-size:clamp(12px,2vw,16px);font-weight:600}.clock[hidden]{display:none}
.assistance{background:white;padding:clamp(28px,5vw,64px) var(--pad)}.assistance h2{font-size:clamp(30px,4vw,44px);margin-bottom:14px}.assistance p{max-width:65ch}.assistance .btn{margin-top:16px}.assistance details{border-top:1px solid var(--line);padding:14px 0;max-width:840px}.assistance details:first-of-type{margin-top:24px}.assistance summary{cursor:pointer;font-weight:650;min-height:30px}.assistance details p{padding-top:8px}
.rsvp{padding:18px;border:1px solid var(--line);border-radius:8px;width:100%;max-width:580px;background:var(--white)}.rsvp p+p{margin-top:4px}.rsvp form{display:grid;gap:10px;margin-top:16px}.rsvp label{font-weight:650}.rsvp select{font:inherit;border:1px solid var(--line);border-radius:6px;padding:11px;color:var(--ink);background:#fff;width:100%;min-height:48px}.rsvp .saved{margin-top:12px;padding:10px 12px;background:#e5f4e5;color:#20492a;border-radius:6px;font-weight:600}.rsvp .calendar{display:flex;flex-wrap:wrap;gap:8px 16px;margin-top:14px}.rsvp .deadline{font-size:14px;margin-top:10px}
footer{background:var(--ink);color:var(--white);padding:22px var(--pad);font-size:14px}
@media(max-width:360px){.nav{gap:4px 10px}.nav ul{gap:6px}.nav li a{font-size:13px}.hero .go .btn{width:100%}.clock span{font-size:11px}}
@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}*,*::before,*::after{animation:none!important;transition:none!important}}

/* Refined invitation layout; native PHP markup remains usable without JavaScript. */
:root{--green:#e1edda;--soft:#f4f8f1;--forest:#294330;--line:#c9d8c2}
body{background:var(--soft)}
.nav{position:sticky;top:0;z-index:10;padding-block:8px;background:#fffffff5;backdrop-filter:blur(15px)}
.monogram{font-size:28px;letter-spacing:.06em}
#react-menu{display:none}.menu-toggle{display:inline-flex;align-items:center;gap:8px;background:transparent;border:1px solid var(--line);border-radius:8px;padding:10px 14px;font:600 15px/1.2 system-ui;color:var(--ink);cursor:pointer}
.hero{border:0;max-width:1440px;position:relative;isolation:isolate;background:radial-gradient(ellipse at 90% 0%,#f9fcf6 0%,transparent 62%),var(--green);border-radius:0 0 36px 36px}
.hero .pic img{border:8px solid #fff;box-shadow:0 16px 42px #243f2920;border-radius:18px}
.hero .kicker{font-size:13px;letter-spacing:.2em}
.hero h1{font-size:clamp(44px,7vw,96px);letter-spacing:-.035em}
.hero .who{font-size:clamp(24px,4vw,36px)}
.hero .when{margin-top:24px;font-weight:500}
.hero .say{animation:welcome-in .6s ease-out both}.hero .pic{animation:welcome-in .75s ease-out both}
@keyframes welcome-in{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}
.btn{border-radius:50px;padding-inline:22px;transition:background .18s,transform .18s}.btn:hover{transform:translateY(-2px)}.btn:disabled{opacity:.5;cursor:not-allowed;transform:none}
.rsvp{background:#ffffffdf;border:1px solid #fff;border-radius:18px;padding:20px;box-shadow:0 10px 32px #263e2910}
.rsvp .saved{border-left:3px solid var(--forest);animation:welcome-in .45s ease-out}
.rsvp-choices{border:0;padding:0;margin:0}.rsvp-choices legend{font-weight:650;margin-bottom:12px}
.choice-grid{display:grid;gap:8px}.choice{display:flex;gap:10px;align-items:center;min-height:48px;padding:10px 12px;border:1px solid var(--line);border-radius:10px;cursor:pointer;background:white}
.choice.selected{background:var(--green);border-color:var(--forest)}.choice input{accent-color:var(--forest);width:18px;height:18px;flex-shrink:0}.choice-indicator{margin-left:auto;font-weight:700;color:var(--forest)}
.selection-note{font-size:14px;margin-top:8px;color:var(--forest)}
.note{background:transparent;padding-block:clamp(38px,6vw,84px)}
.note p{font-size:clamp(28px,4.4vw,52px);max-width:780px}
.count{max-width:1120px;margin:0 auto 40px;border-radius:24px;padding-block:clamp(26px,4vw,48px)}
.clock{max-width:660px;gap:clamp(8px,2vw,20px)}
.clock>div{border:1px solid #ffffff28;border-radius:12px;padding:16px 5px;background:#ffffff08}
.clock b{font-size:clamp(30px,7vw,62px);line-height:1.12}.clock span{font-size:clamp(12px,2vw,15px)}
.count-today{margin-top:12px;color:var(--green)}
.section-heading{background:transparent;padding:32px var(--pad) 18px}
.programme{margin:0 auto 24px;max-width:1050px;padding:0 var(--pad);display:grid;grid-template-columns:1fr 1fr;gap:12px}
.programme a{display:flex;align-items:center;gap:12px;text-decoration:none;padding:15px;border:1px solid var(--line);border-radius:12px;background:white;font-size:15px}
.programme a:hover{background:var(--green)}.programme time{font-weight:700;color:var(--forest);white-space:nowrap}
.day{background:transparent;max-width:1180px;margin:auto;padding:0 var(--pad) 44px;gap:24px}
.stop{border:1px solid var(--line);border-radius:20px;overflow:hidden;background:white;box-shadow:0 10px 30px #2033240b}
.stop img{aspect-ratio:16/10}.stop div{padding:24px}.stop:first-child div,.stop:last-child div{background:white}
.stop .time{color:var(--forest);font-size:15px}.stop .link{color:var(--forest)}
.assistance{border-radius:24px 24px 0 0;max-width:1180px;margin:auto}.assistance details summary{padding-block:5px}
footer{text-align:center}
html{scroll-padding-top:88px}
@media(min-width:900px){.hero .pic img{max-width:600px}.hero .say{padding-top:12px;padding-bottom:12px}}
@media(max-width:699px){.nav{position:sticky;top:0}.nav.menu-ready #react-menu{display:block;margin-left:auto}.nav.menu-ready ul{width:100%;flex-direction:column;gap:0}.nav.menu-ready[data-menu-open="false"] ul{display:none}.nav.menu-ready ul a{border-top:1px solid var(--line)}.hero{border-radius:0 0 24px 24px}.hero .say{padding-top:36px}.hero .pic{max-width:440px}.count{margin-left:16px;margin-right:16px}.programme{grid-template-columns:1fr}.day{gap:16px}.rsvp{padding:16px}.clock>div{padding:10px 2px}.clock span{font-size:11px}}
@media(prefers-reduced-motion:reduce){.hero .say,.hero .pic,.rsvp .saved{animation:none}.btn{transition:none}.btn:hover{transform:none}}

</style>
</head>
<body>
<a class="skip" href="#main">Skip to invitation</a>
<nav class="nav" aria-label="Invitation navigation"><a class="monogram" href="#main" aria-label="Prudence and Namataa — home">P &amp; N</a><div id="react-menu"></div><ul id="invitation-links"><li><a href="#events">Events</a></li><li><a href="#rsvp">RSVP</a></li><li><a href="#guest-help">Guest help</a></li></ul></nav>
<main id="main">
<header class="hero">
<div class="say">
<p class="kicker">You’re invited</p>
<h1>Prudence &amp; Namataa</h1>
<p class="who">Wedding &amp; luncheon</p>
<p class="when"><time datetime="2027-01-02T10:30:00+02:00">Saturday, 2 January 2027 · 10:30 AM</time><br>Lusaka, Zambia</p>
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
<div class="calendar"><a class="btn secondary" href="?token=<?= e($token) ?>&amp;calendar=1">Add to calendar (.ics)</a><a class="link" href="https://calendar.google.com/calendar/render?action=TEMPLATE&amp;text=Prudence%20%26%20Namataa%20Wedding&amp;dates=20270102T083000Z/20270102T083000Z&amp;location=Ranchdale%20Kingdom%20Hall%2C%20Lusaka" target="_blank" rel="noopener noreferrer">Google Calendar</a></div>
<?php endif; ?>
</section>
<?php else: ?>
<div class="rsvp"><p><strong>Confirm your attendance</strong></p><p>Please open your personalised invitation link to respond.</p><a class="link" href="#guest-help">Need help finding your invitation?</a></div>
<?php endif; ?>
<a class="btn secondary" href="#events">View wedding details</a>
</div>
</div>
<div class="pic"><picture><?php if(is_file(__DIR__.'/../img/couple.webp')): ?><source media="(max-width: 899px)" type="image/webp" srcset="/img/couple.webp"><?php endif; ?><img src="/img/couple.jpg" fetchpriority="high" decoding="async" width="960" height="975" alt="Prudence and Namataa smiling together on the beach"></picture></div>
</header>
<section class="note"><p>We’re getting married, and we would love to celebrate with you!</p></section>
<section class="count" aria-labelledby="ch"><h2 id="ch">The wedding starts in</h2>
<div class="clock" id="clock" role="timer" aria-live="off">
<div><b id="d">–</b><span>Days</span></div><div><b id="h">–</b><span>Hours</span></div><div><b id="m">–</b><span>Minutes</span></div><div><b id="s">–</b><span>Seconds</span></div>
</div><div id="react-clock"></div><noscript>Saturday, 2 January 2027 at 10:30 AM (Zambia time).</noscript></section>
<section id="events" aria-labelledby="events-heading"><h2 class="section-heading" id="events-heading">Our wedding celebration</h2>
<div class="programme" aria-label="Wedding day programme"><a href="#wedding-talk"><time datetime="2027-01-02T10:30:00+02:00">10:30 AM</time><span>Wedding talk</span></a><a href="#luncheon"><strong><?= e($luncheonTime) ?></strong><span>Send-off luncheon</span></a></div>
<div class="day">
<article id="wedding-talk" class="stop"><picture><?php if(is_file(__DIR__.'/../img/hall.webp')): ?><source type="image/webp" srcset="/img/hall.webp"><?php endif; ?><img src="/img/hall.jpg" loading="lazy" decoding="async" width="800" height="863" alt="The Kingdom Hall: a brown building with a green roof and a flowering bush by the door"></picture>
<div><h3>Wedding talk</h3><p class="venue">Ranchdale Kingdom Hall of Jehovah’s Witnesses</p><p>Chelstone Obama, Lusaka, Zambia</p><p class="time">10:30 AM · Saturday, 2 January 2027</p><a class="link" target="_blank" rel="noopener noreferrer" href="https://maps.google.com/?q=-15.34517423712974%2C28.37476034626682">Get directions to Kingdom Hall</a></div></article>
<article id="luncheon" class="stop"><picture><?php if(is_file(__DIR__.'/../img/luncheon.webp')): ?><source type="image/webp" srcset="/img/luncheon.webp"><?php endif; ?><img src="/img/luncheon.jpg" loading="lazy" decoding="async" width="800" height="1003" alt="Long white tables dressed with white roses, gold chairs and draped curtains"></picture>
<div><h3>Send-off luncheon</h3><p class="venue">Glochi Events Centre</p><p>Chalala, Lusaka, Zambia</p><p class="time"><?= $luncheonTime!==''?e($luncheonTime):'Starting time to be confirmed' ?></p><a class="link" target="_blank" rel="noopener noreferrer" href="https://maps.google.com/?q=-15.4568283%2C28.3655139">Get directions to Glochi Events Centre</a></div></article>
</div></section>
<section class="assistance" id="guest-help" aria-labelledby="help-heading"><h2 id="help-heading">Guest assistance</h2>
<p>For help with your invitation or questions about the wedding, please contact our organiser, Br Siwale Godfrey.</p>
<?php if($whatsapp!==''): ?><a class="btn" href="<?= e($whatsapp) ?>" target="_blank" rel="noopener noreferrer">WhatsApp the organiser</a><?php else: ?><p style="margin-top:10px">If you do not have the organiser’s contact details, reply to the person who sent your invitation.</p><?php endif; ?>
<details><summary>How do I RSVP?</summary><p>Open your personalised invitation link, select the number of invited guests attending (or decline), and save your response. Your saved response will be shown on the invitation.</p></details>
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
  if(t<=0){$('clock').hidden=true;$('clock').style.display='none';$('ch').textContent='Saturday 2 January 2027: the day is here';clearInterval(timer);return}
  $('d').textContent=Math.floor(t/86400);
  for(const [k,v] of [['h',t/3600%24],['m',t/60%60],['s',t%60]])$(k).textContent=String(Math.floor(v)).padStart(2,'0');
};
const timer=setInterval(tick,1000);tick();
}
</script>

<?php if(is_file(__DIR__."/assets/invitation.js")): ?><script defer src="/assets/invitation.js?v=<?= (int)filemtime(__DIR__.'/assets/invitation.js') ?>"></script><?php endif; ?>
</body>
</html>
