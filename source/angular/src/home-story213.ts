import {Component,Input} from '@angular/core';
import type {App} from './app';
import {faq210} from './general210';
import topics from './help-topics.json';

// Keep homepage answers in sync with Help, including disabled topics and new entries.
const questions = ['match','time','pay'].flatMap(id=>topics.filter(topic=>topic.id===id));

@Component({
 selector:'fg-home-story213',
 standalone:true,
 templateUrl:'./home-story213.html',
 styleUrl:'./home-story213.css'
})
export class HomeStory213 {
 @Input({required:true}) app!:App;
 t(key:string){return this.app.t(key);}
 faq(){
  return faq210(questions,this.app.lang(),key=>this.t(key))
    .filter(row=>row.question?.trim()&&row.answer?.trim()).slice(0,5);
 }
}
