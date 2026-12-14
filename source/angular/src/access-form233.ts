import {Component, Input} from '@angular/core';
import {FormsModule} from '@angular/forms';
import type {App} from './app';
import {OwnCar233} from './own-car233';

// Keep account details and their validation together, loaded when the dialog opens.
@Component({
  selector:'fg-access-form233',
  standalone:true,
  imports:[FormsModule,OwnCar233],
  styles:':host{display:block;min-width:0}',
  template:`
    <form ngNativeValidate (ngSubmit)="app.login()">
      @if(app.register()){
        <fieldset class="signup-role">
          <legend>{{app.t('signupPurpose')}}</legend>
          <label [class.selected]="app.signupRole==='customer'">
            <input type="radio" name="signupRole" value="customer" [(ngModel)]="app.signupRole" (ngModelChange)="app.signupOwnCar=null">
            <span><b>{{app.t('signupCustomer')}}</b><small>{{app.t('signupCustomerHint')}}</small></span>
          </label>
          <label [class.selected]="app.signupRole==='provider'">
            <input type="radio" name="signupRole" value="provider" [(ngModel)]="app.signupRole">
            <span><b>{{app.t('signupProvider')}}</b><small>{{app.t('signupProviderHint')}}</small></span>
          </label>
        </fieldset>
        @if(app.signupRole==='provider'){
          <fg-own-car233 scope="signup" [lang]="app.lang()" [(value)]="app.signupOwnCar"/>
        }
        <label>{{app.t('name')}}<input name="name" [(ngModel)]="app.authFields.name" required autocomplete="name" maxlength="100"></label>
        <label>{{app.t('referralCode')}} · {{app.t('referralOptional')}}
          <input name="referralCode" [(ngModel)]="app.referralCode" maxlength="20" autocomplete="off" aria-describedby="signup-referral-help">
        </label>
        <small id="signup-referral-help">{{app.t('referralSignupHelp')}}</small>
      }
      <label>{{app.t('email')}}<input name="email" type="email" [(ngModel)]="app.authFields.email" required autocomplete="email"></label>
      <label for="auth-password">{{app.t('password')}}</label>
      <div class="password-row">
        <input id="auth-password" name="password" [type]="app.revealPassword()?'text':'password'" [(ngModel)]="app.authFields.password"
          required minlength="12" maxlength="128" [attr.aria-describedby]="app.register()?'password-rules':null"
          [attr.autocomplete]="app.register()?'new-password':'current-password'">
        <button type="button" aria-controls="auth-password" (click)="app.revealPassword.set(!app.revealPassword())">
          {{app.t(app.revealPassword()?'uxHide':'uxShow')}}
        </button>
      </div>
      @if(app.register()){<small id="password-rules">{{app.t('passwordHint')}}</small>}
      <button class="button primary full" [disabled]="app.busy()||!app.connected()">{{app.t(app.register()?'continue':'login')}}</button>
    </form>
  `
})
export class AccessForm233 {
  @Input({required:true}) app!:App;
}
