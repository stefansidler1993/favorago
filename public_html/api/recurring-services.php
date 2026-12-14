<?php
// Keep the legacy cleaning_frequency field for existing booking/subscription snapshots.
function recurringServiceConfig():array {
 static $config=null;
 if($config===null)$config=json_decode(file_get_contents(__DIR__.'/recurring-services.json'),true,512,JSON_THROW_ON_ERROR);
 return $config;
}
function recurringServiceIds():array {
 global $cfg;
 return array_values(array_unique(array_merge(recurringServiceConfig()['services'],array_keys($cfg['rates']??[]))));
}
function supportsRecurringService(string $service):bool {return in_array($service,recurringServiceIds(),true);}
function recurringPackageNames(string $service):array {
 global $cfg;
 if(!supportsRecurringService($service))throw new InvalidArgumentException('invalid');
 $defaults=recurringServiceConfig()['package_names'][$service]??[];
 $prefix=['es'=>'Paquete mensual · ','en'=>'Monthly package · ','de'=>'Monatspaket · ','fr'=>'Forfait mensuel · ','it'=>'Pacchetto mensile · '];$names=[];
 foreach($prefix as $lang=>$text){$name=$cfg['service_names'][$service][$lang]??'';$names[$lang]=$name?$text.$name:($defaults[$lang]??$text.($cfg['service_names'][$service]['en']??$service));}
 return $names;
}
function recurringFrequencyValues():array {return ['weekly','fortnightly','monthly','once'];}
function normalizeFrequencyOptions(mixed $options):array {
 if(!is_array($options)||!array_is_list($options))throw new InvalidArgumentException('invalid');
 if(!$options)throw new InvalidArgumentException('frequencyOptionsRequired');
 foreach($options as $option)if(!is_string($option)||!in_array($option,recurringFrequencyValues(),true))throw new InvalidArgumentException('invalid');
 if(count(array_unique($options))!==count($options))throw new InvalidArgumentException('invalid');
 return array_values(array_intersect(recurringFrequencyValues(),$options));
}
function normalizeServiceFrequencySettings(mixed $value):array {
 if(!is_array($value)||array_diff(array_keys($value),['options','descriptions']))throw new InvalidArgumentException('invalid');
 $options=normalizeFrequencyOptions($value['options']??null);$raw=$value['descriptions']??[];
 if(!is_array($raw)||array_diff(array_keys($raw),recurringFrequencyValues()))throw new InvalidArgumentException('invalid');
 $descriptions=[];$langs=['de','en','fr','it','es'];
 foreach(recurringFrequencyValues() as $frequency){
  $translations=$raw[$frequency]??[];
  if(!is_array($translations)||array_diff(array_keys($translations),$langs))throw new InvalidArgumentException('invalid');
  foreach($langs as $lang){$text=$translations[$lang]??'';if(!is_string($text)||mb_strlen($text)>300)throw new InvalidArgumentException('invalid');$descriptions[$frequency][$lang]=trim($text);}
 }
 return ['options'=>$options,'descriptions'=>$descriptions];
}
function serviceFrequencySettings(string $service,array $details=[]):array {
 global $cfg;
 // A catalogue setting overrides the V193 global setting. Reading old data never rewrites it.
 if(array_key_exists('frequency_settings',$details))return normalizeServiceFrequencySettings($details['frequency_settings']);
 if(isset($cfg['service_frequency_settings'][$service]))return normalizeServiceFrequencySettings($cfg['service_frequency_settings'][$service]);
 return normalizeServiceFrequencySettings(['options'=>$cfg['recurring_frequencies'][$service]??recurringFrequencyValues()]);
}
function recurringFrequencySettings():array {
 $result=[];foreach(recurringServiceIds() as $service)$result[$service]=serviceFrequencySettings($service)['options'];return $result;
}
function bookingFrequencyEnabled(string $service,string $frequency):bool {
 if(!supportsRecurringService($service))return $frequency==='once';
 return in_array($frequency,serviceFrequencySettings($service)['options'],true);
}
function requireBookingFrequency(string $service,string $frequency):void {
 if(!bookingFrequencyEnabled($service,$frequency))throw new RuntimeException('frequencyUnavailable');
}
