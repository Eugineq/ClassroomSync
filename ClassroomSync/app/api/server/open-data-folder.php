<?php
require_once __DIR__.'/../lib/common.php';
ensure_teacher_auth();
$dir = get_data_folder();
// Open in Explorer on the server (Windows only)
popen('cmd /c start "" "'.str_replace('/', '\\', $dir).'"', 'r');
json_response(['ok'=>true]);
