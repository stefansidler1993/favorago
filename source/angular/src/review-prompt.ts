export const REVIEW_PROMPT_WINDOW=7*24*60*60*1000;
export function reviewCompletionTime(b:any):number {
 for(const value of [b.details?.confirmed_at,b.details?.completed_at,b.details?.completed_reported_at,b.end_at]){const time=Number(value);if(Number.isFinite(time)&&time>0)return time;}
 const date=typeof b.date==='string'?Date.parse(b.date):NaN;return Number.isFinite(date)&&date>0?date:0;
}
// Reminder lifetime is separate from the customer's ability to submit a review.
export function latestReviewPrompt(bookings:any[],now:number,windowMs=REVIEW_PROMPT_WINDOW):any|null {
 return bookings.filter(b=>b.status==='completed'&&!b.details?.review).filter(b=>{const at=reviewCompletionTime(b);return at>0&&at<=now&&now-at<windowMs;}).sort((a,b)=>reviewCompletionTime(b)-reviewCompletionTime(a)||String(a.id).localeCompare(String(b.id)))[0]||null;
}
