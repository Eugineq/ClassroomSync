<?php
// app/lib/common.php

define('CS_DATA', 'C:\\ClassroomSync');

default_timezone_set('Asia/Manila');

function json_response($data, $code=200){
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($data, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
  exit;
}

function ensure_dirs(){
  foreach(['', '\\backups', '\\uploads', '\\branding', '\\runtime'] as $p){
    $d = CS_DATA . $p;
    if(!is_dir($d)) @mkdir($d, 0755, true);
  }
}

function cfg_path(){ return CS_DATA . '\\server_config.json'; }

function load_server_config(){
  ensure_dirs();
  if(!file_exists(cfg_path())){
    $cfg = [
      'school_name' => 'Your School Name',
      'port' => 8080,
      'auto_backup_time' => '17:00',
      'backup_retention' => 14,
      'data_folder' => CS_DATA,
      'lan_advertise' => true,
      'require_teacher_password' => true,
      'teacher_password' => 'admin',
      'branding' => [ 'logo_path' => CS_DATA.'\\branding\\logo.png' ]
    ];
    file_put_contents(cfg_path(), json_encode($cfg, JSON_PRETTY_PRINT));
    return $cfg;
  }
  $cfg = json_decode(file_get_contents(cfg_path()), true);
  if(!$cfg) $cfg = [];
  $cfg += [
    'backup_retention' => 14,
    'auto_backup_time' => '17:00',
    'data_folder' => CS_DATA,
    'branding' => [ 'logo_path' => CS_DATA.'\\branding\\logo.png' ]
  ];
  return $cfg;
}

function save_server_config($cfg){
  file_put_contents(cfg_path(), json_encode($cfg, JSON_PRETTY_PRINT));
}

function ensure_teacher_auth(){
  // TODO: replace with real auth (session/JWT). For now allow if a dev header or local access.
  return true;
}

function require_teacher_password($pw){
  $cfg = load_server_config();
  if(($cfg['require_teacher_password'] ?? true) !== true) return true;
  if(!isset($cfg['teacher_password'])) json_response(['error'=>'Teacher password not set'], 403);
  if($pw === $cfg['teacher_password']) return true;
  json_response(['error'=>'Invalid teacher password'], 403);
}

function get_data_folder(){ return CS_DATA; }

function backups_dir(){ return CS_DATA.'\\backups'; }

function uploads_dir(){ return CS_DATA.'\\uploads'; }

function branding_logo(){ return CS_DATA.'\\branding\\logo.png'; }

function get_lan_url($port){
  // naive LAN detection: use server's hostname/first private IP via PHP; fallback localhost
  $host = gethostbyname(gethostname());
  if(!$host || $host === gethostname()) $host = 'localhost';
  return 'http://' . $host . ':' . intval($port);
}

function get_last_backup($dataFolder){
  $dir = backups_dir(); if(!is_dir($dir)) return null;
  $files = glob($dir.'\\backup_*.zip'); if(!$files) return null;
  usort($files, function($a,$b){ return filemtime($b)-filemtime($a); });
  $f = $files[0];
  return [
    'time' => date(DATE_ISO8601, filemtime($f)),
    'file' => $f,
    'size_bytes' => filesize($f)
  ];
}

function count_backup_files($dataFolder){
  $dir = backups_dir(); if(!is_dir($dir)) return 0;
  $files = glob($dir.'\\backup_*.zip');
  return $files ? count($files) : 0;
}

function get_uptime_seconds(){
  $rt = CS_DATA.'\\runtime\\start.txt';
  if(!file_exists($rt)) return 0;
  $t = trim(file_get_contents($rt));
  $ts = strtotime($t); if(!$ts) return 0;
  return time()-$ts;
}

function create_backup_zip($dataFolder, $retention){
  $ts = date('Ymd_Hi');
  $zipPath = backups_dir()."\\backup_{$ts}.zip";
  $zip = new ZipArchive();
  if($zip->open($zipPath, ZipArchive::CREATE)!==TRUE) return false;
  // add db.json
  $db = $dataFolder.'\\db.json'; if(file_exists($db)) $zip->addFile($db, 'db.json');
  // uploads
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dataFolder.'\\uploads', FilesystemIterator::SKIP_DOTS));
  foreach($it as $file){
    if($file->isFile()){
      $local = 'uploads/'.str_replace('\
','/',$it->getSubPathName());
      $zip->addFile($file->getPathname(), $local);
    }
  }
  // branding + config
  if(file_exists(branding_logo())) $zip->addFile(branding_logo(), 'branding/logo.png');
  if(file_exists(cfg_path())) $zip->addFile(cfg_path(), 'server_config.json');
  $meta = [ 'created_at'=>date(DATE_ISO8601), 'app'=>'ClassroomSync', 'version'=>'0.1.0' ];
  $zip->addFromString('meta.json', json_encode($meta, JSON_PRETTY_PRINT));
  $zip->close();

  // retention
  $files = glob(backups_dir().'\\backup_*.zip');
  usort($files, function($a,$b){ return filemtime($b)-filemtime($a); });
  if(count($files) > $retention){
    foreach(array_slice($files, $retention) as $old){ @unlink($old); }
  }
  return true;
}

function create_snapshot_before_restore($dataFolder){
  $ts = date('Ymd_Hi');
  $zipPath = backups_dir()."\\snapshot_{$ts}.zip";
  $zip = new ZipArchive();
  if($zip->open($zipPath, ZipArchive::CREATE)!==TRUE) return null;
  $db = $dataFolder.'\\db.json'; if(file_exists($db)) $zip->addFile($db, 'db.json');
  // uploads
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dataFolder.'\\uploads', FilesystemIterator::SKIP_DOTS));
  foreach($it as $file){ if($file->isFile()){ $zip->addFile($file->getPathname(), 'uploads/'.str_replace('\\','/',$it->getSubPathName())); } }
  if(file_exists(branding_logo())) $zip->addFile(branding_logo(), 'branding/logo.png');
  if(file_exists(cfg_path())) $zip->addFile(cfg_path(), 'server_config.json');
  $zip->close();
  return $zipPath;
}

function rrmdir($dir){
  if(!is_dir($dir)) return; $it = new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS);
  $ri = new RecursiveIteratorIterator($it, RecursiveIteratorIterator::CHILD_FIRST);
  foreach($ri as $f){ $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
}

function restore_from_backup($dataFolder, $backupFile){
  $tmp = $dataFolder.'\\.restore_tmp';
  if(is_dir($tmp)) rrmdir($tmp);
  @mkdir($tmp, 0755, true);
  $zip = new ZipArchive(); if($zip->open($backupFile)!==TRUE) return false;
  $zip->extractTo($tmp); $zip->close();
  // Move files
  if(file_exists($tmp.'\\db.json')) copy($tmp.'\\db.json', $dataFolder.'\\db.json');
  if(is_dir($tmp.'\\uploads')){
    rrmdir($dataFolder.'\\uploads');
    rename($tmp.'\\uploads', $dataFolder.'\\uploads');
  }
  if(file_exists($tmp.'\\branding\\logo.png')){
    @mkdir($dataFolder.'\\branding', 0755, true);
    copy($tmp.'\\branding\\logo.png', $dataFolder.'\\branding\\logo.png');
  }
  if(file_exists($tmp.'\\server_config.json')) copy($tmp.'\\server_config.json', $dataFolder.'\\server_config.json');
  rrmdir($tmp);
  return true;
}
?>
