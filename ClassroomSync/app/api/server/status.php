<?php
require_once __DIR__.'/../lib/common.php';
ensure_teacher_auth();
$cfg = load_server_config();
$last = get_last_backup($cfg['data_folder']);

json_response([
  'apache' => 'running',
  'php' => PHP_VERSION,
  'uptime_seconds' => get_uptime_seconds(),
  'port' => intval($cfg['port']),
  'data_folder' => $cfg['data_folder'],
  'last_backup' => $last,
  'backups_kept' => count_backup_files($cfg['data_folder']),
  'retention' => intval($cfg['backup_retention']),
  'auto_backup_time' => $cfg['auto_backup_time'],
  'lan_url' => get_lan_url($cfg['port'])
]);
