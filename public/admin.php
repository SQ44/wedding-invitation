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
  if(is_string($password)&&strlen($password)<=1024&&password_verify($password,$hash)){
   session_regenerate_id(true);$_SESSION['admin']=true;unset($_SESSION['csrf']);
  }else{usleep(500000);$error='Incorrect password';}
 }elseif(!empty($_SESSION['admin'])){
  if($action==='logout'){$_SESSION=[];session_destroy();header('Location: /admin.php',true,303);exit;}
  if($action==='create'){
   $name=trim((string)($_POST['name']??''));$seats=filter_var($_POST['seats']??null,FILTER_VALIDATE_INT);
   if($name===''||strlen($name)>200||$seats===false||$seats<1||$seats>20){$error='Enter a name and 1–20 seats.';}
   else{db()->prepare('INSERT INTO invitations(name,seats,token) VALUES(?,?,?)')->execute([$name,$seats,bin2hex(random_bytes(24))]);}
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
$rows=$logged?db()->query('SELECT * FROM invitations ORDER BY id DESC')->fetchAll():[];
if($logged && isset($_GET['export'])){
 header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="wedding-guests.csv"');
 $out=fopen('php://output','w');fputcsv($out,['Invitation','Seats','Attending','Status','Responded at'],',','"','');
 foreach($rows as $r){$name=$r['name'];if(preg_match('/^[\\s]*[=+@-]/u',$name))$name="'".$name;fputcsv($out,[$name,$r['seats'],$r['attendance'],$r['revoked']?'Revoked':($r['attendance']===null?'Pending':'Responded'),$r['responded_at']],',','"','');}exit;
}
$invited=$confirmed=$pending=$declined=0;
foreach($rows as $r){if($r['revoked'])continue;$invited+=(int)$r['seats'];if($r['attendance']===null)$pending+=(int)$r['seats'];else{$confirmed+=(int)$r['attendance'];$declined+=(int)$r['seats']-(int)$r['attendance'];}}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Wedding guest management</title><style>
*{box-sizing:border-box}body{margin:0;background:#f4f8f1;color:#171b17;font:16px/1.5 system-ui,sans-serif}main{max-width:1100px;margin:auto;padding:24px}header{display:flex;justify-content:space-between;align-items:center;gap:12px}section,article{background:white;border:1px solid #c9d8c2;border-radius:14px;padding:20px;margin:16px 0}label{display:block;font-weight:600;margin-top:10px}input,button,select{font:inherit;padding:12px;border:1px solid #c9d8c2;border-radius:8px;max-width:100%}input{width:100%}button,.button{background:#294330;color:white;cursor:pointer;text-decoration:none;border:0;padding:12px;border-radius:8px;display:inline-block}button{margin-top:10px}.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:12px}.stats article{margin:0}.stats strong{display:block;font-size:28px}.row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}.row form{margin:0}.row button{margin:0}.error{color:#a42410}.muted{color:#665b66}h1,h2,h3{line-height:1.2}
.admin-tools{padding:20px}.attendance-bar{display:flex;overflow:hidden;border-radius:10px;background:#e1edda;height:20px}.attendance-legend{display:flex;gap:12px 20px;flex-wrap:wrap}.attendance-legend p{display:flex;align-items:center;gap:5px}.attendance-legend p span{display:inline-block;width:12px;height:12px;border-radius:3px}.admin-filters{display:grid;grid-template-columns:1fr 1fr;gap:14px}.admin-filters select{width:100%}article[hidden]{display:none}@media(max-width:600px){.admin-filters{grid-template-columns:1fr}} :focus-visible{outline:3px solid #294330;outline-offset:3px}</style></head><body><main><header><h1>Wedding guests</h1><?php if($logged):?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><button name="action" value="logout">Sign out</button></form><?php endif;?></header>
<?php if($error):?><p class="error" role="alert"><?=e($error)?></p><?php endif;?>
<?php if(!$logged):?><section><h2>Administrator sign in</h2><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required><button name="action" value="login">Sign in</button></form></section>
<?php else:?>
<div class="stats"><?php foreach(['Invited'=>$invited,'Confirmed'=>$confirmed,'Awaiting response'=>$pending,'Not attending'=>$declined] as $label=>$count):?><article><?=e($label)?><strong><?=$count?></strong></article><?php endforeach;?></div>
<section><h2>Create invitation</h2><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label for="name">Invitation name</label><input id="name" name="name" maxlength="100" placeholder="e.g. Mr & Mrs Banda" required><label for="seats">Number of guests</label><select id="seats" name="seats"><?php for($i=1;$i<=20;$i++):?><option><?=$i?></option><?php endfor;?></select><br><button name="action" value="create">Create invitation</button></form></section>
<div id="admin-enhancements" data-invited="<?=$invited?>" data-confirmed="<?=$confirmed?>" data-pending="<?=$pending?>" data-declined="<?=$declined?>"></div><h2>Invitations</h2><a class="button" href="?export=1">Export guest list (CSV)</a><?php foreach($rows as $r): $url='https://prudence.namataa.xyz/?token='.$r['token'];?><article data-invitation data-state="<?=$r['revoked']?'revoked':($r['attendance']===null?'pending':((int)$r['attendance']===0?'declined':'confirmed'))?>"><h3><?=e($r['name'])?></h3><p><?= (int)$r['seats']?> invited · <?= $r['revoked']?'Revoked':($r['attendance']===null?'Awaiting response':((int)$r['attendance'].' attending'))?></p><?php if(!$r['revoked']):?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><label>Update attendance<select name="attendance"><option value="pending" <?=$r['attendance']===null?'selected':''?>>Pending</option><?php for($n=0;$n<=$r['seats'];$n++):?><option value="<?=$n?>" <?=$r['attendance']!==null&&(int)$r['attendance']===$n?'selected':''?>><?=$n?> attending</option><?php endfor;?></select></label><button name="action" value="response">Save response</button></form><div class="row"><button type="button" data-copy="<?=e($url)?>">Copy link</button><a class="button" href="<?=e('https://wa.me/?text='.rawurlencode('Dear '.$r['name'].', you are invited to our wedding! '.$url))?>" target="_blank" rel="noopener noreferrer">Share on WhatsApp</a><a href="<?=e($url)?>" target="_blank" rel="noopener noreferrer">Preview</a><form method="post" onsubmit="return confirm('Revoke this invitation?')"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button name="action" value="revoke">Revoke</button></form></div><?php endif;?></article><?php endforeach;?>
<?php endif;?></main><script>document.querySelectorAll('[data-copy]').forEach(b=>b.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(b.dataset.copy);b.textContent='Copied'}catch{prompt('Copy invitation link',b.dataset.copy)}}));</script><?php if($logged&&is_file(__DIR__."/assets/invitation.js")): ?><script defer src="/assets/invitation.js?v=<?=(int)filemtime(__DIR__.'/assets/invitation.js')?>"></script><?php endif;?></body></html>