<?php
/**
 * Module: PasskeyLogin
 *
 * @requires    Zen Cart 2.1.0 or later, PHP 8.0+ with OpenSSL
 * @author      Marcopolo
 * @copyright   2026
 * @license     GNU General Public License (GPL) - https://www.zen-cart.com/license/2_0.txt
 * @version     1.0.7
 * @updated     12-25-2026
 * @github      https://github.com/CcMarc/PasskeyLogin
 */
// Install and upgrade run the same unconditional idempotent helpers (no
// version-gated dispatch). Data tables are PRESERVED on uninstall so
// customers keep their passkeys across reinstall cycles; only admin page
// registrations and configuration keys are removed.
//
// Zen Cart loads the passkey_settings page, its template and its language
// files from inside the plugin. Versions before 1.0.5 copied them into the
// store, and those copies would win over the plugin's own files, so they
// are removed here. A copy the store owner edited is never deleted.
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}


// The ONLY version literals in this plugin live here and in the manifest.
// Everything that stamps a version (PKL_VERSION config value) reads this
// constant, never a literal.
if (!defined('PASSKEYLOGIN_CURRENT_VERSION')) define('PASSKEYLOGIN_CURRENT_VERSION', '1.0.7');
if (!defined('PASSKEYLOGIN_HOTFIX_LEVEL')) define('PASSKEYLOGIN_HOTFIX_LEVEL', 0);

use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    protected string $configGroupTitle = 'Passkey Login';

    // SHA-1 of every copy that versions before 1.0.5 put into the store.
    protected const PUBLISHED_COPIES = [
        '0e5b905249b558fc095e16ecf90e25b1a4b5604a',
        '0f43a2c1077e527ed51d5e1cacf47eaeb5fbe89f',
        '129ffa6ebe9db23adaf8ceb1ebda57157dda35ed',
        '1340b387cdcdb6368c4dd00681107c461631bf3a',
        '149ecbb175f524a33363958ef9a2fdcdab367575',
        '2334081e59c0a865f9802e471f36527fc1b5fd5a',
        '3c2e29bc22e8dafaa77f180b4078ae9ec8432d5d',
        '5149327f9350b87bcf6332021045569c59fd5666',
        '5fec5dcb1c65c3e441ec6f559cb84915eb781842',
        '7fec75e8950df02d6734835b36f8fe7eed2f40c8',
        '8c151734098f5f501a0e15ed6113be61db986f09',
        '9ed194a67c7dd952f23b98542a41542c5c0382b2',
        'a1f325d75bc2a239e76a84f0160ba0331f27e338',
        'c06b3e8fe44617d2e1bde2ce29a212f39ef09ca5',
        'c1216fb96d137d5cc189140e137e627268960e61',
        'c82c1a7f450907de42b9909f532ffd4565471455',
        'd75ecba605f0b77df20374a1090035d2905c2190',
        'd830f5641a39104d62aed6217b937d32d271d3cc',
        'e2ecf986e4c5af783a92d617825e79e4db4b7f9d',
        'e769917d6e5ade0a5d21a841ff225d493c56fad0',
    ];

    protected function executeInstall()
    {
        if (!$this->isZenCartSupported()) return false;
        $this->defineTables();
        $this->ensureSchema();
        $this->cleanupOrphans();
        $this->insertConfigurationKeys();
        $this->registerAdminPages();
        $this->removePublishedCopies();
        return true;
    }

    // The parameter is optional because Zen Cart 2.0.x calls this without one
    // and would stop with an error page before the message below can appear.
    protected function executeUpgrade($oldVersion = null)
    {
        if (!$this->isZenCartSupported()) return false;
        $this->defineTables();
        $this->ensureSchema();
        $this->cleanupOrphans();
        $this->insertConfigurationKeys();
        $this->registerAdminPages();
        $this->removePublishedCopies();
        return true;
    }

    protected function isZenCartSupported(): bool
    {
        $version = PROJECT_VERSION_MAJOR . '.' . preg_replace('/[^0-9.].*$/', '', (string)PROJECT_VERSION_MINOR);
        if (version_compare($version, '2.1.0', '>=')) return true;
        $this->errorContainer->addError(0, 'Passkey Login needs Zen Cart 2.1.0 or later.', true);
        return false;
    }

    protected function executeUninstall()
    {
        $this->defineTables();
        $this->removePublishedCopies(true);

        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(['pluginPasskeyLoginConsole', 'configPasskeyLogin']);
        }
        // Zen Cart leaves the access an admin profile was given to these pages.
        $this->dbConn->Execute("DELETE FROM " . TABLE_ADMIN_PAGES_TO_PROFILES . " WHERE page_key IN ('pluginPasskeyLoginConsole', 'configPasskeyLogin')");

        $gid = $this->getConfigGroupId(false);
        $this->dbConn->Execute("DELETE FROM " . TABLE_CONFIGURATION . " WHERE configuration_key LIKE 'PKL\_%'");
        if ($gid !== null) {
            $this->dbConn->Execute("DELETE FROM " . TABLE_CONFIGURATION_GROUP . " WHERE configuration_group_id = " . (int)$gid);
        }
        // Tables passkey_credentials, passkey_optout, and passkey_audit are
        // intentionally preserved: customers keep their passkeys across an
        // uninstall/reinstall cycle. Drop them manually only if you are
        // removing the plugin for good.
        return true;
    }

    /* ------------------------------------------------------------------ */

    protected function defineTables(): void
    {
        if (!defined('TABLE_PASSKEY_CREDENTIALS')) define('TABLE_PASSKEY_CREDENTIALS', DB_PREFIX . 'passkey_credentials');
        if (!defined('TABLE_PASSKEY_OPTOUT'))      define('TABLE_PASSKEY_OPTOUT', DB_PREFIX . 'passkey_optout');
        if (!defined('TABLE_PASSKEY_AUDIT'))       define('TABLE_PASSKEY_AUDIT', DB_PREFIX . 'passkey_audit');
        if (!defined('TABLE_PASSKEY_CHALLENGES')) define('TABLE_PASSKEY_CHALLENGES', DB_PREFIX . 'passkey_challenges');
    }

    protected function tableExists(string $table): bool
    {
        $r = $this->dbConn->Execute("SHOW TABLES LIKE '" . zen_db_input($table) . "'");
        return !$r->EOF;
    }

    protected function ensureSchema(): void
    {
        $this->dbConn->Execute(
            "CREATE TABLE IF NOT EXISTS " . TABLE_PASSKEY_CREDENTIALS . " (
                passkey_id INT(11) NOT NULL AUTO_INCREMENT,
                customers_id INT(11) NOT NULL,
                credential_id VARCHAR(1364) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                public_key TEXT NOT NULL,
                sign_count INT UNSIGNED NOT NULL DEFAULT 0,
                transports VARCHAR(120) NOT NULL DEFAULT '',
                device_label VARCHAR(80) NOT NULL DEFAULT '',
                date_added DATETIME DEFAULT NULL,
                last_used DATETIME DEFAULT NULL,
                PRIMARY KEY (passkey_id),
                UNIQUE KEY idx_pkl_credential (credential_id),
                KEY idx_pkl_customer (customers_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
        );
        // Convert any pre-existing table to InnoDB BEFORE reconciling columns:
        // the row lock transactions require it, and MyISAM's 1000 byte index
        // key limit would reject the 1364 byte unique credential id widen if
        // the engine were converted afterwards.
        $this->ensureTableEngine(TABLE_PASSKEY_CREDENTIALS);
        $this->ensureTableEngine(TABLE_PASSKEY_OPTOUT);
        $this->ensureTableEngine(TABLE_PASSKEY_AUDIT);
        $this->ensureTableEngine(TABLE_PASSKEY_CHALLENGES);

        // Upgrade hf1's 255-character, database-collated credential id to
        // the full WebAuthn range (1023 raw bytes => 1364 base64url chars)
        // with byte-for-byte case-sensitive comparison semantics.
        $credentialColumn = $this->dbConn->Execute(
            "SHOW FULL COLUMNS FROM " . TABLE_PASSKEY_CREDENTIALS . " LIKE 'credential_id'"
        );
        if (!$credentialColumn->EOF) {
            $type = strtolower((string)($credentialColumn->fields['Type'] ?? ''));
            $collation = strtolower((string)($credentialColumn->fields['Collation'] ?? ''));
            if ($type !== 'varchar(1364)' || $collation !== 'ascii_bin') {
                $this->dbConn->Execute(
                    "ALTER TABLE " . TABLE_PASSKEY_CREDENTIALS . "
                     MODIFY credential_id VARCHAR(1364) CHARACTER SET ascii COLLATE ascii_bin NOT NULL"
                );
            }
        }
        $signCountColumn = $this->dbConn->Execute(
            "SHOW COLUMNS FROM " . TABLE_PASSKEY_CREDENTIALS . " LIKE 'sign_count'"
        );
        if (!$signCountColumn->EOF) {
            $type = strtolower((string)($signCountColumn->fields['Type'] ?? ''));
            if (strpos($type, 'unsigned') === false) {
                $this->dbConn->Execute(
                    "ALTER TABLE " . TABLE_PASSKEY_CREDENTIALS . "
                     MODIFY sign_count INT UNSIGNED NOT NULL DEFAULT 0"
                );
            }
        }

        $this->dbConn->Execute(
            "CREATE TABLE IF NOT EXISTS " . TABLE_PASSKEY_OPTOUT . " (
                customers_id INT(11) NOT NULL,
                date_added DATETIME DEFAULT NULL,
                PRIMARY KEY (customers_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
        );
        $this->dbConn->Execute(
            "CREATE TABLE IF NOT EXISTS " . TABLE_PASSKEY_AUDIT . " (
                audit_id INT(11) NOT NULL AUTO_INCREMENT,
                event VARCHAR(40) NOT NULL DEFAULT '',
                customers_id INT(11) NOT NULL DEFAULT 0,
                ip_address VARCHAR(45) NOT NULL DEFAULT '',
                date_added DATETIME DEFAULT NULL,
                PRIMARY KEY (audit_id),
                KEY idx_pkl_audit (event, ip_address, date_added),
                KEY idx_pkl_audit_age (date_added)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
        );
        $auditKey = $this->dbConn->Execute("SHOW INDEX FROM " . TABLE_PASSKEY_AUDIT . " WHERE Key_name = 'idx_pkl_audit_age'");
        if ($auditKey->EOF) {
            $this->dbConn->Execute("ALTER TABLE " . TABLE_PASSKEY_AUDIT . " ADD KEY idx_pkl_audit_age (date_added)");
        }
        $this->dbConn->Execute(
            "CREATE TABLE IF NOT EXISTS " . TABLE_PASSKEY_CHALLENGES . " (
                challenge_id INT(11) NOT NULL AUTO_INCREMENT,
                session_id VARCHAR(128) NOT NULL DEFAULT '',
                purpose VARCHAR(10) NOT NULL DEFAULT '',
                challenge_hex VARCHAR(64) NOT NULL DEFAULT '',
                date_added DATETIME DEFAULT NULL,
                PRIMARY KEY (challenge_id),
                KEY idx_pkl_chal (session_id, purpose, date_added),
                KEY idx_pkl_chal_age (date_added)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
        );

    }

    protected function ensureTableEngine(string $table): void
    {
        $r = $this->dbConn->Execute("SHOW TABLE STATUS LIKE '" . zen_db_input($table) . "'");
        if ($r->EOF) return;
        $engine = strtolower((string)($r->fields['Engine'] ?? ''));
        if ($engine !== '' && $engine !== 'innodb') {
            $this->dbConn->Execute("ALTER TABLE " . $table . " ENGINE=InnoDB");
        }
    }

    /**
     * Runs after ensureSchema on every install and upgrade so an interrupted
     * or partial schema is repaired before any sweep touches it. Each table
     * is still guarded independently to keep maintenance tolerant of damage.
     */
    protected function cleanupOrphans(): void
    {
        $hasCredentials = $this->tableExists(TABLE_PASSKEY_CREDENTIALS);
        $hasOptout = $this->tableExists(TABLE_PASSKEY_OPTOUT);
        $hasAudit = $this->tableExists(TABLE_PASSKEY_AUDIT);

        if ($hasCredentials) {
            $this->dbConn->Execute(
                "DELETE pc FROM " . TABLE_PASSKEY_CREDENTIALS . " pc
                 LEFT JOIN " . TABLE_CUSTOMERS . " c ON c.customers_id = pc.customers_id
                 WHERE c.customers_id IS NULL"
            );
        }
        if ($hasOptout) {
            $this->dbConn->Execute(
                "DELETE po FROM " . TABLE_PASSKEY_OPTOUT . " po
                 LEFT JOIN " . TABLE_CUSTOMERS . " c ON c.customers_id = po.customers_id
                 WHERE c.customers_id IS NULL"
            );
        }
        if (defined('CHECKOUT_ONE_GUEST_CUSTOMER_ID') && (int)CHECKOUT_ONE_GUEST_CUSTOMER_ID > 0) {
            $guestId = (int)CHECKOUT_ONE_GUEST_CUSTOMER_ID;
            if ($hasCredentials) $this->dbConn->Execute("DELETE FROM " . TABLE_PASSKEY_CREDENTIALS . " WHERE customers_id = " . $guestId);
            if ($hasOptout) $this->dbConn->Execute("DELETE FROM " . TABLE_PASSKEY_OPTOUT . " WHERE customers_id = " . $guestId);
        }
        if ($hasAudit) {
            $this->dbConn->Execute("DELETE FROM " . TABLE_PASSKEY_AUDIT . " WHERE date_added < DATE_SUB(now(), INTERVAL 90 DAY)");
        }
        if ($this->tableExists(TABLE_PASSKEY_CHALLENGES)) {
            $this->dbConn->Execute("DELETE FROM " . TABLE_PASSKEY_CHALLENGES . " WHERE date_added < DATE_SUB(now(), INTERVAL 1 HOUR)");
        }
    }

    /* ------------------------------------------------------------------ */

    protected function getConfigGroupId(bool $createIfMissing = true): ?int
    {
        $check = $this->dbConn->Execute(
            "SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP . "
             WHERE configuration_group_title = '" . zen_db_input($this->configGroupTitle) . "' LIMIT 1"
        );
        if (!$check->EOF) return (int)$check->fields['configuration_group_id'];
        if (!$createIfMissing) return null;
        $this->dbConn->Execute(
            "INSERT INTO " . TABLE_CONFIGURATION_GROUP . "
             (configuration_group_title, configuration_group_description, sort_order, visible)
             VALUES ('" . zen_db_input($this->configGroupTitle) . "', 'Passkey (WebAuthn) sign in settings', 1, 1)"
        );
        $gid = (int)$this->dbConn->Insert_ID();
        $this->dbConn->Execute("UPDATE " . TABLE_CONFIGURATION_GROUP . " SET sort_order = configuration_group_id WHERE configuration_group_id = " . $gid);
        return $gid;
    }

    protected function insertConfigurationKeys(): void
    {
        $gid = $this->getConfigGroupId(true);

        $keys = [
            ['PKL_ENABLED', 'Enable Passkey Login', 'true', 'Master switch. When false the plugin contributes nothing to any page.', 10, "zen_cfg_select_option(array('true','false'),"],
            ['PKL_NUDGE_ENABLED', 'Show Enrollment Nudge', 'true', 'Show a one time banner on the My Account page inviting customers without a passkey to add one. Customers can dismiss it permanently.', 20, "zen_cfg_select_option(array('true','false'),"],
            ['PKL_MAX_KEYS_PER_CUSTOMER', 'Maximum Passkeys per Customer', '5', 'How many passkeys one account may hold. Typical customers register one or two devices.', 30, null],
            ['PKL_EMAIL_ON_ADD', 'Email the Customer When a Passkey Is Added', 'true', 'Sends a short email to the customer each time a passkey is added to their account, so that one they did not add themselves is noticed.', 35, "zen_cfg_select_option(array('true','false'),"],
            ['PKL_RATE_IP_HOUR', 'Hourly Rate Cap per IP', '120', 'Maximum passkey challenge requests per IP address per hour. Each view of the login page uses one. If Zen Cart sees a proxy\'s address instead of the visitor\'s, all customers share this number; the Passkey Login console tells you when that is so. Set 0 to disable the cap.', 40, null],
            ['PKL_RP_ID', 'Relying Party ID Override', '', 'Normally leave blank: the domain is derived automatically, which also lets a staging subdomain share production passkeys. Set it when the Passkey Login console says that browsers refuse the domain, or when your store is on a subdomain of a domain you do not own.', 50, null],
            ['PKL_ALLOWED_HOSTS', 'Additional Store Addresses', '', 'Passkeys are accepted only from this store\'s own address, with or without www. If customers also use other host names of the same domain for this store, list them here, separated by commas.', 55, null],
            ['PKL_RP_NAME', 'Relying Party Display Name', '', 'Shown by the browser in passkey prompts. Leave blank to use the store name.', 60, null],
            ['PKL_DEBUG_LOG', 'Debug Logging', 'false', 'When true, writes JSON lines to logs/passkey_login_debug.log. Leave off in normal operation.', 70, "zen_cfg_select_option(array('true','false'),"],
        ];

        foreach ($keys as [$key, $title, $value, $desc, $sort, $setFunc]) {
            $exists = $this->dbConn->Execute(
                "SELECT configuration_id FROM " . TABLE_CONFIGURATION . "
                 WHERE configuration_key = '" . zen_db_input($key) . "' LIMIT 1"
            );
            if (!$exists->EOF) {
                $this->dbConn->Execute(
                    "UPDATE " . TABLE_CONFIGURATION . "
                     SET configuration_group_id = " . (int)$gid . ",
                         configuration_title = '" . zen_db_input($title) . "',
                         configuration_description = '" . zen_db_input($desc) . "'
                     WHERE configuration_key = '" . zen_db_input($key) . "'"
                );
                // hf4 default migration: hf1 through hf3 shipped a default cap
                // of 30 before the conditional UI re-arm raised per-tab usage.
                // Move a store still on the old default to the new one, but
                // never touch a value the admin customized to anything else.
                if ($key === 'PKL_RATE_IP_HOUR') {
                    $this->dbConn->Execute("UPDATE " . TABLE_CONFIGURATION . "
                                            SET configuration_value = '120'
                                            WHERE configuration_key = 'PKL_RATE_IP_HOUR'
                                            AND configuration_value = '30'");
                }
                continue;
            }
            $setFuncSql = ($setFunc === null) ? 'NULL' : "'" . zen_db_input($setFunc) . "'";
            $this->dbConn->Execute(
                "INSERT INTO " . TABLE_CONFIGURATION . "
                 (configuration_title, configuration_key, configuration_value, configuration_description,
                  configuration_group_id, sort_order, set_function, date_added)
                 VALUES ('" . zen_db_input($title) . "', '" . zen_db_input($key) . "', '" . zen_db_input($value) . "',
                         '" . zen_db_input($desc) . "', " . (int)$gid . ", " . (int)$sort . ", " . $setFuncSql . ", now())"
            );
        }

        // Version stamp: read only display key, always written from the
        // constant so the grep audit and the upgrade procedure both cover it.
        $vExists = $this->dbConn->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION . " WHERE configuration_key = 'PKL_VERSION' LIMIT 1");
        if ($vExists->EOF) {
            $this->dbConn->Execute(
                "INSERT INTO " . TABLE_CONFIGURATION . "
                 (configuration_title, configuration_key, configuration_value, configuration_description,
                  configuration_group_id, sort_order, set_function, date_added)
                 VALUES ('Passkey Login Version', 'PKL_VERSION', '" . zen_db_input(PASSKEYLOGIN_CURRENT_VERSION) . "',
                         'Installed plugin version. Managed automatically.', " . (int)$gid . ", 90,
                         'zen_cfg_read_only(', now())"
            );
        } else {
            $this->dbConn->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '" . zen_db_input(PASSKEYLOGIN_CURRENT_VERSION) . "' WHERE configuration_key = 'PKL_VERSION'");
        }
    }

    protected function registerAdminPages(): void
    {
        $gid = $this->getConfigGroupId(true);
        if (function_exists('zen_page_key_exists') && function_exists('zen_register_admin_page')) {
            if (!zen_page_key_exists('pluginPasskeyLoginConsole')) {
                zen_register_admin_page('pluginPasskeyLoginConsole', 'BOX_PASSKEY_LOGIN', 'FILENAME_PASSKEY_LOGIN_CONSOLE', '', 'extras', 'Y', 100);
            }
            if (!zen_page_key_exists('configPasskeyLogin')) {
                zen_register_admin_page('configPasskeyLogin', 'BOX_PASSKEY_LOGIN', 'FILENAME_CONFIGURATION', 'gID=' . (int)$gid, 'configuration', 'Y', (int)$gid);
            }
        }
    }

    /* ------------------------------------------------------------------ */

    /**
     * Removes the page, template and language copies that versions before
     * 1.0.5 put into the store. Only a file identical to one that shipped is
     * deleted. An edited template copy keeps working as a template override,
     * an edited page folder replaces the plugin's own page, and edited wording
     * has no effect in its old place.
     */
    protected function removePublishedCopies(bool $uninstalling = false): void
    {
        global $messageStack;
        $catalog = rtrim(DIR_FS_CATALOG, '/') . '/';
        $edited = ['page' => [], 'wording' => [], 'template' => []];
        $stuck = [];

        // The page folder goes as a whole or not at all: Zen Cart uses it
        // instead of the plugin's own page whenever it exists, even empty.
        $pageDir = $catalog . 'includes/modules/pages/passkey_settings';
        if (is_dir($pageDir)) {
            $page = $pageDir . '/header_php.php';
            $others = array_diff((array)@scandir($pageDir), ['.', '..', 'header_php.php']);
            if (count($others) > 0 || (is_file($page) && !$this->isPublishedCopy($page))) {
                $edited['page'][] = $pageDir . '/';
            } elseif (!is_writable(dirname($pageDir)) || !is_writable($pageDir)) {
                $stuck[] = $pageDir . '/';
            } else {
                if (is_file($page)) @unlink($page);
                if (!@rmdir($pageDir)) $stuck[] = $pageDir . '/';
            }
        }

        $files = [
            'wording' => glob($catalog . 'includes/languages/*/lang.passkey_settings.php'),
            'template' => glob($catalog . 'includes/templates/*/templates/tpl_passkey_settings_default.php'),
        ];
        foreach ($files as $kind => $found) {
            foreach (array_filter((array)$found) as $file) {
                if (!$this->isPublishedCopy($file)) $edited[$kind][] = $file;
                elseif (!@unlink($file)) $stuck[] = $file;
            }
        }

        // Folders those versions created on stores without these languages.
        foreach (['french', 'japanese'] as $language) {
            $dir = $catalog . 'includes/languages/' . $language;
            if (is_dir($dir) && count((array)@scandir($dir)) === 2) @rmdir($dir);
        }

        if (!isset($messageStack)) return;
        if (count($stuck) > 0) {
            $messageStack->add_session('Passkey Login no longer needs these files in your store and could not delete them. Please delete them: ' . implode(' | ', $stuck), 'caution');
        }
        $kept = array_merge(...array_values($edited));
        if ($uninstalling) {
            if ($kept !== []) $messageStack->add_session('Passkey Login left these files in place because they were changed. Without the plugin they do nothing, and you can delete them: ' . implode(' | ', $kept), 'caution');
            return;
        }
        if ($edited['page'] !== []) {
            $text = 'Your store has its own changed copy of the Passkeys page, and Zen Cart uses it instead of the plugin\'s, so fixes in new versions do not reach it.';
            if (strpos((string)@file_get_contents($pageDir . '/header_php.php'), 'originAllowed') === false) {
                $text .= ' It lacks the security check that a passkey is used on your store\'s own address.';
            }
            $messageStack->add_session($text . ' To use the plugin\'s page, remove this folder: ' . $pageDir . '/', 'warning');
        }
        if ($edited['wording'] !== []) {
            $messageStack->add_session('Your own wording for the Passkeys page no longer shows from this place. To keep it, move the file into a folder named after your template, as in includes/languages/english/YOUR_TEMPLATE/lang.passkey_settings.php: ' . implode(' | ', $edited['wording']), 'caution');
        }
        if ($edited['template'] !== []) {
            $messageStack->add_session('Your changed copy of the Passkeys page template stays in place and keeps working: ' . implode(' | ', $edited['template']), 'caution');
        }
    }

    protected function isPublishedCopy(string $file): bool
    {
        $content = @file_get_contents($file);
        return is_string($content)
            && in_array(sha1(str_replace("\r\n", "\n", $content)), self::PUBLISHED_COPIES, true);
    }
}
