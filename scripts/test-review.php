<?php
// Pure-function checks; does not need a database or WordPress bootstrap.
define('ABSPATH',__DIR__.'/');
function add_action(...$a){}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
require __DIR__.'/../celestin-core/includes/review-push.php';
require __DIR__.'/../celestin-core/includes/review-tasks.php';
function ensure($ok,$msg){if(!$ok){fwrite(STDERR,$msg."\n");exit(1);}}
$key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);
ensure((bool)$key,'EC key failed');
$details=openssl_pkey_get_details($key);
$client="\x04".str_pad($details['ec']['x'],32,"\0",STR_PAD_LEFT).str_pad($details['ec']['y'],32,"\0",STR_PAD_LEFT);
$auth=random_bytes(16);$message='{"body":"Encore 3 h","task":123}';
$r=['p256dh'=>Celestin_Review_Push::b64($client),'auth'=>Celestin_Review_Push::b64($auth)];
$enc=Celestin_Review_Push::encrypt($r,$message);
ensure(strlen($enc)>102,'No encrypted record');
$salt=substr($enc,0,16);$rs=unpack('N',substr($enc,16,4))[1];$len=ord($enc[20]);$server=substr($enc,21,$len);
ensure($rs===4096&&$len===65,'Invalid record header');
$shared=openssl_pkey_derive(Celestin_Review_Push::peer($server),$key,32);
$ikm=hash_hkdf('sha256',$shared,32,"WebPush: info\0".$client.$server,$auth);
$cek=hash_hkdf('sha256',$ikm,16,"Content-Encoding: aes128gcm\0",$salt);
$nonce=hash_hkdf('sha256',$ikm,12,"Content-Encoding: nonce\0",$salt);
$plain=openssl_decrypt(substr($enc,86,-16),'aes-128-gcm',$cek,OPENSSL_RAW_DATA,$nonce,substr($enc,-16),'');
ensure($plain===$message."\x02",'Encrypted payload cannot be decrypted');
ensure(Celestin_Review_Tasks::deadline('2027-02-30')===-1,'Impossible date accepted');
ensure(Celestin_Review_Tasks::deadline('')===0,'Optional date invalid');
ensure(Celestin_Review_Tasks::deadline('2027-01-02')===(new DateTimeImmutable('2027-01-02 23:59:59',new DateTimeZone('Europe/Paris')))->getTimestamp(),'Deadline timezone incorrect');
ensure(Celestin_Review_Tasks::remaining(time()-1)==='Échéance dépassée','Overdue message incorrect');
ensure(count(Celestin_Review_Tasks::GRADES)===11,'Grades range incomplete');
echo "Review notification encryption and deadlines: OK\n";

ensure(Celestin_Review_Tasks::step_done(['state'=>'working','reviewed_at'=>123]),'Completed draft step missing');
ensure(!Celestin_Review_Tasks::request_sent([['state'=>'working','reviewed_at'=>123]]),'Draft incorrectly published');
ensure(Celestin_Review_Tasks::all_steps_done([['state'=>'working','reviewed_at'=>123],['state'=>'done']]),'Completed steps not detected');
ensure(!Celestin_Review_Tasks::all_steps_done([['state'=>'todo']]),'Incomplete request accepted');
ensure(Celestin_Review_Tasks::request_sent([['state'=>'done'],['state'=>'done']]),'Published request not detected');

function wp_strip_all_tags($s){return strip_tags($s);}
ensure(Celestin_Review_Tasks::book_summary(['summary'=>'Résumé commun','book_workspace'=>['backtext'=>'Autre texte']])==='Résumé commun','Book review must use shared summary');
ensure(Celestin_Review_Tasks::book_summary(['book_workspace'=>['backtext'=>'Quatrième']])==='Quatrième','Legacy summary fallback missing');
ensure(Celestin_Review_Tasks::book_summary([])==='','Empty summary marked available');
ensure(Celestin_Review_Tasks::request_title(['title'=>'Histoire','request_title'=>'Relecture finale'])==='Relecture finale','Custom request title missing');
ensure(Celestin_Review_Tasks::request_title(['title'=>'Histoire'])==='Histoire','Legacy title missing');

ensure(Celestin_Review_Tasks::request_key(['id'=>1,'story'=>12,'person'=>'pierre','request'=>'old','state'=>'done'])===Celestin_Review_Tasks::request_key(['id'=>2,'story'=>12,'person'=>'pierre','request'=>'new','state'=>'todo']),'Evolving story group lost');
ensure(Celestin_Review_Tasks::request_key(['id'=>1,'story'=>12,'person'=>'pierre','state'=>'done'])!==Celestin_Review_Tasks::request_key(['id'=>2,'story'=>12,'person'=>'elyse','state'=>'todo']),'Reviewer isolation lost');
ensure(Celestin_Review_Tasks::phase(['kind'=>'cover'])==='Adaptation audio'&&Celestin_Review_Tasks::phase(['kind'=>'book_illustration'])==='Adaptation livre','Review phases incorrect');
ensure(Celestin_Review_Tasks::pending_deadline([['state'=>'done','deadline'=>1],['state'=>'todo','deadline'=>20]])===20,'Old deadline leaked into new cycle');
ensure(Celestin_Review_Tasks::request_feedback([['request_feedback'=>['date'=>1,'grade'=>2]],['request_feedback'=>['date'=>2,'grade'=>9]]])['grade']===9,'Newest feedback not used');
