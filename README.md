# M² Construction (North West) Ltd – website

A static HTML/CSS/JS site, plus two small PHP scripts: one for the gallery upload page and one for the
contact form. Built for Ubuntu + Apache. There's no build step and no database.

```
index.html          Home: hero, services, recent work, about, contact form
gallery.html        Full photo gallery with category filters and a full-screen viewer
thanks.html         Shown after the contact form is sent
contact.php         Emails contact-form enquiries (and logs them as a backup)
admin/index.php     Password-protected page for Marc and Mark to add, reorder and remove photos
data/gallery.json   The gallery list (the admin page edits this for you)
images/gallery/     Gallery photos (placeholders included – delete them once real photos are in)
css/, js/           Styling and scripts
deploy/             Apache config (not served to visitors)
```

## 1. Preview on your computer

```
php -S localhost:8000 deploy/dev-router.php
```

Open http://localhost:8000, and http://localhost:8000/admin/ for the upload page. On the real server,
the admin page refuses to run unless Apache's password protection is in place. The dev router skips
that check for local testing only.

## 2. Edit the content

Search for `EDIT:` in `index.html`, `contact.php` and `deploy/apache-m2-site.conf`. Main items:
services list, hero/about text, towns covered, a team or van photo, and your domain.

## 3. Put it on your server (Ubuntu + Apache)

```bash
# PHP with image support (skip anything already installed)
sudo apt update
sudo apt install php libapache2-mod-php php-gd php-mbstring apache2-utils
sudo a2enmod headers expires

# Site files
sudo mkdir -p /var/www/m2-site /var/www/m2-private
sudo rsync -a --exclude README.md ./ /var/www/m2-site/      # run from this folder

# Apache may write ONLY to the gallery list, the photo folder and the private folder
sudo chown -R root:root /var/www/m2-site
sudo chown www-data:www-data /var/www/m2-site/data /var/www/m2-site/data/gallery.json \
                             /var/www/m2-site/images/gallery /var/www/m2-private
sudo chown www-data:www-data /var/www/m2-site/images/gallery/*

# Admin passwords (one login each; you'll be asked to type a password)
sudo htpasswd -cB /var/www/m2-private/.htpasswd marc     # -c only the first time
sudo htpasswd -B  /var/www/m2-private/.htpasswd mark

# Virtual host
sudo cp deploy/apache-m2-site.conf /etc/apache2/sites-available/m2-site.conf
sudo nano /etc/apache2/sites-available/m2-site.conf      # replace example.co.uk
sudo a2ensite m2-site
sudo apachectl configtest && sudo systemctl reload apache2
```

If you use PHP-FPM rather than mod_php, set `upload_max_filesize = 25M` and `post_max_size = 30M`
in the FPM `php.ini` instead, then restart php-fpm.

Point your domain's DNS A record (and `www`) at the server's IP, then add the certificate (next section).

## 4. HTTPS: Let's Encrypt and Cloudflare

You don't have to choose. The most secure setup uses both:

1. **Now: Let's Encrypt on the server.**
   ```
   sudo apt install certbot python3-certbot-apache
   sudo certbot --apache -d example.co.uk -d www.example.co.uk
   ```
   Choose "redirect" when asked. Renewal is automatic (`sudo certbot renew --dry-run` to check).
   Do this **before** switching on Cloudflare's proxy (the orange cloud) – it's simplest that way.

2. **Later: Cloudflare in front.** Move the domain's nameservers to Cloudflare, turn the proxy on,
   and set **SSL/TLS mode to "Full (strict)"**. Visitors get Cloudflare's certificate, and the link from
   Cloudflare to your server stays encrypted and verified with the Let's Encrypt one. Renewals keep
   working through the proxy.

   Avoid **"Flexible"** mode: it leaves the Cloudflare-to-server connection unencrypted, which would
   send the admin password in plain text, and it often causes redirect loops.

   Optional extras once on Cloudflare:
   - Restore real visitor IPs in Apache logs with `mod_remoteip`. `contact.php` already reads
     Cloudflare's `CF-Connecting-IP` header.
   - Instead of Let's Encrypt, you can use a free Cloudflare **Origin Certificate** (valid for 15 years,
     no renewals). The catch is that only Cloudflare trusts it, so you can't turn the proxy off later
     without swapping certificates.
   - Firewall: once everything works through Cloudflare, you can allow ports 80/443 only from
     Cloudflare's IP ranges.

## 5. Adding gallery photos

Go to **https://your-domain/admin/**, log in, choose a photo, give it a title and category, and press
**Add to gallery**. It works from a phone on site.

- Photos are resized to 1800px and re-saved as JPEG, which also removes the hidden GPS location
  phones add. That matters because a photo of a customer's home shouldn't reveal its address.
- New photos go first. Use the Move up/down buttons to reorder.
- **Remove** deletes the photo from the site and the server.
- Delete the six placeholder entries once real photos are in.

## 6. Contact form email

`contact.php` uses PHP's `mail()`, which needs the server to be able to send email. Most VPSs can't
deliver mail reliably on their own: port 25 is often blocked, and messages land in spam. The easy fix is
to relay through a real mailbox with **msmtp**:

```bash
sudo apt install msmtp msmtp-mta
sudo nano /etc/msmtprc
```

```
defaults
auth on
tls on
tls_trust_file /etc/ssl/certs/ca-certificates.crt
logfile /var/log/msmtp.log

account default
host smtp.mail.yahoo.com        # or your new domain's mail provider
port 465
tls_starttls off
from website@YOUR-DOMAIN.co.uk  # must match an address your provider lets you send as
user m2construction.nw@yahoo.com
password YOUR-APP-PASSWORD      # Yahoo: Account security → Generate app password
```

```bash
sudo chown root:www-data /etc/msmtprc && sudo chmod 640 /etc/msmtprc
sudo touch /var/log/msmtp.log && sudo chown www-data /var/log/msmtp.log
```

With Yahoo, the `from` address usually has to be the Yahoo address itself. Set `FROM_EMAIL` in
`contact.php` to match. Every enquiry is also appended to `/var/www/m2-private/enquiries.log`, so
nothing is lost while you're setting email up.

## 7. Updating the site later

Edit the files locally, then `rsync` them up again, but **exclude** `data/gallery.json` and
`images/gallery/` so you don't overwrite photos added through the admin page:

```
rsync -a --exclude README.md --exclude data/gallery.json --exclude images/gallery/ ./ user@server:/var/www/m2-site/
```

Back up `/var/www/m2-site/data` and `/var/www/m2-site/images/gallery` now and then. Those are the only
parts that change on the server.
