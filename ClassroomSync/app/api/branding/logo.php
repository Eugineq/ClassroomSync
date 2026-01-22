<?php
require_once __DIR__.'/../lib/common.php';
ensure_teacher_auth();
$cfg = load_server_config();

if(!isset($_FILES['logo'])) json_response(['error'=>'No file'], 400);
$f = $_FILES['logo'];
if($f['error']!==UPLOAD_ERR_OK) json_response(['error'=>'Upload failed'], 400);
if($f['size']>1024*1024) json_response(['error'=>'Too large (1MB max)'], 400);
$ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
if(!in_array($ext,['png','jpg','jpeg'])) json_response(['error'=>'PNG/JPG only'], 400);
$target = branding_logo();
@mkdir(dirname($target),0755,true);
move_uploaded_file($f['tmp_name'], $target);
$cfg['branding']['logo_path'] = $target;
save_server_config($cfg);
json_response(['ok'=>true, 'logo_url'=>'/assets/logo.php?ts='.time()]);
