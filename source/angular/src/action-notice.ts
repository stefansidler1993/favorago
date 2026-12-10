import {Component,Input,Output,EventEmitter} from '@angular/core';
@Component({selector:'fg-action-notice',template:`
@if(busy||error||success){<aside class="action-notice" [class.failed]="!busy&&!!error" [class.done]="!busy&&!error&&success" [attr.aria-busy]="busy">
 <span class="notice-symbol" [class.spinning]="busy" aria-hidden="true">{{busy?'':error?'!':'✓'}}</span>
 <div class="notice-copy">@if(!busy&&error){<p role="alert">{{error}}</p>}@else{<p role="status" aria-live="polite" aria-atomic="true">{{busy?loading:message}}</p>}</div>
 @if(!busy){<button type="button" (click)="dismiss.emit()" [attr.aria-label]="closeLabel">×</button>}
</aside>}`,styles:[`
.action-notice{position:fixed;right:24px;bottom:24px;z-index:10000;display:flex;align-items:flex-start;gap:12px;width:min(440px,calc(100vw - 32px));box-sizing:border-box;padding:16px;border:1px solid #b9d8ef;border-radius:16px;background:#f5faff;box-shadow:0 12px 38px #123c5a26;color:#17486b;font:14px/1.5 Arial,sans-serif}.action-notice.done{border-color:#b8ddc5;background:#f2fbf5;color:#23653c}.action-notice.failed{border-color:#efc1bd;background:#fff7f6;color:#98372f}.notice-symbol{display:grid;place-items:center;flex:0 0 25px;height:25px;font-weight:700;font-size:18px}.notice-symbol.spinning{box-sizing:border-box;border:3px solid #c8e0ef;border-top-color:#0069b5;border-radius:50%;animation:notice-spin .85s linear infinite}.notice-copy{flex:1;min-width:0;max-height:30vh;overflow:auto}.notice-copy p{margin:0;white-space:pre-wrap;overflow-wrap:anywhere;color:inherit;font:inherit}.action-notice button{flex:0 0 32px;height:32px;margin:-4px -4px 0 0;padding:0;border:0;border-radius:8px;background:transparent;color:inherit;font-size:24px;cursor:pointer}.action-notice button:hover{background:#123c5a0c}.action-notice button:focus-visible{outline:3px solid #2475b8;outline-offset:2px}@keyframes notice-spin{to{transform:rotate(360deg)}}@media(max-width:600px){.action-notice{right:16px;bottom:calc(16px + env(safe-area-inset-bottom));padding:14px}}@media(prefers-reduced-motion:reduce){.notice-symbol.spinning{animation:none}}
`]})
export class ActionNotice{
 @Input() busy=false;@Input() error='';@Input() success=false;@Input() message='';@Input() loading='';@Input() closeLabel='';@Output() dismiss=new EventEmitter<void>();
}
