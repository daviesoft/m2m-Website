<?php
/**
 * Contact form handler – emails enquiries to the business.
 * Needs the server to be able to send mail (see README "Contact form email").
 * Every enquiry is also saved to a log outside the website folder, so nothing is lost if email fails.
 */
declare(strict_types=1);

const TO_EMAIL = 'm2construction.nw@yahoo.com';
const FROM_EMAIL = 'website@YOUR-DOMAIN.co.uk';        // EDIT: an address on your domain
const LOG_FILE = '/var/www/m2-private/enquiries.log';  // EDIT if your private folder differs

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.html#contact'); exit; }

// Spam trap: real people never fill in the hidden "company" field.
if (!empty($_POST['company'])) { header('Location: thanks.html', true, 303); exit; }

$clean = fn(string $k, int $max) => mb_substr(trim(str_replace(["\r", "\0"], '', (string)($_POST[$k] ?? ''))), 0, $max);
$name = $clean('name', 100);
$phone = $clean('phone', 40);
$email = $clean('email', 120);
$job = $clean('job', 40);
$message = $clean('message', 4000);

if ($name === '' || $phone === '' || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
    http_response_code(400);
    exit('Please go back and fill in your name, phone number and a valid email address.');
}

$body = "New enquiry from the website\n\n"
      . "Name:  $name\nPhone: $phone\nEmail: " . ($email ?: '-') . "\nJob:   $job\n\n$message\n\n"
      . 'Sent ' . date('D j M Y H:i') . ' from ' . ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '?') . "\n";

$headers = ['From' => 'M2 Website <' . FROM_EMAIL . '>', 'Content-Type' => 'text/plain; charset=UTF-8'];
if ($email !== '') { $headers['Reply-To'] = $email; }

$name1 = str_replace("\n", ' ', $name);
$sent = @mail(TO_EMAIL, "Website enquiry: $job – $name1", $body, $headers);

@file_put_contents(LOG_FILE, str_repeat('-', 40) . "\n" . ($sent ? '' : "[EMAIL FAILED]\n") . $body, FILE_APPEND | LOCK_EX);

header('Location: thanks.html', true, 303);
