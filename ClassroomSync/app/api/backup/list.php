<?php
require_once __DIR__.'/../lib/common.php';
ensure_teacher_auth();
$dir = backups_dir(); @mkdir($dir,0755,true);
$files = glob($dir.'\\backup_*.zip');
$rows = [];
if($files){
  foreach($files as $f){ $rows[] = ['file'=>basename($f),'size_bytes'=>filesize($f),'time'=>date(DATE_ISO8601, filemtime($f))]; }
}
$cfg = load_server_config();
json_response(['backups'=>$rows, 'retention'=>intval($cfg['backup_retention'])]);
