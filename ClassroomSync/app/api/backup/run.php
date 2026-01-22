<?php
require_once __DIR__.'/../lib/common.php';
ensure_teacher_auth();
$cfg = load_server_config();
$ok = create_backup_zip($cfg['data_folder'], intval($cfg['backup_retention']));
json_response(['ok'=>$ok, 'started'=>date(DATE_ISO8601)]);
