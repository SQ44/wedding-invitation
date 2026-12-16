<?php
declare(strict_types=1);
$d=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$d->exec('PRAGMA foreign_keys=ON');
$d->exec(file_get_contents(__DIR__.'/../database/schema.sql'));
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$d->prepare('INSERT INTO invitations(name,seats,token) VALUES(?,?,?)')->execute(['Test couple',2,bin2hex(random_bytes(24))]);
check($d->query('SELECT attendance FROM invitations')->fetchColumn()===null,'New invitation must be pending');
foreach([-1,3] as $n){$failed=false;try{$d->exec('UPDATE invitations SET attendance='.$n);}catch(PDOException){$failed=true;}check($failed,'Invalid attendance accepted');}
$d->exec('UPDATE invitations SET attendance=2');
check((int)$d->query('SELECT attendance FROM invitations')->fetchColumn()===2,'Couple confirmation failed');
$d->exec('UPDATE invitations SET attendance=1');
check((int)$d->query('SELECT attendance FROM invitations')->fetchColumn()===1,'Partial attendance failed');
$d->exec('UPDATE invitations SET attendance=0');
check((int)$d->query('SELECT attendance FROM invitations')->fetchColumn()===0,'Decline failed');
echo "Schema tests passed\n";
