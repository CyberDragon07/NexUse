<?php
/**
 * NexUse — local configuration template.
 *
 * Copy this file to `config.local.php` and fill in the values for your machine.
 * `config.local.php` is git-ignored so credentials never reach the repository.
 */

return [
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'nexuse',
    'db_user' => 'root',
    'db_pass' => 'your-mysql-password-here',

    // Bank details for the "Donate to NexUse" dialog in the footer. Leave this
    // commented out and the dialog shows plainly fake sample details (all
    // zeros). Donation details are meant to be public,
    // so unlike the database password they are safe to commit.
    // 'donation' => [
    //     'account_name'   => 'NexUse',
    //     'account_number' => '',
    //     'bank'           => '',
    //     'branch'         => '',
    //     'swift'          => '',
    //     'reference'      => 'NEXUSE-DONATE',
    // ],

    // Outbound email — verification links and alerts to administrators.
    //
    //   'log'   write each email to storage/mail/ as a .eml file (no account needed)
    //   'smtp'  send for real. For Gmail:
    //             1. Turn on 2-Step Verification on the Google account.
    //             2. Google Account → Security → App passwords → create one for "NexUse".
    //             3. Paste the 16-letter password into smtp_password below.
    //           Needs PHP's openssl extension (XAMPP: enable extension=openssl in php.ini).
    'mail_driver'     => 'log',
    'smtp_host'       => 'smtp.gmail.com',
    'smtp_port'       => 587,          // 587 with 'tls', or 465 with 'ssl'
    'smtp_encryption' => 'tls',
    'smtp_username'   => 'your.address@gmail.com',
    'smtp_password'   => '',           // the App Password, never your Google password
    'mail_from'       => 'your.address@gmail.com',  // Gmail sends only as the account itself
    'mail_from_name'  => 'NexUse',

    // The full address of the site, used to build links inside emails. Needed
    // for emails sent by cron.php; the web pages can work it out themselves.
    'app_url' => 'http://localhost:8000',

    // Base URL path the app is served from. '' when served from the site root
    // (php -S localhost:8000), '/nexuse' when dropped into XAMPP's htdocs/nexuse.
    'base_url' => '',

    // Show PHP errors on screen. Turn off for a demo or deployment.
    'debug' => true,
];
