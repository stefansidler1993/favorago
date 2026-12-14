<?php
// Called after locking the customer row: retries are scoped to their purchase, not the whole account.
function blockingPackageEnrollment(string $owner,string $package,array $plan,int $first):array|false {
 $args=[$owner,$package];
 if(!empty($plan['source_booking'])){
  // A new quote/version must not start a second subscription for the same source booking.
  $scope="(package=? OR JSON_UNQUOTE(JSON_EXTRACT(data,'$.plan.source_booking'))=?)";
  $args[]=$plan['source_booking'];
 }else{
  // Catalogue purchases with different first visits are separate subscriptions.
  $scope="(package=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.first_date'))=?)";
  $args[]=gmdate('c',$first);
 }
 return query("SELECT * FROM recurring_enrollments WHERE owner=? AND status NOT IN ('canceled','expired','incomplete_expired') AND $scope ORDER BY created DESC,id DESC LIMIT 1 FOR UPDATE",$args)->fetch();
}
