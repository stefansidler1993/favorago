// Preserve the original translated label; only substitute its variable X.
export function discountDuration(cycles:unknown,label:string):string {
 const n=Number(cycles);
 return Number.isInteger(n)&&n>=1&&n<=120?label.replace(/\bX\b/g,String(n)):label;
}
