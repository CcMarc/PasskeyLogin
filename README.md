# Passkey Login for Zen Cart

![PasskeyLogin](https://socialify.git.ci/CcMarc/PasskeyLogin/image?custom_description=Passwordless+passkey+%28WebAuthn%29+sign+in+for+Zen+Cart&description=1&font=Inter&forks=1&issues=1&language=1&name=1&owner=0&pattern=Signal&pulls=1&stargazers=1&theme=Auto)

[![Version](https://badgen.net/badge/version/v1.0.7/0e8a16)](https://github.com/CcMarc/PasskeyLogin/blob/main/CHANGELOG.md) [![PHP](https://badgen.net/badge/php/8.0%2B/777BB4)](https://www.php.net/)
[![Zen Cart](https://badgen.net/badge/zen%20cart/2.1.0%2B/F6851F)](https://www.zen-cart.com/)
[![License](https://badgen.net/badge/license/GPL-2.0/blue)](https://github.com/CcMarc/PasskeyLogin/blob/main/LICENSE)
[![Last Commit](https://badgen.net/github/last-commit/CcMarc/PasskeyLogin/main)](https://github.com/CcMarc/PasskeyLogin/commits/main)
[![Release](https://badgen.net/github/release/CcMarc/PasskeyLogin)](https://github.com/CcMarc/PasskeyLogin/releases/latest)

Passwordless sign in with passkeys (WebAuthn / FIDO2) for Zen Cart 2.1+.

Customers add a passkey from their account page, then sign in with Face ID,
a fingerprint, Windows Hello, or a hardware security key. Passkeys are
phishing resistant: each one is cryptographically bound to your domain and
the private key never leaves the customer's device, so there is nothing for
an attacker to steal from the store database except a public key.

## How it presents

- **Login page**: no new buttons. The plugin uses WebAuthn conditional UI,
  so a customer's saved passkey appears inside the browser's own autofill
  when they tap the email field. Customers without a passkey see a page
  identical to stock.
- **My Account**: a Passkeys link is added to the account links, and
  customers without a passkey see a one time dismissible invitation banner
  (only when their device actually supports platform passkeys).
- **Passkeys page**: customers add, rename, and remove their passkeys.
- **Email**: the customer gets a short email when a passkey is added to
  their account, so one added by somebody else does not go unnoticed. You
  can switch it off in settings.
- **Admin**: a console under Extras with status, per customer lookup and
  removal (for lost or stolen devices), recent activity, a debug log tail,
  and a maintenance sweep. Settings live in Configuration > Passkey Login.

![The Passkeys page in My Account](images/passkeys-page.png)

![The email a customer gets when a passkey is added](images/email.png)

![The admin console](images/console.png)

## Requirements

- Zen Cart 2.1.0 or later (developed and tested on 2.2.3 — see
  [Compatibility](#compatibility))
- PHP 8.0 or later with the OpenSSL extension
- HTTPS (required by WebAuthn in every browser)

## Install

As with any plugin, install on a development or staging copy of your
store first.

1. Upload the `zc_plugins/PasskeyLogin/` folder into your store's
   `zc_plugins/` directory.
2. Admin > Modules > Plugin Manager > Passkey Login > Install.
3. That is all. The installer creates the tables and configuration group,
   and registers the admin pages.

To upgrade, upload the new version's folder next to the old one and choose
Upgrade in Plugin Manager.

To uninstall, use Plugin Manager. The configuration is removed; the data
tables are preserved (see [Data](#data)) so customers keep their passkeys if
you reinstall.

### Files and folders

Everything stays inside `zc_plugins/PasskeyLogin/`. Zen Cart loads the
Passkeys page, its template, and its language files from there, so nothing
is copied into your store and no extra write permissions are needed.

Versions before 1.0.5 copied five files into the store. The upgrade removes
them, along with the empty French or Japanese language folder they created
on stores without those languages.

A copy you edited is left in place, and Plugin Manager tells you which one:

- An edited template keeps working where it is.
- Edited wording no longer shows from its old place. Move the file as
  described under [Customizing the page](#customizing-the-page).
- An edited page controller, in `includes/modules/pages/passkey_settings/`,
  replaces the plugin's own page. It lacks the security fixes made since,
  such as the check of the store's address. Remove that folder unless you
  need it.

### Customizing the page

Use Zen Cart's normal override folders, which upgrades and uninstall do not
touch:

- Template: copy
  `zc_plugins/PasskeyLogin/v1.0.7/catalog/includes/templates/default/templates/tpl_passkey_settings_default.php`
  to `includes/templates/<your template>/templates/` and edit the copy.
- Wording: copy the page's `lang.passkey_settings.php` from the plugin's
  `catalog/includes/languages/<language>/` to
  `includes/languages/<language>/<your template>/` and edit the copy. The
  text of the email is in the same file.
- Look of the email: it uses your store's default email template. To give it
  its own, copy `email/email_template_default.html` to
  `email/email_template_passkey_added.html` and edit the copy.

A copy of the page controller in
`includes/modules/pages/passkey_settings/` replaces the plugin's own, so it
would miss later fixes. Remove that folder unless you need it.

## Works with

- **One Page Checkout (OPC)** — developed and tested alongside OPC,
  including guest checkout. OPC guest checkout shares a single guest
  customer account; a passkey on that account would act as a shared key
  to every guest session, so this plugin blocks the guest account in
  depth: the nudge never shows in guest sessions, the settings page
  requires a real login, the registration and login endpoints reject the
  guest account server side, and the installer plus the admin sweep
  delete any guest rows that ever appear. A guest who signs in with a
  passkey in the middle of the checkout continues with their own account
  and their cart. OPC is NOT required — the plugin works the same on
  stores without it.
- **SEO / URL rewriters** — the ceremony endpoints deliberately call
  `index.php?main_page=...` directly, so pretty-URL rewriters that drop
  query parameters do not break passkey sign in.
- **Any template** — no template edits. The login and account
  enhancements are injected at a core notifier point, and all injected UI
  is self-contained inline styling. On My Account the link joins the
  existing list of account links on Zen Cart's own templates and on ZCA
  Bootstrap. A template without such a list gets it at the end of the page.
- **Your existing sign in options** — passkeys are added alongside
  password login, not instead of it. Customers who never add a passkey
  see no change, and password sign in remains the recovery path for a
  lost device.

## Relying Party ID and staging

By default the plugin derives the registrable domain from your store URL,
so `alpha.example.com` and `www.example.com` share `example.com` passkeys:
a passkey added on production works on staging and the other way around.

A store at an address such as `example.co.uk` or `example.com.au` keeps its
full name, because browsers refuse passkeys for an ending such as `co.uk`.
For rarer endings the admin console asks your browser, and tells you when
you have to set the Relying Party ID override in settings.

A store on a subdomain of a domain you do not own, such as
`store.example-host.com`, should set the override to its own full host name.

### Which addresses are accepted

Sharing passkeys across a domain does not mean accepting them from anywhere
on it. Each store accepts a passkey only from its own address (the one in
`configure.php`), with or without `www`, so another site on the same domain
cannot pass a customer's sign in through to yours. A Relying Party ID set in
settings is accepted as an address too.

If customers also reach the same store at other host names of that domain,
list them under Additional Store Addresses in settings.

## Behind a proxy or CDN

Passkey requests are capped at 120 an hour per IP address, and each view of
the login page uses one. That works when Zen Cart knows the visitor's own
address. When it sees the address of a proxy instead, all customers share
one allowance, and once it is used up, the login page stops offering
passkeys for a while. The admin console shows a note when that is so.

- Zen Cart 2.2.3 and later: list the proxy under `TRUSTED_PROXIES` in both
  `configure.php` files.
- Zen Cart 2.1.0 to 2.2.2 take the visitor's address from the
  `X-Forwarded-For` header. If your proxy does not send it, let the web
  server restore the address, for example with Apache's `mod_remoteip`.
- If neither is possible, raise the cap in settings, or set it to 0.

## Data

Four tables, all PRESERVED on uninstall so customers keep their passkeys
across reinstalls: `passkey_credentials` (public keys only), `passkey_optout`
(nudge dismissals), `passkey_audit` (event log with the visitor's IP address,
kept for 90 days), and `passkey_challenges` (ceremony challenges, each accepted
once and for ten minutes, kept for an hour). Older rows are removed
automatically as passkeys are used, and by the maintenance sweep in the admin
console.

## License and library

Passkey Login is licensed under the GPL v2, included as [LICENSE](LICENSE).

Server side verification uses the vendored lbuchs/WebAuthn library (MIT,
license included at `catalog/lib/WebAuthn/LICENSE`).

## Compatibility

| Zen Cart | Status |
| -------- | ------ |
| 2.2.2, 2.2.3 | Developed and tested here, including live production use |
| 2.1.0, 2.1.1 | Tested on development stores |
| 2.2.0, 2.2.1 | Should work, not tested separately |
| 2.0.x and earlier | Not supported. On 2.0.x the installer stops with a message |

### Customer devices and browsers

Passkeys are a browser and operating system feature, so what each
customer can do depends on their hardware:

- Creating and using a passkey directly on a device requires iOS 16+
  (iPhone 8 or newer), Android 9+ with Google Play services, Windows
  10+ with Windows Hello, or macOS 13+ with Safari or Chrome.
- The QR code cross device flow (signing in on a computer with a
  passkey stored on a phone) additionally requires Bluetooth ON for
  both devices; the proximity check is part of the phishing protection
  and cannot be disabled. Phones that cannot update to iOS 16 /
  Android 9 (for example the iPhone 7 and earlier) show a connecting
  screen that never completes; that is a platform limit no website can
  work around.
- Login page suggestion (conditional UI): Chrome, Edge, and Safari
  show the passkey in the email field's autofill suggestions. Firefox
  does not yet implement conditional UI and cannot access Apple
  Passwords on macOS, so Firefox users will not see a passkey option
  on the login page; they continue signing in normally and nothing on
  the page breaks.
- The easiest first enrollment is directly on a supported phone: sign
  in with a password there, open My Account, then Passkeys, and add
  the passkey with the phone's own biometric. The QR flow is mainly
  for signing in on a computer afterwards.

Customers on unsupported devices simply keep using their password;
the login page shows them nothing new.

## Translations

All customer facing text lives in the catalog language files and all
admin console text lives in
`zc_plugins/PasskeyLogin/v1.0.7/admin/includes/languages/english/extra_definitions/lang.passkey_login_admin.php`.
The English files are the canonical key list. Currently included:
English, French, Japanese.

To translate the admin console, copy that file to the matching
directory for your language (for example
`admin/includes/languages/french/extra_definitions/` or
`admin/includes/languages/japanese/extra_definitions/`) and translate
the values; the keys stay as they are. Strings that build sentences are
sprintf templates with the markup and punctuation inside the value, so
word order and punctuation are fully yours.

Contributed language files are welcome; open a pull request or attach
them to the support thread and they will ship with the plugin, credited
here and in the files themselves.

## Contributors

- piloujp: French and Japanese translations

## Support

This plugin is provided as-is, on a best-effort basis. There is no
guaranteed support or response time.

- Questions and general help: the
  [Zen Cart support thread](https://www.zen-cart.com/threads/207288)
  or [GitHub issues](https://github.com/CcMarc/PasskeyLogin/issues).
- Security reports: see [SECURITY.md](SECURITY.md) — please report
  privately, never in a public issue.

## Disclaimer

Provided as-is, without warranty of any kind, under the GPL (see
[LICENSE](LICENSE)). Authentication touches every customer, so test on a
development or staging copy before installing on a live store. You are
responsible for your own store, its data, and its backups.
