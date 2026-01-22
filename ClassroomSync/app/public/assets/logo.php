<?php
$cfgFile = 'C:\\ClassroomSync\\server_config.json';
$cfg = file_exists($cfgFile) ? json_decode(file_get_contents($cfgFile), true) : [];
$p = $cfg['branding']['logo_path'] ?? '';
if(!$p || !file_exists($p)){
  header('Content-Type: image/svg+xml');
  readfile(__DIR__.'/default_logo.svg');
  exit;
}
$finfo = finfo_open(FILEINFO_MIME_TYPE);
header('Content-Type: '.finfo_file($finfo, $p));
readfile($p);
