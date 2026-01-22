<?php
require_once __DIR__.'/../lib/common.php';
ensure_teacher_auth();
$pw = $_POST['teacher_password'] ?? '';
require_teacher_password($pw);

$cfg = load_server_config();
$target = $_POST['backup_file'] ?? '';
$full = backups_dir().'\\'.basename($target);
if(!file_exists($full)) json_response(['error'=>'Backup not found'], 400);

$snapshot = create_snapshot_before_restore($cfg['data_folder']);
$ok = restore_from_backup($cfg['data_folder'], $full);
json_response(['ok'=>$ok, 'pre_restore_snapshot'=>$snapshot, 'restored_from'=>$full, 'requires_teacher_password'=>true]);
