import {Component,Input,Output,EventEmitter,OnChanges,OnDestroy,signal} from '@angular/core';
import {latestReviewPrompt,reviewCompletionTime} from './review-prompt';
@Component({selector:'fg-aftercare',standalone:true,templateUrl:'./aftercare.html',styleUrl:'./aftercare.css'})
export class Aftercare implements OnChanges,OnDestroy {
 @Input() booking:any=null;
 @Input() bookings:any[]=[];
 @Input() promptDays=7;
 @Input() shortLabel='';
 @Input({required:true}) label!:(key:string)=>string;
 @Input({required:true}) timeLabel!:(booking:any)=>string;
 @Output() select=new EventEmitter<string>();
 latest=signal<any>(null);private expiry?:ReturnType<typeof setTimeout>;
 ngOnChanges(){this.updateReminder();}
 ngOnDestroy(){clearTimeout(this.expiry);}
 private updateReminder(){clearTimeout(this.expiry);const windowMs=this.promptDays*86400000;const b=this.booking?null:latestReviewPrompt(this.bookings,Date.now(),windowMs);this.latest.set(b);if(b)this.expiry=setTimeout(()=>this.updateReminder(),Math.min(2147483647,Math.max(1,reviewCompletionTime(b)+windowMs-Date.now())));}
}
