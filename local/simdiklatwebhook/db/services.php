<?php
defined('MOODLE_INTERNAL')||die();
$functions=[ 'local_simdiklatwebhook_send_progress'=>[
'classname'=>'local_simdiklatwebhook\\external\\push_progress',
'methodname'=>'send_progress',
'classpath'=>'local/simdiklatwebhook/classes/external/push_progress.php',
'description'=>'Receive progress events and forward to Simdiklat.',
'type'=>'write','ajax'=>true]];
