<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
$hash=getenv('WEDDING_ADMIN_HASH');
if(!$hash){http_response_code(503);exit('Administrator not configured');}
// Databases created before invitations could be marked as sent lack this column.
if(!in_array('sent_at',db()->query('PRAGMA table_info(invitations)')->fetchAll(PDO::FETCH_COLUMN,1),true))db()->exec('ALTER TABLE invitations ADD COLUMN sent_at TEXT');
$error='';$anchor='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 check_csrf();
 $action=$_POST['action']??'';
 if($action==='login'){
  $password=$_POST['password']??'';
  $username=is_string($_POST['username']??null)?strtolower(trim($_POST['username'])):'';
  // Personal logins live in the admins table; "admin" keeps using the shared WEDDING_ADMIN_HASH.
  $q=db()->prepare('SELECT password_hash FROM admins WHERE username=?');$q->execute([$username]);$userHash=$username==='admin'?$hash:$q->fetchColumn();
  // Always verify against some hash so unknown usernames take as long as known ones.
  if(is_string($password)&&strlen($password)<=1024&&password_verify($password,$userHash?:$hash)&&$userHash){
   session_regenerate_id(true);$_SESSION['admin']=true;unset($_SESSION['csrf']);
  }else{usleep(500000);$error='Incorrect username or password';}
 }elseif(!empty($_SESSION['admin'])){
  if($action==='logout'){$_SESSION=[];session_destroy();header('Location: /admin.php',true,303);exit;}
  if($action==='create'){
   $name=trim((string)($_POST['name']??''));$seats=filter_var($_POST['seats']??null,FILTER_VALIDATE_INT);
   if($name===''||strlen($name)>200||$seats===false||$seats<1||$seats>20){$error='Enter a name and 1–20 seats.';}
   else{db()->prepare('INSERT INTO invitations(name,seats,token) VALUES(?,?,?)')->execute([$name,$seats,bin2hex(random_bytes(24))]);}
  }
  if($action==='bulk'){
   // One name per line; list numbering such as "12." or "3)" is dropped, blank lines are ignored.
   $seats=filter_var($_POST['seats']??null,FILTER_VALIDATE_INT);$names=[];$bad=[];
   foreach(preg_split('/\R/u',(string)($_POST['names']??''))?:[] as $line){
    $n=trim((string)preg_replace(['/^\s*\d+\s*[.)]?\s*/u','/\s+/u'],['',' '],$line));
    if($n==='')continue;
    if(!mb_check_encoding($n,'UTF-8')||strlen($n)>200)$bad[]=$n;else $names[]=$n;
   }
   if($seats===false||$seats<1||$seats>20)$error='Choose 1–20 guests per invitation.';
   elseif(!$names)$error='Paste at least one name, one per line.';
   elseif(count($names)>300)$error='Add at most 300 names at a time.';
   elseif($bad)$error='These lines are too long: '.implode(', ',array_map(fn($b)=>mb_strimwidth($b,0,40,'…'),$bad));
   else{
    // Skip names already invited (and repeats within the paste) so pasting twice is harmless.
    $seen=[];foreach(db()->query('SELECT name FROM invitations WHERE revoked=0')->fetchAll(PDO::FETCH_COLUMN) as $x)$seen[mb_strtolower($x)]=true;
    $d=db();$d->beginTransaction();$add=$d->prepare('INSERT INTO invitations(name,seats,token) VALUES(?,?,?)');$created=0;$skipped=[];
    try{foreach($names as $n){$k=mb_strtolower($n);if(isset($seen[$k])){$skipped[]=$n;continue;}$seen[$k]=true;$add->execute([$n,$seats,bin2hex(random_bytes(24))]);$created++;}$d->commit();
     $_SESSION['notice']='Created '.$created.' '.($created===1?'invitation':'invitations').'.'.($skipped?' Skipped '.count($skipped).' already on the list: '.implode(', ',$skipped).'.':'');
    }catch(Throwable $ex){$d->rollBack();$error='Unable to create the invitations. Nothing was saved.';}
   }
  }
  if($action==='edit'){
   $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT);$name=trim((string)preg_replace('/\s+/u',' ',(string)($_POST['name']??'')));$seats=filter_var($_POST['seats']??null,FILTER_VALIDATE_INT);
   $q=db()->prepare('SELECT name,attendance FROM invitations WHERE id=? AND revoked=0');$q->execute([$id]);$r=$q->fetch();
   if(!$r)$error='Invitation not found.';
   elseif($name===''||strlen($name)>200||!mb_check_encoding($name,'UTF-8')||$seats===false||$seats<1||$seats>20)$error='Enter a name and 1–20 seats.';
   elseif($r['attendance']!==null&&(int)$r['attendance']>$seats)$error=$r['name'].': '.(int)$r['attendance'].' guests have already confirmed. Lower the attendance first, then reduce the seats.';
   else{db()->prepare('UPDATE invitations SET name=?,seats=? WHERE id=? AND revoked=0')->execute([$name,$seats,$id]);$_SESSION['saved']=[(int)$id,'Name and seats saved.'];$anchor='#inv-'.(int)$id;}
  }
  if($action==='response'){
   $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT);$raw=$_POST['attendance']??null;
   $n=$raw==='pending'?null:filter_var($raw,FILTER_VALIDATE_INT);
   $d=db();$d->beginTransaction();
   try{$q=$d->prepare('SELECT seats,attendance FROM invitations WHERE id=? AND revoked=0');$q->execute([$id]);$r=$q->fetch();
   if(!$r||$n===false||($n!==null&&($n<0||$n>$r['seats'])))throw new RuntimeException('Invalid response');
   if($r['attendance']!==$n){$d->prepare('UPDATE invitations SET attendance=?,responded_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$n,$id]);if($n!==null)$d->prepare('INSERT INTO responses(invitation_id,attendance) VALUES(?,?)')->execute([$id,$n]);}
   $d->commit();$_SESSION['saved']=[(int)$id,'Attendance saved.'];$anchor='#inv-'.(int)$id;}catch(Throwable $ex){$d->rollBack();$error='Unable to update response';}
  }
  if($action==='sent'){
   // Keeps the first sent time when marked again; the page script posts this when "Send on WhatsApp" is clicked.
   $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT);$on=($_POST['sent']??'')==='1';
   $q=db()->prepare('UPDATE invitations SET sent_at=CASE WHEN ? THEN COALESCE(sent_at,CURRENT_TIMESTAMP) ELSE NULL END WHERE id=? AND revoked=0');$q->execute([$on?1:0,$id]);
   if(($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='fetch'){http_response_code($q->rowCount()?204:404);exit;}
   if($q->rowCount()){$_SESSION['saved']=[(int)$id,$on?'Marked as sent.':'Marked as not sent.'];$anchor='#inv-'.(int)$id;}else $error='Invitation not found.';
  }
  if($action==='revoke'){$q=db()->prepare('UPDATE invitations SET revoked=1 WHERE id=? AND revoked=0');$q->execute([(int)($_POST['id']??0)]);if($q->rowCount())$_SESSION['notice']='Invitation revoked. Its link no longer works.';}
 }
 if(!$error){header('Location: /admin.php'.$anchor,true,303);exit;}
}
$logged=!empty($_SESSION['admin']);
$notice=$logged?($_SESSION['notice']??''):'';$saved=$logged&&is_array($_SESSION['saved']??null)?$_SESSION['saved']:null;unset($_SESSION['notice'],$_SESSION['saved']);
$rows=$logged?db()->query('SELECT * FROM invitations ORDER BY revoked, id')->fetchAll():[];
if($logged && isset($_GET['export'])){
 header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="wedding-guests.csv"');
 $out=fopen('php://output','w');fputcsv($out,['Invitation','Seats','Attending','Status','Responded at','Sent at'],',','"','');
 foreach($rows as $r){$name=$r['name'];if(preg_match('/^[\\s]*[=+@-]/u',$name))$name="'".$name;fputcsv($out,[$name,$r['seats'],$r['attendance'],$r['revoked']?'Revoked':($r['attendance']===null?'Pending':'Responded'),$r['responded_at'],$r['sent_at']],',','"','');}exit;
}
$invited=$confirmed=$pending=$declined=0;
foreach($rows as $r){if($r['revoked'])continue;$invited+=(int)$r['seats'];if($r['attendance']===null)$pending+=(int)$r['seats'];else{$confirmed+=(int)$r['attendance'];$declined+=(int)$r['seats']-(int)$r['attendance'];}}
$active=count(array_filter($rows,fn($r)=>!$r['revoked']));
$sentCount=count(array_filter($rows,fn($r)=>!$r['revoked']&&$r['sent_at']!==null));
$sentWhen=fn(string $utc)=>(new DateTimeImmutable($utc,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Africa/Lusaka'))->format('j M, H:i');
$state=fn($r)=>$r['revoked']?'revoked':($r['attendance']===null?'pending':((int)$r['attendance']===0?'declined':'confirmed'));
$status=fn($r)=>match($state($r)){'revoked'=>'Revoked','pending'=>'Awaiting reply','declined'=>'Not attending',default=>(int)$r['attendance'].' of '.(int)$r['seats'].' attending'};
$seatOptions=function(int $current):string{$o='';for($i=1;$i<=20;$i++)$o.='<option'.($i===$current?' selected':'').'>'.$i.'</option>';return $o;};
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Wedding guest management</title><link rel="stylesheet" href="/assets/admin.css?v=<?= (int)filemtime(__DIR__.'/assets/admin.css') ?>"></head><body><main>
<header><h1>Wedding guests</h1><?php if($logged):?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><button class="secondary" name="action" value="logout">Sign out</button></form><?php endif;?></header>
<?php if($error):?><p class="error" role="alert"><?=e($error)?></p><?php endif;?>
<?php if($notice):?><p class="notice" role="status"><?=e($notice)?></p><?php endif;?>
<?php if(!$logged):?>
<section><h2>Administrator sign in</h2><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label for="username">Username</label><input id="username" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="50" required><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required><button name="action" value="login">Sign in</button></form></section>
<?php else:?>
<div class="stats"><?php foreach(['Invited'=>$invited,'Confirmed'=>$confirmed,'Awaiting response'=>$pending,'Not attending'=>$declined] as $label=>$count):?><article><?=e($label)?><strong><?=$count?></strong></article><?php endforeach;?></div>
<section class="add"><h2>Add guests</h2>
<details class="panel"<?=$active?'':' open'?>><summary>Add many guests at once</summary><p class="muted">Paste one name per line. Each name gets its own invitation link. Numbers at the start of a line are removed, and names already on the list are skipped.</p><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label for="bulk-names">Names</label><textarea id="bulk-names" name="names" rows="10" placeholder="Mr Mubita Namataa Snr&#10;Mrs Namataa Snr&#10;Mr Mubita Namataa Jr" required></textarea><label for="bulk-seats">Guests per invitation</label><select id="bulk-seats" name="seats"><?=$seatOptions(1)?></select><br><button name="action" value="bulk">Create invitations</button></form></details>
<details class="panel"><summary>Add one guest</summary><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label for="name">Invitation name</label><input id="name" name="name" maxlength="200" placeholder="e.g. Mr &amp; Mrs Banda" required><label for="seats">Number of guests</label><select id="seats" name="seats"><?=$seatOptions(1)?></select><br><button name="action" value="create">Create invitation</button></form></details>
</section>
<div id="admin-enhancements" data-invited="<?=$invited?>" data-confirmed="<?=$confirmed?>" data-pending="<?=$pending?>" data-declined="<?=$declined?>"></div>
<div class="list-head"><h2>Invitations <span class="muted">(<?=$active?> active · <?=$sentCount?> sent · <?=$active-$sentCount?> not sent yet)</span></h2><a class="button secondary" href="?export=1">Download guest list (CSV)</a></div>
<?php if(!$rows):?><p class="empty">No invitations yet. Paste your guest list under <strong>Add many guests at once</strong> to create them.</p><?php endif;?>
<div class="cards">
<?php foreach($rows as $r): $id=(int)$r['id'];$url='https://prudence.namataa.xyz/?token='.$r['token'];?>
<article id="inv-<?=$id?>" class="card state-<?=$state($r)?>" data-invitation data-state="<?=$state($r)?>" data-sent="<?=$r['revoked']?'':($r['sent_at']!==null?'1':'0')?>">
<div class="card-head"><h3><?=e($r['name'])?></h3><span class="pill"><?=e($status($r))?></span></div>
<p class="muted seats"><?=(int)$r['seats']?> <?=(int)$r['seats']===1?'seat':'seats'?><?php if(!$r['revoked']):?> · <span class="sent-badge<?=$r['sent_at']!==null?' is-sent':''?>" data-sent-badge><?=$r['sent_at']!==null?'✓ Sent '.e($sentWhen($r['sent_at'])):'Not sent yet'?></span><?php endif;?></p>
<?php if($saved&&$saved[0]===$id):?><p class="notice" role="status"><?=e($saved[1])?></p><?php endif;?>
<?php if(!$r['revoked']):?>
<div class="row actions"><a class="button" href="<?=e('https://wa.me/?text='.rawurlencode('Dear '.$r['name'].', you are invited to our wedding! '.$url))?>" target="_blank" rel="noopener noreferrer" data-whatsapp>Send on WhatsApp</a><button type="button" class="secondary" data-copy="<?=e($url)?>">Copy link</button><form method="post" class="sent-form"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="sent" value="<?=$r['sent_at']!==null?'0':'1'?>"><button class="secondary" name="action" value="sent"><?=$r['sent_at']!==null?'Mark as not sent':'Mark as sent'?></button></form><a href="<?=e($url)?>" target="_blank" rel="noopener noreferrer">Preview</a></div>
<details class="more"><summary>Manage</summary>
<form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=$id?>"><label for="att-<?=$id?>">Attendance</label><select id="att-<?=$id?>" name="attendance"><option value="pending" <?=$r['attendance']===null?'selected':''?>>Awaiting reply</option><?php for($n=0;$n<=$r['seats'];$n++):?><option value="<?=$n?>" <?=$r['attendance']!==null&&(int)$r['attendance']===$n?'selected':''?>><?=$n===0?'Not attending':$n.' attending'?></option><?php endfor;?></select><br><button name="action" value="response">Save attendance</button></form>
<form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=$id?>"><label for="name-<?=$id?>">Invitation name</label><input id="name-<?=$id?>" name="name" value="<?=e($r['name'])?>" maxlength="200" required><label for="seats-<?=$id?>">Number of guests</label><select id="seats-<?=$id?>" name="seats"><?=$seatOptions((int)$r['seats'])?></select><br><button name="action" value="edit">Save name and seats</button></form>
<form method="post" onsubmit="return confirm(<?=e(json_encode('Revoke the invitation for '.$r['name'].'? Their link will stop working.',JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE))?>)"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=$id?>"><button class="danger" name="action" value="revoke">Revoke invitation</button></form>
</details>
<?php endif;?>
</article>
<?php endforeach;?>
</div>
<?php endif;?></main>
<script>
// Clicking "Send on WhatsApp" marks the invitation as sent; "Mark as not sent" undoes it.
document.querySelectorAll('[data-whatsapp]').forEach(a=>a.addEventListener('click',()=>{const card=a.closest('[data-invitation]'),f=card.querySelector('.sent-form');if(!f||f.elements.sent.value!=='1')return;const fd=new FormData(f);fd.set('action','sent');fetch('/admin.php',{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'fetch'}}).then(r=>{if(!r.ok)return;card.dataset.sent='1';f.elements.sent.value='0';f.querySelector('button').textContent='Mark as not sent';const b=card.querySelector('[data-sent-badge]');b.textContent='✓ Sent just now';b.classList.add('is-sent');}).catch(()=>{});}));
document.querySelectorAll('[data-copy]').forEach(b=>b.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(b.dataset.copy);b.textContent='Copied ✓';setTimeout(()=>{b.textContent='Copy link'},2000)}catch{prompt('Copy invitation link',b.dataset.copy)}}));</script><?php if($logged&&is_file(__DIR__."/assets/invitation.js")): ?><script defer src="/assets/invitation.js?v=<?=(int)filemtime(__DIR__.'/assets/invitation.js')?>"></script><?php endif;?></body></html>
