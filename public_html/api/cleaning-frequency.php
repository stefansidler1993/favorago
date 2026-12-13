<?php
require_once __DIR__ . '/recurring-services.php';
function cleaningFrequency(string $service, mixed $value, string $lang): ?array {
 if(!supportsRecurringService($service)){if($value!=='once')throw new InvalidArgumentException('invalid');return null;}
 $values=['once','weekly','fortnightly','monthly'];
 if(!is_string($value)||!in_array($value,$values,true))throw new InvalidArgumentException('invalid');
 $all=json_decode(file_get_contents(__DIR__.'/cleaning-frequency.json'),true,512,JSON_THROW_ON_ERROR);$labels=$all[$lang]??$all['en'];
 return ['value'=>$value,'text'=>$labels[0].': '.$labels[array_search($value,$values,true)+1].'. '.$labels[6]];
}
