// The API remains authoritative, including when a second session validates the PIN.
export function vehicleInCustody(booking:any):boolean {
 const checks=booking?.details?.service_checks;
 return !!(booking?.details?.service_requirements?.answers?.transport==='pickup' && booking.details.service_requirements.driving && checks?.pickup?.verified_at &&
  checks.pickup.provider===booking.provider && !(checks.return?.provider===booking.provider && checks.return?.keys_returned===true));
}

export function returnedBeforeStart(booking:any):boolean {
 return booking?.details?.service_requirements?.answers?.transport==='pickup'
  && ['confirmed','onway'].includes(booking.status) && booking.details.service_checks?.return?.keys_returned===true;
}
