<?php
require_once __DIR__.'/../lib/common.php';
ensure_teacher_auth();
$cfg = load_server_config();

if($_SERVER['REQUEST_METHOD']==='GET'){
  json_response($cfg);
}

$raw = file_get_contents('php://input');
$in = json_decode($raw, true);
if(!$in) json_response(['error'=>'Invalid JSON'], 400);

$allowed = ['school_name','auto_backup_time','backup_retention'];
foreach($allowed as $k){ if(isset($in[$k])) $cfg[$k] = $in[$k]; }

save_server_config($cfg);
json_response(['ok'=>true]);
