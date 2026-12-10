<?php
require_once __DIR__ . '/../../../db_connect.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../migrations/schema.php';
global $pdo; tm_init_schema($pdo); tm_enforce_post_csrf(true);
$subscriberId=tm_resolve_subscriber_id($pdo,true); if(!$subscriberId)tm_json(['ok'=>false,'error'=>'Select a Tenant subscriber first.'],400); if(!in_array(tm_current_role(),['superadmin','admin','tenantowner'],true))tm_json(['ok'=>false,'error'=>'Administrator access is required to view audit logs.'],403);
try {
 $from=trim((string)($_GET['from']??''));$to=trim((string)($_GET['to']??''));$user=trim((string)($_GET['user']??''));$type=trim((string)($_GET['type']??''));$tenant=trim((string)($_GET['tenant']??''));$q=trim((string)($_GET['q']??''));
 $sql="SELECT * FROM tenants_transaction_audit WHERE subscriber_id=?";$params=[$subscriberId];
 if($from!==''&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$from)){$sql.=' AND DATE(created_at)>=?';$params[]=$from;}
 if($to!==''&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$to)){$sql.=' AND DATE(created_at)<=?';$params[]=$to;}
 if($user!==''){$sql.=' AND (actor_username LIKE ? OR actor_display_name LIKE ?)';$params[]="%$user%";$params[]="%$user%";}
 if($type!==''){$sql.=' AND transaction_type=?';$params[]=$type;}
 if($tenant!==''){$sql.=' AND (tenant_name LIKE ? OR CAST(tenant_id AS CHAR)=?)';$params[]="%$tenant%";$params[]=$tenant;}
 if($q!==''){$sql.=' AND (transaction_uuid LIKE ? OR notes LIKE ? OR previous_values_json LIKE ? OR updated_values_json LIKE ?)';for($i=0;$i<4;$i++)$params[]="%$q%";}
 $sql.=' ORDER BY created_at DESC,id DESC LIMIT 500';$st=$pdo->prepare($sql);$st->execute($params);$rows=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
 $types=$pdo->prepare("SELECT DISTINCT transaction_type FROM tenants_transaction_audit WHERE subscriber_id=? ORDER BY transaction_type");$types->execute([$subscriberId]);
 tm_json(['ok'=>true,'logs'=>$rows,'types'=>$types->fetchAll(PDO::FETCH_COLUMN)?:[]]);
}catch(Throwable $e){tm_json(['ok'=>false,'error'=>$e->getMessage()],500);}
