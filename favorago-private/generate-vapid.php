<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/vendor/autoload.php';
echo json_encode(Minishlink\WebPush\VAPID::createVapidKeys(),JSON_PRETTY_PRINT).PHP_EOL;
