import {Component,Input,Output,EventEmitter} from '@angular/core';
import {Icon} from './icon';
@Component({selector:'fg-booking-card',standalone:true,imports:[Icon],templateUrl:'./booking-card.html',styleUrls:['./agenda212.css','./booking-card.css']})
export class BookingCard {
 @Input({required:true}) booking:any;
 @Input({required:true}) label!:(key:string)=>string;
 @Input() time='';@Input() amount='';@Input() status='';@Input() reviewable=false;
 @Output() detail=new EventEmitter<string>();@Output() review=new EventEmitter<string>();
}
