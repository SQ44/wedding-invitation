<?php
declare(strict_types=1);
// Creates an administrator login, or resets its password. Prints the new password once.
// Usage: WEDDING_DB=/path/to/wedding.sqlite php deployment/set-admin.php <username>
if(PHP_SAPI!=='cli')exit(1);
$username=strtolower(trim($argv[1]??''));
$path=getenv('WEDDING_DB');
if(!preg_match('/^[a-z0-9._-]{2,50}$/D',$username)||$username==='admin'||!$path||!is_file($path)){fwrite(STDERR,"Usage: WEDDING_DB=/path/to/wedding.sqlite php set-admin.php <username>\n");exit(1);}
// Two everyday words and a number: easy to type on a phone, still chosen at random.
$words=explode(' ','apple arrow autumn bamboo banana basket beach berry bird blanket blossom boat bottle branch bread breeze bridge bright brook brush butter button cabin camel candle canoe canyon carpet carrot castle cedar chair cherry circle clay cloud clover coast cocoa coconut copper coral cotton cousin cricket crown crystal curtain daisy dance dawn desert diamond dinner dolphin donkey dove dragon drum eagle earth elephant ember engine evening falcon feather field finger fire flag flower flute forest fountain fox garden garlic giraffe ginger glass globe goat gold grape grass guava guitar hammer harbor harvest hazel hill honey horse house island ivory jacket jasmine jungle kettle kitchen kite ladder lake lamp lantern lemon leopard letter light lily lion lizard lunch mango maple marble market meadow melon mirror monkey moon morning mountain mushroom music needle nest night ocean olive onion orange orchard otter paddle paint palm panda papaya paper parrot peach peanut pearl pencil pepper piano picnic pillow pilot planet plate pocket pond potato prairie pumpkin quilt rabbit radio rain rainbow ribbon rice river road robin rocket rose saddle sail salad salt sand school season shadow shell shirt silver singer sky smile snow soap song spoon spring star stone storm summer sugar sunset table tea temple tiger timber tomato tower train tree trumpet tulip turtle valley velvet village violin wagon walnut water wave wheat whistle willow window winter wood yellow zebra');
$password=$words[random_int(0,count($words)-1)].$words[random_int(0,count($words)-1)].random_int(10,99);
$d=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$d->exec('PRAGMA busy_timeout=5000');
$d->prepare('INSERT INTO admins(username,password_hash) VALUES(?,?) ON CONFLICT(username) DO UPDATE SET password_hash=excluded.password_hash')->execute([$username,password_hash($password,PASSWORD_DEFAULT)]);
echo "Username: $username\nPassword: $password\n";
