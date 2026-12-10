import {AfterViewInit,Component,ElementRef,EventEmitter,Input,OnDestroy,Output,ViewChild} from '@angular/core';
import {StripeEmbedded} from './stripe-embedded';
@Component({selector:'fg-bank-modal',imports:[StripeEmbedded],template:`
<dialog #dialog class="bank-modal" aria-label="Stripe Connect" (cancel)="$event.preventDefault();closed.emit()">
 <header class="bank-modal-heading"><div><span>FavoraGo</span><h2>Stripe Connect</h2></div><button type="button" class="bank-modal-close" [attr.aria-label]="closeLabel" (click)="closed.emit()" autofocus>×</button></header>
 <div class="bank-modal-content"><fg-stripe-embedded [mode]="mode" [lang]="lang" [fetchSession]="fetchSession" (updated)="updated.emit()" (closed)="closed.emit()"/></div>
</dialog>`,styles:[`
:host{display:contents}:host dialog.bank-modal{position:fixed;inset:0;width:min(920px,calc(100vw - 32px));max-width:920px;max-height:calc(100dvh - 32px);height:auto;margin:auto;padding:0;border:1px solid #d7e5ef;border-radius:20px;background:#fff;box-shadow:0 24px 90px #102e5340;overflow:auto;overscroll-behavior:contain;box-sizing:border-box}:host dialog.bank-modal::backdrop{background:#102a4a80;backdrop-filter:blur(3px)}.bank-modal-heading{position:sticky;top:0;z-index:2;display:flex;align-items:center;justify-content:space-between;gap:16px;padding:18px 24px;border-bottom:1px solid #dfebf4;background:#fff}.bank-modal-heading span{font-size:12px;font-weight:700;letter-spacing:.07em;color:#367857}.bank-modal-heading h2{font-size:22px;color:#173b55;margin:5px 0 0;letter-spacing:-.02em}.bank-modal-close{display:grid;place-items:center;flex:0 0 42px;width:42px;height:42px;padding:0;border:1px solid #d4e5f2;border-radius:50%;background:#f1f7fc;color:#0069b5;font-size:28px;cursor:pointer}.bank-modal-close:focus-visible{outline:3px solid #67a8d6;outline-offset:2px}.bank-modal-content{padding:0 24px 20px;min-width:0}@media(max-width:600px){:host dialog.bank-modal{width:calc(100vw - 16px);max-height:calc(100dvh - 16px);border-radius:16px}.bank-modal-heading{padding:14px 16px}.bank-modal-content{padding:0 10px 10px}}
`]})
export class BankModal implements AfterViewInit,OnDestroy{
 @Input() mode:'onboarding'|'management'='management';@Input() lang='de';@Input() closeLabel='';@Input({required:true}) fetchSession!:()=>Promise<any>;
 @Output() updated=new EventEmitter<void>();@Output() closed=new EventEmitter<void>();
 @ViewChild('dialog',{static:true}) dialog!:ElementRef<HTMLDialogElement>;
 private previousOverflow='';private opener:HTMLElement|null=null;
 ngAfterViewInit(){this.opener=document.activeElement instanceof HTMLElement?document.activeElement:null;this.previousOverflow=document.body.style.overflow;document.body.style.overflow='hidden';this.dialog.nativeElement.showModal();}
 ngOnDestroy(){this.dialog.nativeElement.close();document.body.style.overflow=this.previousOverflow;if(this.opener?.isConnected)this.opener.focus();}
}
