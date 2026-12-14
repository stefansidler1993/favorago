<?php
function validate210_reviews(array $values): void {
 if($values['tip_min']>$values['tip_max'])throw new InvalidArgumentException('tip_min');
 $presets=array_map('trim',explode(',',$values['tip_presets']));
 if(count($presets)>6||count(array_unique($presets))!==count($presets))throw new InvalidArgumentException('tip_presets');
 foreach($presets as $value)if(!preg_match('/^(?:[1-9]\d?|100)$/D',$value))throw new InvalidArgumentException('tip_presets');
 if($values['reminder_hours']>0&&$values['reminder_hours']>=$values['prompt_days']*24)throw new InvalidArgumentException('reminder_hours');
}
