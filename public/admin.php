<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
$hash=getenv('WEDDING_ADMIN_HASH');
if(!$hash){http_response_code(503);exit('Administrator not configured');}
$error='';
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
   $q=db()->prepare('SELECT attendance FROM invitations WHERE id=? AND revoked=0');$q->execute([$id]);$r=$q->fetch();
   if(!$r)$error='Invitation not found.';
   elseif($name===''||strlen($name)>200||!mb_check_encoding($name,'UTF-8')||$seats===false||$seats<1||$seats>20)$error='Enter a name and 1–20 seats.';
   elseif($r['attendance']!==null&&(int)$r['attendance']>$seats)$error=(int)$r['attendance'].' guests have already confirmed for this invitation. Set the attendance lower first, then reduce the seats.';
   else{db()->prepare('UPDATE invitations SET name=?,seats=? WHERE id=? AND revoked=0')->execute([$name,$seats,$id]);$_SESSION['notice']='Saved changes to '.$name.'.';}
  }
  if($action==='response'){
   $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT);$raw=$_POST['attendance']??null;
   $n=$raw==='pending'?null:filter_var($raw,FILTER_VALIDATE_INT);
   $d=db();$d->beginTransaction();
   try{$q=$d->prepare('SELECT seats,attendance FROM invitations WHERE id=? AND revoked=0');$q->execute([$id]);$r=$q->fetch();
   if(!$r||$n===false||($n!==null&&($n<0||$n>$r['seats'])))throw new RuntimeException('Invalid response');
   if($r['attendance']!==$n){$d->prepare('UPDATE invitations SET attendance=?,responded_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$n,$id]);if($n!==null)$d->prepare('INSERT INTO responses(invitation_id,attendance) VALUES(?,?)')->execute([$id,$n]);}
   $d->commit();}catch(Throwable $ex){$d->rollBack();$error='Unable to update response';}
  }
  if($action==='revoke'){db()->prepare('UPDATE invitations SET revoked=1 WHERE id=?')->execute([(int)($_POST['id']??0)]);}
 }
 if(!$error){header('Location: /admin.php',true,303);exit;}
}
$logged=!empty($_SESSION['admin']);
$notice=$logged?($_SESSION['notice']??''):'';unset($_SESSION['notice']);
$rows=$logged?db()->query('SELECT * FROM invitations ORDER BY id DESC')->fetchAll():[];
if($logged && isset($_GET['export'])){
 header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="wedding-guests.csv"');
 $out=fopen('php://output','w');fputcsv($out,['Invitation','Seats','Attending','Status','Responded at'],',','"','');
 foreach($rows as $r){$name=$r['name'];if(preg_match('/^[\\s]*[=+@-]/u',$name))$name="'".$name;fputcsv($out,[$name,$r['seats'],$r['attendance'],$r['revoked']?'Revoked':($r['attendance']===null?'Pending':'Responded'),$r['responded_at']],',','"','');}exit;
}
$invited=$confirmed=$pending=$declined=0;
foreach($rows as $r){if($r['revoked'])continue;$invited+=(int)$r['seats'];if($r['attendance']===null)$pending+=(int)$r['seats'];else{$confirmed+=(int)$r['attendance'];$declined+=(int)$r['seats']-(int)$r['attendance'];}}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Wedding guest management</title><link rel="stylesheet" href="/assets/admin.css?v=<?= (int)filemtime(__DIR__.'/assets/admin.css') ?>"></head><body><main><header><h1>Wedding guests</h1><?php if($logged):?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><button name="action" value="logout">Sign out</button></form><?php endif;?></header>
<?php if($error):?><p class="error" role="alert"><?=e($error)?></p><?php endif;?><?php if($notice):?><p class="notice" role="status"><?=e($notice)?></p><?php endif;?>
<?php if(!$logged):?><section><h2>Administrator sign in</h2><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label for="username">Username</label><input id="username" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="50" required><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required><button name="action" value="login">Sign in</button></form></section>
<?php else:?>
<div class="stats"><?php foreach(['Invited'=>$invited,'Confirmed'=>$confirmed,'Awaiting response'=>$pending,'Not attending'=>$declined] as $label=>$count):?><article><?=e($label)?><strong><?=$count?></strong></article><?php endforeach;?></div>
<section><h2>Create invitation</h2><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label for="name">Invitation name</label><input id="name" name="name" maxlength="100" placeholder="e.g. Mr & Mrs Banda" required><label for="seats">Number of guests</label><select id="seats" name="seats"><?php for($i=1;$i<=20;$i++):?><option><?=$i?></option><?php endfor;?></select><br><button name="action" value="create">Create invitation</button></form></section>
<section><h2>Add several invitations</h2><p class="muted">Paste one name per line. Each name gets its own invitation link. Numbers at the start of a line are removed, and names already on the list are skipped.</p><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label for="bulk-names">Names</label><textarea id="bulk-names" name="names" rows="10" placeholder="Mr Mubita Namataa Snr&#10;Mrs Namataa Snr&#10;Mr Mubita Namataa Jr" required></textarea><label for="bulk-seats">Guests per invitation</label><select id="bulk-seats" name="seats"><?php for($i=1;$i<=20;$i++):?><option><?=$i?></option><?php endfor;?></select><br><button name="action" value="bulk">Create invitations</button></form></section>
<div id="admin-enhancements" data-invited="<?=$invited?>" data-confirmed="<?=$confirmed?>" data-pending="<?=$pending?>" data-declined="<?=$declined?>"></div><h2>Invitations</h2><a class="button" href="?export=1">Export guest list (CSV)</a><?php foreach($rows as $r): $url='https://prudence.namataa.xyz/?token='.$r['token'];?><article data-invitation data-state="<?=$r['revoked']?'revoked':($r['attendance']===null?'pending':((int)$r['attendance']===0?'declined':'confirmed'))?>"><h3><?=e($r['name'])?></h3><p><?= (int)$r['seats']?> invited · <?= $r['revoked']?'Revoked':($r['attendance']===null?'Awaiting response':((int)$r['attendance'].' attending'))?></p><?php if(!$r['revoked']):?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><label>Update attendance<select name="attendance"><option value="pending" <?=$r['attendance']===null?'selected':''?>>Pending</option><?php for($n=0;$n<=$r['seats'];$n++):?><option value="<?=$n?>" <?=$r['attendance']!==null&&(int)$r['attendance']===$n?'selected':''?>><?=$n?> attending</option><?php endfor;?></select></label><button name="action" value="response">Save response</button></form><details class="edit"><summary>Edit name or seats</summary><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><label for="name-<?=(int)$r['id']?>">Invitation name</label><input id="name-<?=(int)$r['id']?>" name="name" value="<?=e($r['name'])?>" maxlength="200" required><label for="seats-<?=(int)$r['id']?>">Number of guests</label><select id="seats-<?=(int)$r['id']?>" name="seats"><?php for($i=1;$i<=20;$i++):?><option <?=$i===(int)$r['seats']?'selected':''?>><?=$i?></option><?php endfor;?></select><br><button name="action" value="edit">Save changes</button></form></details><div class="row"><button type="button" data-copy="<?=e($url)?>">Copy link</button><a class="button" href="<?=e('https://wa.me/?text='.rawurlencode('Dear '.$r['name'].', you are invited to our wedding! '.$url))?>" target="_blank" rel="noopener noreferrer">Share on WhatsApp</a><a href="<?=e($url)?>" target="_blank" rel="noopener noreferrer">Preview</a><form method="post" onsubmit="return confirm('Revoke this invitation?')"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button name="action" value="revoke">Revoke</button></form></div><?php endif;?></article><?php endforeach;?>
<?php endif;?></main><script>document.querySelectorAll('[data-copy]').forEach(b=>b.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(b.dataset.copy);b.textContent='Copied'}catch{prompt('Copy invitation link',b.dataset.copy)}}));</script><?php if($logged&&is_file(__DIR__."/assets/invitation.js")): ?><script defer src="/assets/invitation.js?v=<?=(int)filemtime(__DIR__.'/assets/invitation.js')?>"></script><?php endif;?></body></html>