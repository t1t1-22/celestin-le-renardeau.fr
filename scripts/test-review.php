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

ensure(Celestin_Review_Tasks::request_key(['id'=>1,'story'=>12,'person'=>'pierre','request'=>'old','state'=>'done','request_feedback'=>['date'=>123]])!==Celestin_Review_Tasks::request_key(['id'=>2,'story'=>12,'person'=>'pierre','request'=>'new','state'=>'todo']),'Previous completed review merged with new cycle');
ensure(Celestin_Review_Tasks::request_key(['id'=>1,'story'=>12,'person'=>'pierre','request'=>'old','state'=>'done','request_feedback'=>['date'=>123]])===Celestin_Review_Tasks::request_key(['id'=>2,'story'=>12,'person'=>'pierre','request'=>'old','state'=>'done','request_feedback'=>['date'=>123]]),'Legacy submission split');
ensure(Celestin_Review_Tasks::request_key(['id'=>1,'story'=>12,'person'=>'pierre','request'=>'cycle-test','state'=>'todo'])===Celestin_Review_Tasks::request_key(['id'=>1,'story'=>12,'person'=>'pierre','request'=>'cycle-test','state'=>'done']),'Explicit cycle identity changed after completion');
ensure(Celestin_Review_Tasks::request_key(['id'=>1,'story'=>12,'person'=>'pierre','request'=>'cycle-test','state'=>'done'])!==Celestin_Review_Tasks::request_key(['id'=>2,'story'=>12,'person'=>'pierre','request'=>'cycle-next','state'=>'todo']),'Distinct explicit cycles merged');
$now=(new DateTimeImmutable('2026-12-21 10:00:00',new DateTimeZone('Europe/Paris')))->getTimestamp();$due=Celestin_Review_Tasks::deadline('2026-12-24');
ensure(Celestin_Review_Tasks::deadline_countdown($due,$now)===['label'=>'J-3','urgent'=>true],'Calendar deadline countdown wrong');
ensure(Celestin_Review_Tasks::request_key(['id'=>1,'story'=>12,'person'=>'pierre','state'=>'done'])!==Celestin_Review_Tasks::request_key(['id'=>2,'story'=>12,'person'=>'elyse','state'=>'todo']),'Reviewer isolation lost');
ensure(Celestin_Review_Tasks::phase(['kind'=>'cover'])==='Adaptation audio'&&Celestin_Review_Tasks::phase(['kind'=>'book_illustration'])==='Adaptation livre','Review phases incorrect');
ensure(Celestin_Review_Tasks::pending_deadline([['state'=>'done','deadline'=>1],['state'=>'todo','deadline'=>20]])===20,'Old deadline leaked into new cycle');
ensure(Celestin_Review_Tasks::request_feedback([['request_feedback'=>['date'=>1,'grade'=>2]],['request_feedback'=>['date'=>2,'grade'=>9]]])['grade']===9,'Newest feedback not used');

 // The account bridge must never grant full WordPress privileges or survive reader revocation.
 define('DAY_IN_SECONDS',86400);
 define('MINUTE_IN_SECONDS',60);
 class WP_User {
  public $ID,$roles,$allcaps;
  function __construct($id,$roles,$caps){$this->ID=$id;$this->roles=$roles;$this->allcaps=$caps;}
  function exists(){return true;}
 }
 class WP_Session_Tokens {
  static $records=[];
  static function get_instance($uid){return new self();}
  function get($token){return self::$records[$token]??null;}
 }
 $review_users=[
  10=>new WP_User(10,['cel_review_manager'],['read'=>true,'cel_review_manager'=>true,'cel_manage_reviews'=>true]),
  11=>new WP_User(11,['administrator'],['read'=>true,'manage_options'=>true]),
  12=>new WP_User(12,['cel_review_manager'],['read'=>true,'cel_manage_reviews'=>true,'edit_posts'=>true]),
 ];
 $review_options=[];
 function get_option($k,$default=false){global $review_options;return $review_options[$k]??$default;}
 function get_user_by($field,$id){global $review_users;return $review_users[$id]??false;}
 function user_can($user,$cap){return !empty($user->allcaps[$cap]);}
 function wp_salt($scheme){return 'test-only-salt';}
 function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
 function home_url($path,$scheme){return 'https://example.test'.$path;}
 require __DIR__.'/../celestin-core/includes/review-app.php';
 $app=Celestin_Review_App::class;
 ensure($app::eligible_manager(10),'Restricted manager rejected');
 ensure(!$app::eligible_manager(11),'Full administrator must not be bridged');
 ensure(!$app::eligible_manager(12),'Extra editorial privileges must not be bridged');
 $review_options[$app::key('account','elyse')]=['email'=>'reader@example.test','version'=>'test-version'];
 ensure(!$app::linked_manager('elyse'),'Reader implicitly elevated without association');
 $review_options[$app::LINKS]=['elyse'=>10];
 ensure($app::linked_manager('elyse')===10&&$app::linked_reader(10)==='elyse','Explicit association failed');
 $raw=str_repeat('a',64);$hash=$app::digest($raw);
 $review_options[$app::key('session','elyse')]=['hash'=>$hash,'expires'=>time()+3600,'version'=>'test-version'];
 WP_Session_Tokens::$records['bridge']=['cel_review_bridge'=>['person'=>'elyse','hash'=>$hash]];
 WP_Session_Tokens::$records['native']=['expiration'=>time()+3600];
 $_SERVER['REQUEST_URI']='/relecture/gestion/';
 $_COOKIE[$app::COOKIE]='elyse.'.$raw;
 $app::capture_auth_cookie(['token'=>'bridge'],$review_users[10]);
 ensure($app::validate_linked_auth(10)===10,'Valid linked session refused');
 $_COOKIE[$app::COOKIE]='pierre.'.$raw;
 ensure($app::validate_linked_auth(10)===0,'Another reader can inherit manager session');
 $_COOKIE[$app::COOKIE]='elyse.'.$raw;
 $_SERVER['REQUEST_URI']='/wp-admin/admin-ajax.php';
 ensure($app::validate_linked_auth(10)===10,'Linked admin AJAX rejected');
 $review_options[$app::key('disabled','elyse')]=true;
 ensure($app::validate_linked_auth(10)===0,'Disabled reader retains manager access');
 unset($review_options[$app::key('disabled','elyse')],$review_options[$app::LINKS]);
 ensure($app::validate_linked_auth(10)===0,'Unlinked reader retains manager access');
 $app::capture_auth_cookie(['token'=>'native'],$review_users[11]);
 ensure($app::validate_linked_auth(11)===11,'Native site admin session changed');
 echo "Review account association and isolation: OK\n";

$releases=Celestin_Review_Versions::class;
ensure($releases::newer('1.1','1.0'),'Minor release rejected');
ensure(!$releases::newer('1.0.0','1.0'),'Equivalent release accepted');
ensure(!$releases::newer('1.0','2.0'),'Downgrade accepted');
ensure(!$releases::newer('2.0 beta','1.0'),'Invalid release accepted');
ensure(!$releases::announces('reviewer','1.1','1.0'),'Minor release must stay silent');
ensure($releases::announces('reviewer','2.0','1.1'),'Major reviewer release must announce');
ensure(!$releases::announces('platform','2.0','1.1'),'Platform release must stay silent');
echo "Review release policy: OK\n";

ensure(!Celestin_Review_Tasks::request_archived([]),'Empty request archived');
ensure(!Celestin_Review_Tasks::request_archived([['state'=>'done']]),'Received returns auto-archived');
ensure(Celestin_Review_Tasks::request_archived([['state'=>'done','admin_archived'=>123],['state'=>'done','admin_archived'=>123]]),'Closed request missing');
ensure(!Celestin_Review_Tasks::request_archived([['state'=>'done','admin_archived'=>123],['state'=>'todo']]),'New verification must reopen request');
echo "Review archive policy: OK\n";

ensure(Celestin_Review_Versions::deployed_release(['release'=>null])===[],'Routine deployment must stay silent');
ensure(Celestin_Review_Versions::next_official('1.7','major')==='2.0','Major release increment invalid');
ensure(Celestin_Review_Versions::next_official('2.3','minor')==='2.4','Minor release increment invalid');
ensure(Celestin_Review_Versions::deployed_release(['release'=>['id'=>'test-release','level'=>'major','notes'=>'Nouveautés']])['level']==='major','Valid deployment manifest rejected');
try{Celestin_Review_Versions::deployed_release(['release'=>['id'=>'test','level'=>'patch','notes'=>'Test']]);ensure(false,'Invalid release level accepted');}catch(InvalidArgumentException $e){}
$manifest=json_decode(file_get_contents(__DIR__.'/../celestin-core/reviewer-release.json'),true,512,JSON_THROW_ON_ERROR);
Celestin_Review_Versions::deployed_release($manifest);
echo "Deployment release policy: OK\n";

// A saved audio may be reviewed before editorial validation; role and archive isolation remain.
foreach(['todo','working','review','correction','validated','done','paused',''] as $status){
 $file=['id'=>123,'status'=>$status,'checks'=>[]];
 ensure(Celestin_Review_Tasks::audio_review_eligible($file,'full','full'),'Unvalidated story audio hidden');
 ensure(Celestin_Review_Tasks::audio_review_eligible($file,'summary','summary_audio'),'Unvalidated summary audio hidden');
 ensure(!Celestin_Review_Tasks::audio_review_eligible($file,'summary','full'),'Summary incorrectly listed as full');
}
ensure(Celestin_Review_Tasks::audio_review_eligible(['id'=>123],'other','full'),'Other saved audio hidden');
ensure(!Celestin_Review_Tasks::audio_review_eligible(['id'=>123,'archived'=>true],'full','full'),'Archived audio selectable');
ensure(!Celestin_Review_Tasks::audio_review_eligible(['id'=>0],'full','full'),'Missing audio selectable');
ensure(Celestin_Review_Tasks::audio_review_status('review')==='À valider','Incorrect review status label');
echo "Audio review independent of editorial approval: OK\n";

ensure(Celestin_Review_Tasks::audio_version_order([['id'=>90,'timestamp'=>10],['id'=>2,'timestamp'=>30],['id'=>15,'timestamp'=>30]])===['15','2','90'],'Audio exports must be ordered by creation date, not attachment enumeration');
echo "Audio export ordering: OK\n";

ensure(Celestin_Review_Tasks::request_sent_message('Histoire','Camille',2,true)==='Votre demande de relecture « Histoire » a bien été envoyée à Camille. 2 contenus à vérifier.','Incorrect sending receipt');
ensure(str_contains(Celestin_Review_Tasks::request_sent_message('Histoire','Camille',1,false),'notification push n’a pas été confirmée'),'Receipt incorrectly claims recipient push delivery');
echo "Review sending receipt: OK\n";

$journal=[['id'=>'a','notes'=>'• Premier changement'],['id'=>'b','notes'=>'• Deuxième changement']];
$initial=['draft_notes'=>'Note personnelle','history'=>[]];
[$updated,$remaining]=Celestin_Review_Versions::merge_journal($initial,$journal);
ensure($remaining===0&&str_contains($updated['draft_notes'],'Note personnelle')&&count($updated['journal_ids'])===2,'Refresh must preserve manual notes');
ensure(Celestin_Review_Versions::merge_journal($updated,$journal)[0]===$updated,'Repeated refresh duplicates notes');
[$full,$remaining]=Celestin_Review_Versions::merge_journal(['draft_notes'=>str_repeat('x',1499),'history'=>[]],$journal);
ensure($remaining===2&&empty($full['journal_ids']),'Unimported notes must remain available');
ensure(count(Celestin_Review_Versions::journal('platform'))>0&&count(Celestin_Review_Versions::journal('reviewer'))>0,'Missing scoped development journal');
echo "Release journal and draft refresh: OK\n";

$longReleaseNotes=str_repeat('Une amélioration détaillée. ',40);
ensure(strlen(Celestin_Review_Push::notification_body('app_release',$longReleaseNotes))<200,'Release push must be compact');
ensure(str_contains(Celestin_Review_Push::notification_body('app_release',$longReleaseNotes),'Lire la suite'),'Release push must explain how to read details');
ensure(Celestin_Review_Push::notification_body('new',$longReleaseNotes)===$longReleaseNotes,'Other notifications must remain unchanged');
$_GET['release_version']='2.1';
ensure(Celestin_Review_Versions::requested_version()==='2.1','Version link must preserve its target');
$_GET['release_version']=['2.1'];
ensure(Celestin_Review_Versions::requested_version()==='','Invalid version link must be ignored');
unset($_GET['release_version']);
echo "Compact release notifications: OK\n";
