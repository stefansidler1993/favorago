<?php
// Format only at display time. No ICU extension is required on cPanel.
function formatSwissFrancs(float $francs,bool $includeCurrency=true,string $lang='de'):string {
 [$decimal,$thousands,$prefix]=match($lang){
  'en'=>['.',',',true],
  'fr'=>[',',"\u{202F}",false],
  'es','it'=>[',','.',false],
  default=>['.','’',true]
 };
 $amount=number_format(abs($francs),2,$decimal,$thousands);
 $sign=($francs<0&&$amount!==('0'.$decimal.'00'))?'−':'';
 if(!$includeCurrency)return $sign.$amount;
 return $sign.($prefix?"CHF\u{00A0}".$amount:$amount."\u{00A0}CHF");
}
