# Passkey Login — Changelog

File headers (`@version` / `@updated`) record the release that LAST MODIFIED
each file, not the current release — same convention as Zen Cart core.

## v1.0.8 (12-26-2026)

- Fixed: passkeys did not work with v1.0.7 on a store at a South African address without `www`, such as `example.co.za`. Its Relying Party ID was `co.za`, which browsers refuse. The store gets its own name back, and passkeys that customers saved with v1.0.6 work again. If you entered your domain under Relying Party ID Override, it can stay there. The list now has every country that publicsuffix.org names for these endings.
- After a passkey sign in that was refused, the login page offers passkeys again. Before, the customer had to reload the page.
- When the answer to a passkey sign in is lost on the way, the customer now sees the usual message.
- An email template of your own that shows the customer's or the store's name gets it with special characters escaped.

## v1.0.7 (12-25-2026)

- In most cases the login page no longer closes a passkey box that is open. It renews its request every four minutes, and that cut off a customer who was in the middle of a sign in at that moment, for example with a passkey on a phone. Now the renewal waits, and the store accepts a sign in for ten minutes instead of five, as the WebAuthn standard recommends.
- Fixed: v1.0.6 took a few ordinary domains, such as `net.de` and `com.eu`, for shared endings like `co.uk`. A store at the www address of such a domain got a new Relying Party ID, so the passkeys its customers had saved stopped working. The list now follows publicsuffix.org, and these stores get their earlier ID back. If you entered that ID under Relying Party ID Override, it can stay there. A passkey that was added to such a store with v1.0.6 has to be added again.
- Passkeys now work without any setting at more shared endings, such as `or.at`.
- A store or customer name with an `&` now shows correctly in the email about a new passkey and in the browser's passkey box. Zen Cart 2.1.0 to 2.2.2 save such a name with `&amp;`, and customers saw that.
- After a sign in with a passkey, the browser's address no longer shows `&amp;` in place of `&`.
- The manifest names the oldest Zen Cart version, for the check that Zen Cart 3.0.0 adds.

## v1.0.6 (12-24-2026)

- Customers now get a short email when a passkey is added to their account, so that one added by somebody else does not go unnoticed. It comes in English, French and Japanese, and the wording is in the plugin's language files. To switch it off, use the new setting Email the Customer When a Passkey Is Added.
- Passkeys now work without any setting on a store at an address such as `example.co.uk` or `example.com.au`. Before, such a store had to set the Relying Party ID by hand.
- Passkeys now work on a store whose address in `configure.php` has capital letters. Chrome and Edge refused them.
- The admin console now tells you when browsers refuse passkeys for your domain, when Zen Cart sees the address of a proxy instead of the visitor's, so that all customers share the hourly cap, and when the store uses its own copy of the Passkeys page.
- A login page left open in the background no longer uses up the hourly cap.
- Upgrade: the messages about edited files left in the store now say what to do. An edited page misses security fixes until its folder is removed, edited wording has to move to another folder, and an edited template keeps working.
- On Zen Cart 2.0.x the installer now stops with the message that v1.0.5 announced, not with an error page.
- Uninstall now also removes the access that admin profiles were given to the plugin's two pages.

## v1.0.5 (12-23-2026)

- My Account: the Passkeys link and the invitation now also appear on the ZCA Bootstrap template. On other templates, the link joins the list that holds the account links, or goes at the end of the page when there is no such list.
- A long passkey name in Japanese, French or any other language with accented characters is now saved whole, up to 80 characters. It used to be cut in the middle of a character, which stopped the page with a database error.
- The activity log and the sign in challenges are now pruned automatically, after 90 days and one hour, as the README says. The maintenance sweep clears expired challenges too. The upgrade adds a key to the activity log so this stays fast on a large store.
- The Passkeys page, its template and its language files now load from inside the plugin. Nothing is copied into the store, and uninstall leaves no files or language folders behind. The upgrade removes the copies earlier versions made, except any that were edited.
- Security: a passkey is now accepted only from the store's own address, with or without www, and no longer from other subdomains of the same domain. If customers reach your store at more than one host name, list the others under the new Additional Store Addresses setting.
- Security: the session is now always renewed when a customer signs in with a passkey.
- The limit on passkeys per customer now holds when two are added at the same moment.
- The plugin no longer runs database queries on storefront pages other than login and My Account.
- The installer now stops with a message on Zen Cart versions before 2.1.0, and 2.1.1 was added to the supported versions.
- Added the full text of the GPL v2 as `LICENSE`.

## v1.0.4 (12-22-2026)

- Accessibility: the box for renaming a saved passkey on the Passkeys page now has a name that screen readers announce ("Passkey name"), in English, French and Japanese. Nothing visible changes.
- Zen Cart 2.2.3 added to the compatible versions in the manifest and README.

## v1.0.3 (10-11-2026)

- Fixed the shopping cart's Continue Shopping link (and any other `zen_back_link()`) pointing at the Passkeys page after a visit to the login page. The background passkey requests sent by the login page (sign in options and verification) and by the account page's invitation banner (dismiss) are now removed from Zen Cart's navigation history, the same way core handles its popup pages, so the back link returns to the page the customer was actually on. Requests made from the Passkeys page itself are unchanged.

## v1.0.2 (10-06-2026)

- Added a generic `NOTIFY_PASSKEY_LOGIN_RESULT` notifier for passkey authentication outcomes. Observers can subscribe to success and failure events without modifying the plugin or adding dependencies on other modules.
- Reports options-stage failures and verification-stage successes/failures with stable reason codes and a customer ID when known. Successful generation of passkey options is **not** a successful login.
- The hook passes no passwords, challenges, credentials, signatures, security tokens, or session cookies; existing authentication checks and browser responses are unchanged.
- After a passkey sign-in, the customer returns to the page that sent them to login only when it is a regular storefront page. Sign-in pages, popups, quick views and AJAX endpoints are skipped, and the fallback is now the store home page instead of My Account.
- Added direct-access guards to every plugin file that loads only through Zen Cart, including the admin files, installer, published page files and language files.
- The Zen Cart plugin library ID changed from 2252 to 2450, and `pluginId` in `manifest.php` now matches. Copies installed before October 6, 2026 carry the old ID and will not show update notices in Plugin Manager until the current release is downloaded and its files replace the installed ones.

## v1.0.1 (08-27-2026)

- FIX: the admin console's Open Settings link used a configuration URL
  pattern core does not support (`action=locate`), which fell through
  to the configuration page while core's `init_templates.php` logged a
  PHP warning about the missing `gID` parameter on PHP 8. The link now
  looks up the plugin's configuration group and links it directly with
  `gID`, the way core navigates.
- MAINT: contributed language file headers normalized to the project
  header format with correct version and date stamps, with the
  contributor noted in each file; README gains a Contributors section
  and lists the included languages.
- I18N: French and Japanese language files added for the admin console,
  configuration labels, catalog, and the passkey settings page.
- I18N: the console's status sentence and the customer lookup id are
  now full sprintf templates (markup and punctuation inside the language
  constant), so languages with different word order or punctuation, such
  as Japanese, can translate them naturally.
- I18N: the admin console previously had its English text hardcoded;
  every string the console displays now comes from language constants in
  the admin extra_definitions language file, so translations can be
  added as additional language files without touching code. Reported
  via the support thread.
- DOCS: the README Compatibility section now covers customer devices
  and browsers: iOS 16+ / Android 9+ requirements, the Bluetooth
  requirement of the QR cross device sign in flow, older phones (such
  as the iPhone 7) that cannot complete it, and Firefox's conditional
  UI limitations.
- Deploying over v1.0.0: upload the `v1.0.1` directory alongside the
  old one and use Plugin Manager's Upgrade (or uninstall and
  reinstall). Passkeys, audit data, and settings behave as documented
  in the README's Data section.

## v1.0.0 (08-23-2026)

Initial public release. Developed and production-tested on Zen Cart 2.2.2
before publishing; see the README compatibility section for details.

- Passkey (WebAuthn / FIDO2) sign in via conditional UI on the login page:
  saved passkeys surface inside the browser's own autofill on the email
  field, with no visible layout change for customers who do not use them.
- Passkeys account page: customers add, rename, and remove passkeys, with
  a drawn-in-place remove confirmation.
- My Account: a Passkeys tile plus a one time, dismissible enrollment
  invitation, shown only when the device supports platform passkeys.
  Injected at footer end with zero template edits.
- Smart default passkey names resolved from the AAGUID community registry
  ("Apple Passwords (Aug 2026)", "Google Password Manager (Aug 2026)"),
  falling back to the reported transports ("Phone or tablet", "Security
  key", "This device").
- After passkey sign in the customer lands where core password login
  would take them: navigation snapshot honored, activation routing and
  combined cart notices included, My Account as the fallback.
- Sign in runs through the core `Customer::login()` sequence, so account
  maintenance, session values, cart restore, and authorization behavior
  match password login exactly. Banned accounts see an honest message.
- Admin console under Extras: status overview, customer lookup with
  support removal (the lost or stolen device case), recent activity,
  debug log tail, and a maintenance sweep. Settings in Configuration >
  Passkey Login (also linked from the Configuration menu).
- One Page Checkout aware: the shared guest checkout account can never
  hold a passkey, enforced at every layer (UI, endpoints, installer,
  sweep). Works equally on stores without OPC.
- Hardened ceremony handling: database-backed single use challenges
  (multi tab safe, atomic take), signature counter clone detection,
  per IP hourly rate caps on all ceremony endpoints, strict payload
  size limits, and JSON endpoints that cannot be corrupted by stray
  shutdown output.
- InnoDB utf8mb4 schema with full WebAuthn credential id range; data
  tables are PRESERVED on uninstall so customers keep their passkeys
  across reinstall cycles.
- Vendored lbuchs/WebAuthn (MIT) for server side ceremony verification;
  attestation `none` (the retail standard — no authenticator
  fingerprinting).
