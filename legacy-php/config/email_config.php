<?php
/**
 * Email configuration for ILitMySport.
 * Emails are sent from three addresses:
 *   - registrations@ilitmysport.com  (registration success)
 *   - info@ilitmysport.com            (login credentials, promotional)
 *   - reports@ilitmysport.com         (saved reports)
 *
 * Option 1: PHP mail() (default) – set use_smtp to false or leave unset.
 * SMTP: if your server requires logging in as each address, smtp_credentials are used per type.
 */
return [
    'use_smtp'    => true,
    'smtp_host'   => 'mail.ilitmysport.com',
    'smtp_port'   => 465,
    'smtp_secure' => 'ssl',
    'smtp_user'   => 'registrations@ilitmysport.com',
    'smtp_pass'   => 'sportzNXT123',
    'smtp_credentials' => [
        'registrations' => ['user' => 'registrations@ilitmysport.com', 'pass' => 'sportzNXT123'],
        'info'          => ['user' => 'info@ilitmysport.com', 'pass' => 'sportzNXT123'],
        'reports'       => ['user' => 'reports@ilitmysport.com', 'pass' => 'sportzNXT123'],
    ],
    'from_names'  => [
        'registrations' => 'ILitMySport Registrations',
        'info'          => 'ILitMySport',
        'reports'       => 'ILitMySport Reports',
    ],
    'from_addresses' => [
        'registrations' => 'registrations@ilitmysport.com',
        'info'          => 'info@ilitmysport.com',
        'reports'       => 'reports@ilitmysport.com',
    ],
];
