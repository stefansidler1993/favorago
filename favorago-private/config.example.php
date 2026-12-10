<?php
// Copy outside public_html as ~/favorago-private/config.php. Never commit real secrets.
return [
    // 32 random bytes in base64; keep stable and private to decrypt bank details.
    'bank_details_key' => '',
    // Public pk_test_ / pk_live_ key from the SAME Stripe account and environment.
    'stripe_publishable_key' => '',
 'origin' => 'https://www.favorago.ch',
 'db_host' => 'localhost', 'db_port' => 3306,
 'db_name' => 'CPANEL_DATABASE', 'db_user' => 'CPANEL_USER', 'db_password' => '',
 'stripe_secret' => '', 'stripe_webhook_secret' => '',
 'payments_enabled' => false, 'twint_enabled' => false,
 // Explicit approval of your real business rates is required before enabling checkout.
 'rates_approved' => false,
 'rates' => ['cleaning'=>45,'assembly'=>55,'shopping'=>35,'garden'=>49,'pets'=>29,'digital'=>59,'admin'=>45,'companionship'=>35,'custom'=>0],
 // User IDs of pre-created administrator accounts, copied from the users table.
 'admin_user_ids' => [],
 'require_provider_approval' => true,
 'commission_percent' => 30,
    'cash_enabled' => false,
 'disabled_services' => [],
 // SMS is required for new registrations. Configure Twilio Verify before enabling signup.
 'twilio_sid' => '', 'twilio_token' => '', 'twilio_verify_service' => '',
 'sms_daily_limit' => 100,
 // SMTP credentials from your mail provider; enable cron worker for delivery.
 'smtp_host' => '', 'smtp_port' => 587, 'smtp_user' => '', 'smtp_password' => '', 'smtp_from' => '',
 'vapid_subject' => 'mailto:support@favorago.ch', 'vapid_public_key' => '', 'vapid_private_key' => '',
 'stripe_api_version' => '2026-11-18.endive', 'stripe_connect_webhook_secret' => '',
 'connect_enabled' => false,
 // Set only after reviewing and accepting platform responsibilities in Stripe Dashboard.
 'connect_responsibilities_accepted' => false,
 // Legacy setting: payouts now always require an approved withdrawal request.
 'automatic_transfers_enabled' => false,
 'invoicing_enabled' => false, 'tax_enabled' => false, 'identity_enabled' => false,
 'billing_enabled' => false,
 // Published recurring prices configured in your Stripe account. No plans are invented.
 'billing_plans' => [], // [['id'=>'plan-name','name'=>'Plan description and price','price_id'=>'price_...']]
 'terminal_enabled' => false, 'terminal_readers' => [], // ['tmr_...']

];
