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
/* Colours come from the bow tie in the couple's photo: aubergine, vermilion, saffron, teal. */
:root{color-scheme:light;--plum:#2b0f2c;--red:#d2341a;--gold:#f6b62f;--teal:#0f6f74;--sand:#f7e3c8;--white:#fff;--ink:#241026;
--show:"Abril Fatface",Georgia,serif;--pad:clamp(20px,5vw,72px)}
*{box-sizing:border-box;min-width:0}
html{scroll-behavior:smooth}
body{margin:0;background:var(--plum);color:var(--ink);font:400 17px/1.55 "Albert Sans",system-ui,sans-serif;overflow-x:clip}
h1,h2,h3,p{margin:0}h1,h2,h3{font-family:var(--show);font-weight:400;line-height:1.05;text-wrap:balance}
img{display:block;width:100%;height:auto}
a{color:inherit}
:focus-visible{outline:3px solid var(--gold);outline-offset:3px}
.btn{display:inline-flex;align-items:center;justify-content:center;min-height:52px;padding:0 26px;border:0;border-radius:99px;background:var(--gold);color:var(--ink);font:700 17px/1.2 "Albert Sans",system-ui,sans-serif;text-decoration:none;cursor:pointer}
.btn:hover{background:#ffc94f}
.link{display:inline-flex;align-items:center;min-height:44px;font-weight:600;text-underline-offset:5px;text-decoration-thickness:2px}
@media (prefers-reduced-motion:reduce){html{scroll-behavior:auto}*,*::before,*::after{animation:none!important;transition:none!important}}
</style>
</head>
<body>

<style>
.hero{display:grid;background:var(--plum);color:var(--white)}
.hero .pic img{height:min(52svh,118vw);object-fit:cover;object-position:50% 0}
.hero .say{padding:26px var(--pad) 40px}
.hero h1{font-size:clamp(76px,22.5vw,176px);line-height:.94;margin-left:-.03em;padding-bottom:.1em;white-space:nowrap;width:max-content;padding-right:.06em;color:#fff;
color:var(--gold);}
@keyframes drift{to{background-position:60% 78%}}
.hero .who{font:400 clamp(26px,6.6vw,40px)/1.12 var(--show);color:var(--gold);margin-top:6px;text-wrap:balance}
.hero .when{font-size:clamp(17px,4.4vw,21px);margin-top:14px;line-height:1.45}
.hero .go{display:flex;flex-wrap:wrap;gap:8px 24px;align-items:center;margin-top:24px}
@media(min-width:600px) and (max-width:899px){.hero .pic img{height:50svh}.hero h1{font-size:17vw}}
@media(min-width:900px){
.hero{grid-template-columns:minmax(0,1.12fr) minmax(0,1fr);min-height:min(92svh,860px)}
.hero .pic{order:2;position:relative}.hero .pic img{position:absolute;inset:0;height:100%;object-position:50% 22%}
.hero .say{align-self:center;padding-block:56px}
.hero h1{font-size:clamp(116px,13vw,204px)}}
</style>
<style>.hero .say{order:0}.hero .pic{order:1}.hero h1{font-size:clamp(40px,10vw,96px)}.hero .go{margin-top:12px}.hero .say{padding-top:20px}.hero .pic img{height:auto;max-height:52svh;object-fit:cover}@media(min-width:900px){.hero .pic{order:0}.hero .say{order:1}}</style><header class="hero">

  <div class="say">
    <h1>You’re<br>invited</h1>
    <p class="who">Prudence &amp; Namataa’s wedding &amp; luncheon</p>
    <p class="when">Saturday 2 January 2027, 10:30<br>Lusaka, Zambia</p>
    <div class="go"><?php if ($invite): ?><div style="width:100%"><p>Dear <?= e($invite['name']) ?>,</p><p>Reserved for <?= (int)$invite['seats'] ?> guest(s).</p><?php if(!getenv("WEDDING_RSVP_DEADLINE") || time()<strtotime(getenv("WEDDING_RSVP_DEADLINE"))): ?><form method="post" style="margin-top:16px"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><?php for($n=(int)$invite['seats'];$n>=0;$n--): ?><button class="btn" name="attendance" value="<?= $n ?>"><?= $n===0?'Unfortunately, cannot attend':($n===1?($invite['seats']==1?'I’ll be there':'One of us will attend'):($n==2&&$invite['seats']==2?'We’ll both be there':$n.' guests will attend')) ?></button><?php endfor; ?><?php if($invite['attendance']!==null): ?><p role="status">Response saved: <?= (int)$invite['attendance'] ?> attending.</p><?php endif; ?></form><?php else: ?><p>RSVP has closed. Please contact the organiser.</p><?php endif; ?></div><?php if((int)$invite['attendance']>0): ?><a class="btn" href="?token=<?= e($token) ?>&amp;calendar=1">Add to calendar (.ics)</a><a class="link" href="https://calendar.google.com/calendar/render?action=TEMPLATE&amp;text=Prudence%20%26%20Namataa%20Wedding&amp;dates=20270102T083000Z/20270102T083000Z&amp;location=Ranchdale%20Kingdom%20Hall%2C%20Lusaka">Google Calendar</a><?php endif; ?><?php else: ?><p>Please open your personalised invitation link to respond.</p><?php endif; ?></div>
  </div>
  <div class="pic"><picture><?php if(is_file(__DIR__.'/../img/couple.webp')): ?><source type="image/webp" srcset="/img/couple.webp"><?php endif; ?><img src="/img/couple.jpg" loading="lazy" decoding="async" width="960" height="975" alt="Prudence and Namataa smiling together on the beach"></picture></div>
</header>

<style>.weave{display:block;width:100%;height:72px}</style>
<svg class="weave" aria-hidden="true">
  <defs><pattern id="w" width="72" height="72" patternUnits="userSpaceOnUse">
    <rect width="72" height="72" fill="#d2341a"/>
    <rect width="72" height="8" fill="#5b2a86"/><rect y="64" width="72" height="8" fill="#5b2a86"/>
    <rect y="8" width="72" height="4" fill="#f6b62f"/><rect y="60" width="72" height="4" fill="#f6b62f"/>
    <path d="M0 36 18 16 36 36 54 16 72 36 54 56 36 36 18 56Z" fill="#0f6f74"/>
    <path d="M9 36 18 26 27 36 18 46ZM45 36 54 26 63 36 54 46Z" fill="#f6b62f"/>
    <path d="M14 36h8M50 36h8" stroke="#2b0f2c" stroke-width="3"/>
    <path d="M30 12h12l-6 8ZM30 60h12l-6-8ZM-6 12H6l-6 8ZM-6 60H6l-6-8ZM66 12h12l-6 8ZM66 60h12l-6-8Z" fill="#fff"/>
  </pattern></defs><rect width="100%" height="72" fill="url(#w)"/>
</svg>

<style>
.note{background:var(--white);padding:clamp(56px,10vw,128px) var(--pad)}
.note p{font:400 clamp(36px,7.6vw,124px)/1.1 var(--show);text-wrap:balance}
</style>
<section class="note"><p>We’re getting married and we would like to celebrate with you 💖!</p></section>

<style>
.day{display:grid;background:var(--sand)}
.stop{display:flex;flex-direction:column}
.stop img{aspect-ratio:5/4;object-fit:cover}
.stop:first-child img{object-position:50% 45%}.stop:last-child img{object-position:50% 78%}
.stop div{flex:1;padding:30px var(--pad) 44px}
.stop:last-child div{background:var(--gold)}
.stop h2{font-size:clamp(36px,5vw,60px)}
.stop h3{font:700 20px/1.3 "Albert Sans",system-ui,sans-serif;margin-top:16px}
.stop .link{margin-top:10px}
@media(min-width:700px){.day{grid-template-columns:1fr 1fr}.stop img{aspect-ratio:1}}
@media(min-width:1100px){.stop img{aspect-ratio:6/5}}
</style>
<section class="day" aria-label="The two venues">
  <article class="stop">
    <picture><?php if(is_file(__DIR__.'/../img/hall.webp')): ?><source type="image/webp" srcset="/img/hall.webp"><?php endif; ?><img src="/img/hall.jpg" loading="lazy" decoding="async" width="742" height="800" alt="The Kingdom Hall: a brown building with a green roof and a flowering bush by the door"></picture>
    <div><h2>Wedding talk</h2>
      <h3>Lusaka Chelstone Obama, 10:30</h3>
      <p>Ranchdale Kingdom Hall of Jehovah’s Witnesses, Lusaka, Zambia</p>
      <a class="link" target="_blank" rel="noopener" href="https://maps.google.com/?q=-15.34517423712974%2C28.37476034626682">Open map to the Kingdom Hall</a></div>
  </article>
  <article class="stop">
    <picture><?php if(is_file(__DIR__.'/../img/luncheon.webp')): ?><source type="image/webp" srcset="/img/luncheon.webp"><?php endif; ?><img src="/img/luncheon.jpg" loading="lazy" decoding="async" width="742" height="930" alt="Long white tables dressed with white roses, gold chairs and draped curtains"></picture>
    <div><h2>Send-off luncheon</h2>
      <h3>Glochi Events Centre</h3>
      <p>Chalala, Lusaka, Zambia</p>
      <a class="link" target="_blank" rel="noopener" href="https://maps.google.com/?q=-15.4568283%2C28.3655139">Open map to Glochi Events Centre</a></div>
  </article>
</section>

<style>
.count{background:var(--red);color:var(--white);padding:clamp(56px,8vw,104px) var(--pad)}
.count h2{font-size:clamp(34px,5.2vw,64px)}
.clock{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:clamp(8px,3vw,40px);margin-top:clamp(24px,4vw,44px)}
.clock b{display:block;font:400 clamp(58px,15.5vw,208px)/1 var(--show);font-variant-numeric:tabular-nums;margin-left:-.02em}
.clock span{font-size:clamp(15px,2vw,20px);font-weight:600}
</style>
<section class="count">
  <h2 id="ch">The wedding starts in</h2>
  <div class="clock" id="clock" role="timer" aria-live="off">
    <div><b id="d">–</b><span>days</span></div><div><b id="h">–</b><span>hours</span></div>
    <div><b id="m">–</b><span>minutes</span></div><div><b id="s">–</b><span>seconds</span></div>
  </div>
</section>

<style>.hero form{display:grid;gap:10px;max-width:440px}.hero form .btn{width:100%;white-space:normal}.hero form .btn:last-of-type{background:transparent;color:white;border:1px solid #fff}footer{color:white;padding:24px var(--pad)}</style>

<footer>Organiser: Br Siwale Godfrey. Prudence &amp; Namataa’s wedding &amp; luncheon, 2 January 2027.</footer>

<script>
{
const $=i=>document.getElementById(i), start=Date.parse('2027-01-02T10:30:00+02:00');
const tick=()=>{
  const t=Math.floor((start-Date.now())/1000);
  if(t<=0){$('clock').hidden=true;$('clock').style.display='none';$('ch').textContent='Saturday 2 January 2027: the day is here';clearInterval(timer);return}
  $('d').textContent=Math.floor(t/86400);
  for(const [k,v] of [['h',t/3600%24],['m',t/60%60],['s',t%60]])$(k).textContent=String(Math.floor(v)).padStart(2,'0');
};
const timer=setInterval(tick,1000);tick();
}
</script>

</body>
</html>
